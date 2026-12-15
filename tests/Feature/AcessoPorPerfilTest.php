<?php

namespace Tests\Feature;

use App\Models\EmpresaFinanceiro;
use App\Models\User;
use App\Support\SofiaContexto;
use App\Support\SofiaTools;
use App\Support\Telas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Usuários e Financeiro são de Desenvolvedor e Administrador. Comercial,
 * Financeiro e a operação ficam com o próprio departamento; o Desenvolvedor
 * e a área Gestão veem todos. A regra vale para o menu, a URL, a API, o
 * Início, a Pesquisa, a ficha do cliente e a Sofia.
 */
class AcessoPorPerfilTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function usuario(string $perfil, string $area = 'Gestão'): User
    {
        return User::create([
            'name' => "{$perfil} de {$area}",
            'email' => fake()->unique()->safeEmail(),
            'password' => 'senha-forte-123',
            'perfil' => $perfil,
            'area' => $area,
            'status' => 'Ativo',
        ]);
    }

    /** @return array<string, array{string, string, string, bool}> */
    public static function matrizDeAcesso(): array
    {
        return [
            'desenvolvedor abre usuários' => ['Desenvolvedor', 'Comercial', 'usuarios', true],
            'administrador abre usuários' => ['Administrador', 'Comercial', 'usuarios', true],
            'colaborador não abre usuários' => ['Colaborador', 'Gestão', 'usuarios', false],
            'desenvolvedor de outra área abre financeiro' => ['Desenvolvedor', 'Comercial', 'financeiro', true],
            'administrador do financeiro abre financeiro' => ['Administrador', 'Financeiro', 'financeiro', true],
            'administrador da gestão abre financeiro' => ['Administrador', 'Gestão', 'financeiro', true],
            'administrador do comercial não abre financeiro' => ['Administrador', 'Comercial', 'financeiro', false],
            'colaborador do financeiro não abre financeiro' => ['Colaborador', 'Financeiro', 'financeiro', false],
            'colaborador não abre gestão' => ['Colaborador', 'Gestão', 'gestao', false],
            'administrador de operações abre gestão' => ['Administrador', 'Operações', 'gestao', true],
            'administrador do comercial não abre reuniões' => ['Administrador', 'Comercial', 'reunioes', false],
            'desenvolvedor do comercial abre reuniões' => ['Desenvolvedor', 'Comercial', 'reunioes', true],
            'comercial abre comercial' => ['Colaborador', 'Comercial', 'comercial', true],
            'comercial abre marketing' => ['Colaborador', 'Comercial', 'marketing', true],
            'comercial abre novos clientes e distratos' => ['Colaborador', 'Comercial', 'movimentacao', true],
            'comercial não abre reuniões' => ['Colaborador', 'Comercial', 'reunioes', false],
            'comercial não abre relatórios' => ['Colaborador', 'Comercial', 'relatorios', false],
            'comercial abre clientes' => ['Colaborador', 'Comercial', 'clientes', true],
            'operações não abre comercial' => ['Colaborador', 'Operações', 'comercial', false],
            'atendimento abre reuniões' => ['Colaborador', 'Atendimento', 'reunioes', true],
            'projetos abre processos' => ['Colaborador', 'Projetos', 'processos', true],
            'gestão abre comercial' => ['Colaborador', 'Gestão', 'comercial', true],
            'gestão abre reuniões' => ['Colaborador', 'Gestão', 'reunioes', true],
        ];
    }

    #[DataProvider('matrizDeAcesso')]
    public function test_perfil_e_area_abrem_so_as_telas_permitidas(string $perfil, string $area, string $tela, bool $abre): void
    {
        $this->assertSame($abre, Telas::acessa($perfil, $area, $tela));
        $this->assertSame($abre, in_array($tela, array_column(Telas::menuPara($this->usuario($perfil, $area)), 'id'), true));
    }

    public function test_outro_departamento_nao_abre_a_tela_nem_a_api(): void
    {
        $comercial = $this->usuario('Colaborador', 'Comercial');
        $this->actingAs($comercial)->get('/reunioes')->assertForbidden();
        $this->getJson('/api/projetos')->assertForbidden();
        $this->postJson('/api/processos', [])->assertForbidden();
        $this->getJson('/api/comercial')->assertOk();

        $this->actingAs($this->usuario('Colaborador', 'Atendimento'))->getJson('/api/comercial')->assertForbidden();
        $this->getJson('/api/reunioes')->assertOk();
    }

    public function test_inicio_e_pesquisa_nao_mostram_reunioes_e_projetos_a_outro_departamento(): void
    {
        $this->actingAs($this->usuario('Colaborador', 'Comercial'));

        $inicio = $this->getJson('/api/inicio')->assertOk();
        $this->assertSame([], $inicio->json('proximasReunioes'));
        $this->assertEmpty(array_intersect(['reunioes', 'projetos'], array_column($inicio->json('atividade'), 'destino')));

        $tipos = array_column($this->getJson('/api/pesquisa')->assertOk()->json(), 'type');
        $this->assertNotContains('Reunião', $tipos);
        $this->assertNotContains('Projeto', $tipos);

        $this->actingAs($this->usuario('Colaborador', 'Operações'));
        $this->assertContains('Projeto', array_column($this->getJson('/api/pesquisa')->json(), 'type'));
    }

    public function test_sofia_nao_consulta_reunioes_nem_cria_projeto_para_outro_departamento(): void
    {
        SofiaContexto::definir($this->usuario('Colaborador', 'Comercial'), 'search');

        $nomes = array_column(array_column(SofiaTools::definicoes(), 'function'), 'name');
        $this->assertNotContains('listar_reunioes', $nomes);
        $this->assertNotContains('criar_projeto', $nomes);
        $this->assertContains('buscar_empresas', $nomes);

        $resposta = json_decode(SofiaTools::executar('listar_reunioes', []), true);
        $this->assertSame('Quem pergunta não tem acesso a Reuniões no HC Brain.', $resposta['erro']);
    }

    public function test_administrador_nao_cria_desenvolvedor_pela_api(): void
    {
        $this->actingAs($this->usuario('Administrador'))->postJson('/api/usuarios', [
            'nome' => 'Conta Nova',
            'email' => 'conta.nova@healthcare.com.br',
            'senha' => 'senha-forte-123',
            'perfil' => 'Desenvolvedor',
            'area' => 'Gestão',
            'status' => 'Ativo',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'conta.nova@healthcare.com.br']);
    }

    public function test_administrador_nao_promove_a_si_mesmo(): void
    {
        $administrador = $this->usuario('Administrador');

        $this->actingAs($administrador)->putJson("/api/usuarios/{$administrador->id}", [
            'nome' => $administrador->name,
            'email' => $administrador->email,
            'perfil' => 'Desenvolvedor',
            'area' => $administrador->area,
            'status' => 'Ativo',
        ])->assertForbidden();

        $this->assertSame('Administrador', $administrador->fresh()->perfil);
    }

    public function test_colaborador_nao_abre_o_financeiro_nem_a_api(): void
    {
        $this->actingAs($this->usuario('Colaborador', 'Financeiro'))->get('/financeiro')->assertForbidden();
        $this->getJson('/api/financeiro')->assertForbidden();
        $this->postJson('/api/empresas/empresaX/omie/sincronizar')->assertForbidden();
    }

    public function test_administrador_abre_o_financeiro(): void
    {
        $this->withoutVite();

        $this->actingAs($this->usuario('Administrador', 'Financeiro'))->get('/financeiro')->assertOk();
        $this->getJson('/api/financeiro')->assertOk();
    }

    public function test_ficha_do_cliente_so_traz_honorarios_para_quem_ve_o_financeiro(): void
    {
        EmpresaFinanceiro::query()->updateOrCreate(['empresa_id' => 'empresaX'], [
            'regime' => 'Simples Nacional',
            'desde' => '2025-01-10',
            'primeiro' => 500,
            'atual' => 750,
            'total' => 9000,
            'saldo' => 0,
            'receber' => 0,
            'despesas' => 0,
            'margem' => 100,
        ]);

        $this->actingAs($this->usuario('Colaborador'))
            ->getJson('/api/empresas/empresaX')
            ->assertOk()
            ->assertJsonPath('empresa.nome', 'Empresa X')
            ->assertJsonPath('financeiro', null);

        $this->actingAs($this->usuario('Administrador'))
            ->getJson('/api/empresas/empresaX')
            ->assertOk()
            ->assertJsonPath('financeiro.atual', 750);
    }

    public function test_tela_do_cliente_esconde_o_financeiro_do_colaborador(): void
    {
        $this->withoutVite();

        $this->actingAs($this->usuario('Colaborador'))
            ->get('/clientes/empresaX')
            ->assertOk()
            ->assertDontSee('empresaOmieVinculo')
            ->assertDontSee('Financeiro da empresa');

        $this->actingAs($this->usuario('Administrador'))
            ->get('/clientes/empresaX')
            ->assertOk()
            ->assertSee('Financeiro da empresa');
    }

    public function test_pesquisa_nao_aponta_a_equipe_para_usuarios_de_quem_nao_abre(): void
    {
        $colega = $this->usuario('Administrador');

        $resultado = fn (User $quem) => collect($this->actingAs($quem)->getJson('/api/pesquisa')->assertOk()->json())
            ->firstWhere('title', $colega->name);

        $this->assertNull($resultado($this->usuario('Colaborador'))['caminho']);
        $this->assertSame('/usuarios', $resultado($this->usuario('Desenvolvedor'))['caminho']);
    }

    public function test_sofia_nao_oferece_nem_executa_ferramentas_de_usuarios_para_colaborador(): void
    {
        SofiaContexto::definir($this->usuario('Colaborador'), 'search');

        $nomes = array_column(array_column(SofiaTools::definicoes(), 'function'), 'name');
        $this->assertNotContains('criar_usuario', $nomes);
        $this->assertNotContains('excluir_usuarios', $nomes);
        $this->assertNotContains('listar_usuarios', $nomes);
        $this->assertNotContains('gerar_pdf_usuarios', $nomes);

        $resposta = json_decode(SofiaTools::executar('criar_usuario', [
            'nome' => 'Pela Sofia',
            'email' => 'pela.sofia@healthcare.com.br',
            'perfil' => 'Desenvolvedor',
        ]), true);

        $this->assertSame('Quem pergunta não tem acesso a Usuários no HC Brain.', $resposta['erro']);
        $this->assertDatabaseMissing('users', ['email' => 'pela.sofia@healthcare.com.br']);
    }

    public function test_sofia_nao_mostra_honorarios_para_colaborador(): void
    {
        EmpresaFinanceiro::query()->updateOrCreate(['empresa_id' => 'empresaX'], [
            'regime' => 'Simples Nacional',
            'desde' => '2025-01-10',
            'primeiro' => 500,
            'atual' => 750,
            'total' => 9000,
            'saldo' => 0,
            'receber' => 0,
            'despesas' => 0,
            'margem' => 100,
        ]);

        SofiaContexto::definir($this->usuario('Colaborador'), 'search');
        $paraColaborador = json_decode(SofiaTools::executar('detalhar_empresa', ['empresa_id' => 'empresaX']), true);

        SofiaContexto::definir($this->usuario('Administrador'), 'search');
        $paraAdministrador = json_decode(SofiaTools::executar('detalhar_empresa', ['empresa_id' => 'empresaX']), true);

        $this->assertSame('Empresa X', $paraColaborador['nome']);
        $this->assertNull($paraColaborador['financeiro']);
        $this->assertSame(750, $paraAdministrador['financeiro']['honorario_atual']);
    }
}
