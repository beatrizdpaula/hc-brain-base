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
 * Usuários é só do Administrador; Financeiro é de Administrador e Gestor.
 * A regra vale para o menu, a URL, a API, a ficha do cliente e a Sofia.
 */
class AcessoPorPerfilTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function usuario(string $perfil): User
    {
        return User::query()->where('perfil', $perfil)->where('status', 'Ativo')->firstOrFail();
    }

    /** @return array<string, array{string, string, bool}> */
    public static function matrizDeAcesso(): array
    {
        return [
            'administrador abre usuários' => ['Administrador', 'usuarios', true],
            'gestor não abre usuários' => ['Gestor', 'usuarios', false],
            'colaborador não abre usuários' => ['Colaborador', 'usuarios', false],
            'administrador abre financeiro' => ['Administrador', 'financeiro', true],
            'gestor abre financeiro' => ['Gestor', 'financeiro', true],
            'colaborador não abre financeiro' => ['Colaborador', 'financeiro', false],
            'colaborador não abre gestão' => ['Colaborador', 'gestao', false],
            'colaborador abre comercial' => ['Colaborador', 'comercial', true],
            'colaborador abre marketing' => ['Colaborador', 'marketing', true],
            'colaborador abre novos clientes e distratos' => ['Colaborador', 'movimentacao', true],
        ];
    }

    #[DataProvider('matrizDeAcesso')]
    public function test_perfil_abre_so_as_telas_permitidas(string $perfil, string $tela, bool $abre): void
    {
        $this->assertSame($abre, Telas::perfilAcessa($perfil, $tela));
        $this->assertSame($abre, in_array($tela, array_column(Telas::menuPara($this->usuario($perfil)), 'id'), true));
    }

    public function test_gestor_nao_cria_administrador_pela_api(): void
    {
        $this->actingAs($this->usuario('Gestor'))->get('/usuarios')->assertForbidden();

        $this->postJson('/api/usuarios', [
            'nome' => 'Conta Nova',
            'email' => 'conta.nova@healthcare.com.br',
            'senha' => 'senha-forte-123',
            'perfil' => 'Administrador',
            'area' => 'Gestão',
            'status' => 'Ativo',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'conta.nova@healthcare.com.br']);
    }

    public function test_gestor_nao_promove_a_si_mesmo(): void
    {
        $gestor = $this->usuario('Gestor');

        $this->actingAs($gestor)->putJson("/api/usuarios/{$gestor->id}", [
            'nome' => $gestor->name,
            'email' => $gestor->email,
            'perfil' => 'Administrador',
            'area' => $gestor->area,
            'status' => 'Ativo',
        ])->assertForbidden();

        $this->assertSame('Gestor', $gestor->fresh()->perfil);
    }

    public function test_colaborador_nao_abre_o_financeiro_nem_a_api(): void
    {
        $this->actingAs($this->usuario('Colaborador'))->get('/financeiro')->assertForbidden();
        $this->getJson('/api/financeiro')->assertForbidden();
        $this->postJson('/api/empresas/empresaX/omie/sincronizar')->assertForbidden();
    }

    public function test_gestor_abre_o_financeiro(): void
    {
        $this->withoutVite();

        $this->actingAs($this->usuario('Gestor'))->get('/financeiro')->assertOk();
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

        $this->actingAs($this->usuario('Gestor'))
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

        $this->actingAs($this->usuario('Gestor'))
            ->get('/clientes/empresaX')
            ->assertOk()
            ->assertSee('Financeiro da empresa');
    }

    public function test_pesquisa_nao_aponta_a_equipe_para_usuarios_de_quem_nao_abre(): void
    {
        $colega = $this->usuario('Gestor');

        $resultado = fn (User $quem) => collect($this->actingAs($quem)->getJson('/api/pesquisa')->assertOk()->json())
            ->firstWhere('title', $colega->name);

        $this->assertNull($resultado($this->usuario('Colaborador'))['caminho']);
        $this->assertSame('/usuarios', $resultado($this->usuario('Administrador'))['caminho']);
    }

    public function test_sofia_nao_oferece_nem_executa_ferramentas_de_usuarios_para_quem_nao_e_administrador(): void
    {
        SofiaContexto::definir($this->usuario('Gestor'), 'search');

        $nomes = array_column(array_column(SofiaTools::definicoes(), 'function'), 'name');
        $this->assertNotContains('criar_usuario', $nomes);
        $this->assertNotContains('listar_usuarios', $nomes);
        $this->assertNotContains('gerar_pdf_usuarios', $nomes);

        $resposta = json_decode(SofiaTools::executar('criar_usuario', [
            'nome' => 'Pela Sofia',
            'email' => 'pela.sofia@healthcare.com.br',
            'perfil' => 'Administrador',
        ]), true);

        $this->assertSame('Só um administrador consulta ou cria usuários do HC Brain.', $resposta['erro']);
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

        SofiaContexto::definir($this->usuario('Gestor'), 'search');
        $paraGestor = json_decode(SofiaTools::executar('detalhar_empresa', ['empresa_id' => 'empresaX']), true);

        $this->assertSame('Empresa X', $paraColaborador['nome']);
        $this->assertNull($paraColaborador['financeiro']);
        $this->assertSame(750, $paraGestor['financeiro']['honorario_atual']);
    }
}
