<?php

namespace Tests\Feature;

use App\Models\Documento;
use App\Models\Pasta;
use App\Models\Treinamento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Documentos, pastas e Treinamentos são de todos, mas não são de qualquer
 * um: quem envia altera o que enviou, e o resto fica com Administradores e
 * Desenvolvedores. Nenhum arquivo enviado roda como página do HC Brain.
 */
class AcervoCompartilhadoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Storage::fake(config('hc.documentos.disco'));
    }

    private function usuario(string $perfil): User
    {
        return User::create([
            'name' => "{$perfil} do acervo",
            'email' => fake()->unique()->safeEmail(),
            'password' => 'senha-forte-123',
            'perfil' => $perfil,
            'area' => 'Atendimento',
            'status' => 'Ativo',
        ]);
    }

    private function documentoDe(User $dono, string $extensao = 'pdf', string $mime = 'application/pdf', string $conteudo = '%PDF-1.4'): Documento
    {
        return Documento::create([
            'pasta_id' => Pasta::firstOrFail()->id,
            'nome' => "Arquivo de {$dono->name}",
            'extensao' => $extensao,
            'arquivo' => null,
            'conteudo' => $conteudo,
            'tamanho' => strlen($conteudo),
            'mime' => $mime,
            'enviado_por' => $dono->id,
        ]);
    }

    public function test_upload_com_extensao_html_e_recusado_mesmo_com_conteudo_de_texto(): void
    {
        $this->actingAs($this->usuario('Colaborador'))
            ->post('/api/documentos', [
                'pastaId' => Pasta::firstOrFail()->id,
                'arquivo' => UploadedFile::fake()->createWithContent('pagina.html', "oi\n<script>alert(1)</script>"),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('arquivo');
    }

    public function test_arquivo_sai_com_o_tipo_da_extensao_e_so_abre_no_navegador_se_for_seguro(): void
    {
        $colaborador = $this->usuario('Colaborador');
        $html = $this->documentoDe($colaborador, 'html', 'text/html', '<script>alert(1)</script>');
        $planilha = $this->documentoDe($colaborador, 'csv', 'text/html', "a,b\n1,2");

        $resposta = $this->actingAs($colaborador)->get("/api/documentos/{$html->id}/arquivo?inline=1")->assertOk();
        $this->assertSame('application/octet-stream', $resposta->headers->get('content-type'));
        $this->assertStringStartsWith('attachment', (string) $resposta->headers->get('content-disposition'));

        $resposta = $this->get("/api/documentos/{$planilha->id}/arquivo?inline=1")->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $resposta->headers->get('content-type'));
        $this->assertStringStartsWith('attachment', (string) $resposta->headers->get('content-disposition'));
    }

    public function test_colaborador_so_altera_os_documentos_que_enviou(): void
    {
        $colaborador = $this->usuario('Colaborador');
        $doColega = $this->documentoDe($this->usuario('Colaborador'));
        $proprio = $this->documentoDe($colaborador);

        $alteraveis = collect($this->actingAs($colaborador)->getJson('/api/documentos')->json('documentos'))
            ->pluck('alteravel', 'id');
        $this->assertFalse($alteraveis[$doColega->id]);
        $this->assertTrue($alteraveis[$proprio->id]);

        $this->putJson("/api/documentos/{$doColega->id}", ['nome' => 'Renomeado', 'pastaId' => $doColega->pasta_id])
            ->assertForbidden();
        $this->deleteJson("/api/documentos/{$doColega->id}")->assertForbidden();
        $this->assertDatabaseHas('documentos', ['id' => $doColega->id, 'nome' => $doColega->nome]);

        $this->deleteJson("/api/documentos/{$proprio->id}")->assertNoContent();
        $this->assertDatabaseMissing('documentos', ['id' => $proprio->id]);
    }

    public function test_administrador_altera_documento_de_qualquer_pessoa(): void
    {
        $documento = $this->documentoDe($this->usuario('Colaborador'));

        $this->actingAs($this->usuario('Administrador'))
            ->deleteJson("/api/documentos/{$documento->id}")
            ->assertNoContent();
    }

    public function test_so_administrador_e_desenvolvedor_renomeiam_e_excluem_pastas(): void
    {
        $pasta = Pasta::has('documentos')->firstOrFail();

        $this->actingAs($this->usuario('Colaborador'))
            ->putJson("/api/pastas/{$pasta->id}", ['nome' => 'Tomada'])
            ->assertForbidden();
        $this->deleteJson("/api/pastas/{$pasta->id}")->assertForbidden();
        $this->assertDatabaseHas('documentos', ['pasta_id' => $pasta->id]);

        $this->postJson('/api/pastas', ['nome' => 'Minha pasta'])->assertCreated();

        $this->actingAs($this->usuario('Administrador'))
            ->deleteJson("/api/pastas/{$pasta->id}")
            ->assertNoContent();
    }

    public function test_so_administrador_e_desenvolvedor_mantem_os_treinamentos(): void
    {
        $treinamento = Treinamento::firstOrFail();
        $novo = [
            'titulo' => 'LGPD na prática',
            'tipo' => 'Curso',
            'categoria' => 'Compliance',
            'nivel' => 'Iniciante',
            'descricao' => 'O que muda no dia a dia.',
        ];

        $this->actingAs($this->usuario('Colaborador'))->postJson('/api/treinamentos', $novo)->assertForbidden();
        $this->deleteJson("/api/treinamentos/{$treinamento->id}")->assertForbidden();
        $this->getJson('/api/treinamentos')->assertOk();
        $this->assertDatabaseHas('treinamentos', ['id' => $treinamento->id]);

        $this->actingAs($this->usuario('Administrador'))->postJson('/api/treinamentos', $novo)->assertCreated();
    }
}
