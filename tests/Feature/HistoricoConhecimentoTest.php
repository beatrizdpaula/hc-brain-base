<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\HistoricoConhecimento;
use App\Models\User;
use App\Support\GoogleDrive;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HistoricoConhecimentoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hc.historicos_drive.pasta_id' => 'pasta-raiz-teste',
            'hc.historicos_drive.api_key' => 'chave-drive-teste',
            'hc.completar_cnpj_planilha' => false,
            'hc.completar_pela_automacao' => false,
        ]);
    }

    public function test_interpreta_nome_do_pdf_hyperflow(): void
    {
        $meta = GoogleDrive::interpretarNome(
            'Amanda_Maria__empresa_843__busca_843A__protocolo_0203263885421.pdf',
        );

        $this->assertSame([
            'atendente' => 'Amanda_Maria',
            'automacao_empresa_id' => 843,
            'busca' => '843A',
            'protocolo' => '0203263885421',
        ], $meta);
    }

    public function test_sincroniza_pdfs_do_drive_e_vincula_pela_automacao(): void
    {
        $empresa = $this->empresaComAutomacao(843, 'clinica-vida', 'Clínica Vida');

        Http::preventStrayRequests();
        Http::fake([
            'www.googleapis.com/drive/v3/files*' => function ($request) {
                $q = (string) $request['q'];

                if (str_contains($q, "'pasta-raiz-teste'")) {
                    return Http::response([
                        'files' => [
                            [
                                'id' => 'pasta-amanda',
                                'name' => 'Amanda_Maria',
                                'mimeType' => 'application/vnd.google-apps.folder',
                            ],
                            [
                                'id' => 'pdf-solto',
                                'name' => 'readme.txt',
                                'mimeType' => 'text/plain',
                            ],
                        ],
                    ]);
                }

                if (str_contains($q, "'pasta-amanda'")) {
                    return Http::response([
                        'files' => [
                            [
                                'id' => 'file-843',
                                'name' => 'Amanda_Maria__empresa_843__busca_843A__protocolo_0203263885421.pdf',
                                'mimeType' => 'application/pdf',
                                'webViewLink' => 'https://drive.google.com/file/d/file-843/view',
                            ],
                            [
                                'id' => 'file-999',
                                'name' => 'Amanda_Maria__empresa_999__busca_999A__protocolo_1.pdf',
                                'mimeType' => 'application/pdf',
                                'webViewLink' => 'https://drive.google.com/file/d/file-999/view',
                            ],
                        ],
                    ]);
                }

                return Http::response(['files' => []]);
            },
        ]);

        $this->artisan('hc:sincronizar-historicos-drive')
            ->assertSuccessful()
            ->expectsOutputToContain('2 PDF(s) lidos');

        $vinculado = HistoricoConhecimento::query()->where('drive_file_id', 'file-843')->sole();
        $this->assertSame($empresa->id, $vinculado->empresa_id);
        $this->assertSame(843, $vinculado->automacao_empresa_id);
        $this->assertSame('Amanda_Maria', $vinculado->atendente);
        $this->assertSame('843A', $vinculado->busca);
        $this->assertSame('0203263885421', $vinculado->protocolo);

        $semCarteira = HistoricoConhecimento::query()->where('drive_file_id', 'file-999')->sole();
        $this->assertNull($semCarteira->empresa_id);
        $this->assertSame(999, $semCarteira->automacao_empresa_id);
    }

    public function test_vincula_pelo_codigo_quando_o_automacao_id_nao_existe(): void
    {
        $empresa = $this->empresaComAutomacao(10, 'clinica-codigo', 'Clínica Código');
        $empresa->update(['codigo' => '551']);
        $this->empresaComAutomacao(843, 'clinica-vida', 'Clínica Vida');

        Http::preventStrayRequests();
        Http::fake([
            'www.googleapis.com/drive/v3/files*' => function ($request) {
                if (str_contains((string) $request['q'], "'pasta-raiz-teste'")) {
                    return Http::response(['files' => [
                        [
                            'id' => 'file-551',
                            'name' => 'Bot__empresa_551__busca_551A__protocolo_1.pdf',
                            'mimeType' => 'application/pdf',
                        ],
                        [
                            'id' => 'file-843',
                            'name' => 'Bot__empresa_843__busca_843A__protocolo_2.pdf',
                            'mimeType' => 'application/pdf',
                        ],
                    ]]);
                }

                return Http::response(['files' => []]);
            },
        ]);

        $this->artisan('hc:sincronizar-historicos-drive')
            ->assertSuccessful()
            ->expectsOutputToContain('1 vinculado(s) pelo código');

        $this->assertSame(
            'clinica-codigo',
            HistoricoConhecimento::query()->where('drive_file_id', 'file-551')->value('empresa_id'),
        );
        $this->assertSame(
            'clinica-vida',
            HistoricoConhecimento::query()->where('drive_file_id', 'file-843')->value('empresa_id'),
        );
    }

    public function test_detalhe_da_empresa_traz_historicos_de_conhecimento(): void
    {
        $this->seed(UsuarioSeeder::class);
        $empresa = $this->empresaComAutomacao(843, 'clinica-vida', 'Clínica Vida');

        HistoricoConhecimento::query()->create([
            'empresa_id' => $empresa->id,
            'automacao_empresa_id' => 843,
            'drive_file_id' => 'file-843',
            'nome' => 'Amanda_Maria__empresa_843__busca_843A__protocolo_0203263885421.pdf',
            'atendente' => 'Amanda_Maria',
            'busca' => '843A',
            'protocolo' => '0203263885421',
            'url_drive' => 'https://drive.google.com/file/d/file-843/view',
            'sincronizado_em' => now(),
        ]);

        $this->actingAs(User::firstOrFail())
            ->getJson('/api/empresas/clinica-vida')
            ->assertOk()
            ->assertJsonPath('historicosConhecimento.0.protocolo', '0203263885421')
            ->assertJsonPath(
                'historicosConhecimento.0.url',
                'https://drive.google.com/file/d/file-843/view',
            );
    }

    public function test_lista_de_empresas_traz_total_de_historicos(): void
    {
        $this->seed(UsuarioSeeder::class);
        $empresa = $this->empresaComAutomacao(843, 'clinica-vida', 'Clínica Vida');

        HistoricoConhecimento::query()->create([
            'empresa_id' => $empresa->id,
            'automacao_empresa_id' => 843,
            'drive_file_id' => 'file-843',
            'nome' => 'Amanda_Maria__empresa_843__busca_843A__protocolo_0203263885421.pdf',
            'atendente' => 'Amanda_Maria',
            'busca' => '843A',
            'protocolo' => '0203263885421',
            'url_drive' => 'https://drive.google.com/file/d/file-843/view',
            'sincronizado_em' => now(),
        ]);

        $empresas = $this->actingAs(User::firstOrFail())
            ->getJson('/api/empresas')
            ->assertOk()
            ->json('data');

        $this->assertSame(
            1,
            collect($empresas)->firstWhere('id', 'clinica-vida')['totalHistoricosConhecimento'],
        );
    }

    public function test_tarefa_historicos_no_agendar_dispara_o_comando(): void
    {
        config(['hc.schedule_token' => 'segredo-de-teste']);
        $this->withoutVite();

        Http::preventStrayRequests();
        Http::fake([
            'www.googleapis.com/drive/v3/files*' => Http::response(['files' => []]),
        ]);

        $this->get('/interno/agendar/segredo-de-teste?tarefa=historicos')
            ->assertOk()
            ->assertSee('status=ok')
            ->assertSee('Históricos Drive:');
    }

    private function empresaComAutomacao(int $automacaoId, string $id, string $nome): Empresa
    {
        $empresa = Empresa::create([
            'id' => $id,
            'automacao_id' => $automacaoId,
            'nome' => $nome,
            'setor' => 'Saúde',
            'status' => 'Ativo',
            'status_tag' => 'green',
        ]);
        $empresa->socio()->create([
            'nome' => 'Sócia',
            'cargo' => 'Sócia',
            'email' => 'socia@exemplo.com',
            'telefone' => '—',
            'participacao' => '100%',
            'desde' => '—',
        ]);

        return $empresa;
    }
}
