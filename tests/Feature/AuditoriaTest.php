<?php

namespace Tests\Feature;

use App\Models\Documento;
use App\Models\Pasta;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Support\Auditoria;
use App\Support\SofiaContexto;
use App\Support\SofiaTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Trilha de auditoria: cada criação, alteração, exclusão, abertura de
 * documento, entrada e saída fica registrada com quem fez e por onde (tela
 * ou Sofia), e cada pessoa só lê a parte da trilha que o perfil permite.
 */
class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $perfil, string $area, string $nome = ''): User
    {
        return User::create([
            'name' => $nome ?: fake()->unique()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'senha-forte-123',
            'perfil' => $perfil,
            'area' => $area,
            'status' => 'Ativo',
        ]);
    }

    public function test_cadastro_pela_tela_registra_quem_fez_sem_guardar_a_senha(): void
    {
        $beatriz = $this->usuario('Desenvolvedor', 'Gestão', 'Beatriz');

        $this->actingAs($beatriz)->postJson('/api/usuarios', [
            'nome' => 'Joana Mendes',
            'email' => 'joana@healthcare.com.br',
            'perfil' => 'Colaborador',
            'area' => 'Comercial',
            'status' => 'Ativo',
            'senha' => 'senha-da-joana-123',
        ])->assertCreated();

        $registro = RegistroAuditoria::sole();
        $this->assertSame('Beatriz criou o usuário Joana Mendes', Auditoria::frase($registro));
        $this->assertSame(RegistroAuditoria::ORIGEM_TELA, $registro->origem);
        $this->assertSame($beatriz->id, $registro->user_id);

        $senha = collect($registro->alteracoes)->firstWhere('campo', 'password');
        $this->assertSame('valor protegido', $senha['depois']);
        $this->assertStringNotContainsString('senha-da-joana-123', json_encode($registro->alteracoes));
    }

    public function test_usuario_criado_pela_sofia_fica_registrado_como_feito_pela_sofia_em_nome_de_quem_pediu(): void
    {
        $beatriz = $this->usuario('Desenvolvedor', 'Gestão', 'Beatriz');
        $this->actingAs($beatriz);
        Cache::flush();

        SofiaContexto::definir($beatriz, 'base');
        SofiaTools::executar('criar_usuario', ['nome' => 'Joana Mendes', 'email' => 'joana@healthcare.com.br', 'area' => 'Comercial']);
        $this->assertSame(0, RegistroAuditoria::count());

        SofiaContexto::definir($beatriz, 'base');
        SofiaContexto::registrarPergunta('confirmo');
        SofiaTools::executar('criar_usuario', ['confirmar' => true]);

        $registro = RegistroAuditoria::sole();
        $this->assertSame('Beatriz criou o usuário Joana Mendes pela Sofia', Auditoria::frase($registro));
        $this->assertSame(RegistroAuditoria::ORIGEM_SOFIA, $registro->origem);
    }

    public function test_alteracao_guarda_o_antes_e_o_depois_e_ignora_o_ultimo_acesso(): void
    {
        $beatriz = $this->usuario('Desenvolvedor', 'Gestão');
        $joana = $this->usuario('Colaborador', 'Comercial', 'Joana');
        $this->actingAs($beatriz);

        $joana->forceFill(['ultimo_acesso' => now()])->save();
        $this->assertSame(0, RegistroAuditoria::count());

        $joana->update(['area' => 'Financeiro']);

        $this->assertSame(
            [['campo' => 'area', 'antes' => 'Comercial', 'depois' => 'Financeiro']],
            RegistroAuditoria::sole()->alteracoes,
        );
    }

    public function test_sem_ninguem_logado_ou_em_sincronizacao_nada_e_registrado(): void
    {
        $desenvolvedor = $this->usuario('Desenvolvedor', 'Gestão');

        $this->actingAs($desenvolvedor);
        Auditoria::semRegistro(fn () => $this->usuario('Colaborador', 'Comercial'));

        $this->assertSame(0, RegistroAuditoria::count());
    }

    public function test_entrada_saida_e_abertura_de_documento_entram_na_trilha(): void
    {
        $joana = $this->usuario('Colaborador', 'Comercial', 'Joana');

        $this->post('/login', ['email' => $joana->email, 'password' => 'senha-forte-123'])->assertRedirect('/');

        $documento = Auditoria::semRegistro(fn () => Documento::create([
            'pasta_id' => Pasta::create(['nome' => 'Geral', 'ordem' => 1])->id,
            'nome' => 'Contrato',
            'extensao' => 'pdf',
            'conteudo' => '%PDF-1.4',
            'tamanho' => 8,
            'mime' => 'application/pdf',
        ]));
        $this->get("/api/documentos/{$documento->id}/arquivo")->assertOk();
        $this->post('/logout')->assertRedirect('/login');

        $this->assertSame(
            ['Joana entrou no HC Brain', 'Joana abriu o documento Contrato', 'Joana saiu do HC Brain'],
            RegistroAuditoria::orderBy('id')->get()->map(fn (RegistroAuditoria $registro) => Auditoria::frase($registro))->all(),
        );
    }

    public function test_colaborador_nao_abre_a_auditoria(): void
    {
        $this->actingAs($this->usuario('Colaborador', 'Gestão'))
            ->getJson('/api/auditoria')
            ->assertForbidden();
    }

    public function test_administrador_le_so_o_que_o_proprio_setor_fez_e_desenvolvedor_le_tudo(): void
    {
        $comercial = $this->usuario('Administrador', 'Comercial', 'Ana do Comercial');
        $financeiro = $this->usuario('Administrador', 'Financeiro', 'Bruno do Financeiro');
        $desenvolvedor = $this->usuario('Desenvolvedor', 'Projetos');
        $administradorDaGestao = $this->usuario('Administrador', 'Gestão');

        $this->actingAs($comercial);
        $this->usuario('Colaborador', 'Comercial', 'Novo no Comercial');
        $this->actingAs($financeiro);
        $this->usuario('Colaborador', 'Financeiro', 'Novo no Financeiro');

        $this->actingAs($comercial)->getJson('/api/auditoria')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.registro', 'Novo no Comercial');

        $this->actingAs($desenvolvedor)->getJson('/api/auditoria')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->actingAs($administradorDaGestao)->getJson('/api/auditoria')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
    }

    public function test_filtra_por_origem_e_busca(): void
    {
        $beatriz = $this->usuario('Desenvolvedor', 'Gestão', 'Beatriz');
        $this->actingAs($beatriz);
        $this->usuario('Colaborador', 'Comercial', 'Pela Tela');
        Auditoria::pelaSofia(fn () => $this->usuario('Colaborador', 'Comercial', 'Pela Sofia'));

        $this->getJson('/api/auditoria?origem=Sofia')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.frase', 'Beatriz criou o usuário Pela Sofia pela Sofia');

        $this->getJson('/api/auditoria?busca=Tela')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.registro', 'Pela Tela');

        $this->getJson('/api/auditoria?origem=Outra')->assertJsonValidationErrors('origem');
    }

    public function test_sofia_responde_quem_cadastrou_respeitando_o_setor_de_quem_pergunta(): void
    {
        $beatriz = $this->usuario('Desenvolvedor', 'Gestão', 'Beatriz');
        $this->actingAs($beatriz);
        $this->usuario('Colaborador', 'Comercial', 'Joana Mendes');

        SofiaContexto::definir($beatriz, 'base');
        $resposta = json_decode(SofiaTools::executar('consultar_auditoria', ['busca' => 'Joana']), true);
        $this->assertSame('Beatriz criou o usuário Joana Mendes', $resposta['registros'][0]['frase']);

        $administrador = $this->usuario('Administrador', 'Comercial');
        SofiaContexto::definir($administrador, 'base');
        $resposta = json_decode(SofiaTools::executar('consultar_auditoria', ['busca' => 'Joana']), true);
        $this->assertSame(0, $resposta['total']);

        SofiaContexto::definir($this->usuario('Colaborador', 'Gestão'), 'base');
        $this->assertArrayHasKey('erro', json_decode(SofiaTools::executar('consultar_auditoria', []), true));
    }
}
