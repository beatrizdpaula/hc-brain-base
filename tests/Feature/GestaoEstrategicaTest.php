<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\EmpresaFinanceiro;
use App\Models\IndicadorComercial;
use App\Models\MarketingMetrica;
use App\Models\Projeto;
use App\Models\ReceitaMensal;
use App\Models\Reuniao;
use App\Models\SolicitacaoRelatorio;
use App\Models\User;
use App\Support\Telas;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GestaoEstrategicaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UsuarioSeeder::class);
        $this->travelTo('2026-11-15 12:00:00');
    }

    private function usuario(string $perfil): User
    {
        return User::query()->where('perfil', $perfil)->firstOrFail();
    }

    public function test_colaborador_nao_ve_a_gestao_estrategica(): void
    {
        $colaborador = $this->usuario('Colaborador');

        $this->actingAs($colaborador)->get('/gestao')->assertForbidden();
        $this->getJson('/api/gestao/periodos')->assertForbidden();
        $this->getJson('/api/gestao/2026-11')->assertForbidden();

        $this->assertNotContains('gestao', array_column(Telas::menuPara($colaborador), 'id'));
        $this->assertContains('gestao', array_column(Telas::menuPara($this->usuario('Administrador')), 'id'));
    }

    public function test_administrador_abre_a_tela(): void
    {
        $this->withoutVite();

        $this->actingAs($this->usuario('Administrador'))->get('/gestao')->assertOk();
    }

    public function test_periodo_invalido_ou_futuro_cai_no_mes_atual(): void
    {
        $this->actingAs($this->usuario('Desenvolvedor'));

        $this->getJson('/api/gestao/atual')->assertOk()->assertJsonPath('periodo', '2026-11');
        $this->getJson('/api/gestao/2027-01')->assertOk()->assertJsonPath('periodo', '2026-11');
        $this->getJson('/api/gestao/periodos')
            ->assertOk()
            ->assertJsonCount(24)
            ->assertJsonPath('0', ['id' => '2026-11', 'rotulo' => 'Novembro 2026']);
    }

    public function test_painel_junta_os_numeros_do_mes_e_do_anterior(): void
    {
        $ativa = $this->empresa('ativa', 'Ativo');
        $nova = $this->empresa('nova', 'Ativo');
        $this->empresa('abrindo', 'Em abertura');
        $this->empresa('saindo', 'Em desligamento');

        $this->financeiro($ativa, '2026-10-10');
        $this->financeiro($nova, '2026-11-03');
        $this->financeiro($this->empresa('sem-contrato', 'Ativo'), today()->toDateString(), total: 0);

        ReceitaMensal::query()->create(['empresa_id' => $ativa->id, 'mes' => 'out/26', 'valor' => 1000]);
        ReceitaMensal::query()->create(['empresa_id' => $ativa->id, 'mes' => 'nov/26', 'valor' => 1200]);
        ReceitaMensal::query()->create(['empresa_id' => $nova->id, 'mes' => 'nov/26', 'valor' => 300]);

        $this->indicadorComercial('2026-10', leads: 20, vendas: 4, reunioes: 6);
        $this->indicadorComercial('2026-11', leads: 40, vendas: 10, reunioes: 12);

        MarketingMetrica::query()->create(['periodo' => '2026-11', 'plataforma' => 'youtube', 'views' => 100, 'seguidores' => 171]);
        MarketingMetrica::query()->create(['periodo' => '2026-11', 'plataforma' => 'instagram', 'views' => 900, 'seguidores' => 6351]);
        MarketingMetrica::query()->create(['periodo' => '2026-10', 'plataforma' => 'instagram', 'views' => 500, 'seguidores' => 6327]);

        $this->reuniao($ativa, '2026-11-05', 'Concluída');
        $this->reuniao($ativa, '2026-11-20', 'Agendada');
        $this->reuniao($nova, '2026-11-10', 'Concluída');
        $this->reuniao($nova, '2026-10-10', 'Concluída');
        $this->reuniao($nova, '2026-11-12', 'Agendada');
        $this->reuniao($nova, '2026-11-08', 'Cancelada');
        $this->reuniao($nova, '2026-11-15', 'Agendada', '08:00');
        $this->reuniao($nova, '2026-11-15', 'Agendada', '23:00');

        SolicitacaoRelatorio::factory()->entregue()->create();
        SolicitacaoRelatorio::factory()->atrasada()->create();
        SolicitacaoRelatorio::factory()->atrasada()->entregue()->create();

        $this->projeto('p1', 'Em andamento');
        $this->projeto('p2', 'Em andamento');
        $this->projeto('p3', 'Concluído');

        $resposta = $this->actingAs($this->usuario('Desenvolvedor'))
            ->getJson('/api/gestao/2026-11')
            ->assertOk()
            ->assertJsonPath('rotulo', 'Novembro 2026')
            ->assertJsonPath('financeiro.receita.atual', 1500)
            ->assertJsonPath('financeiro.receita.anterior', 1000)
            ->assertJsonPath('clientes.ativos', 3)
            ->assertJsonPath('clientes.emAbertura', 1)
            ->assertJsonPath('clientes.emDesligamento', 1)
            ->assertJsonPath('clientes.novos.atual', 1)
            ->assertJsonPath('clientes.novos.anterior', 1)
            ->assertJsonPath('comercial.leads.atual', 40)
            ->assertJsonPath('comercial.vendas.anterior', 4)
            ->assertJsonPath('comercial.reunioes.atual', 12)
            ->assertJsonPath('comercial.conversao', 25)
            ->assertJsonPath('marketing.views.atual', 1000)
            ->assertJsonPath('marketing.views.anterior', 500)
            ->assertJsonPath('marketing.seguidores.youtube', 171)
            ->assertJsonPath('marketing.seguidores.instagram', 6351)
            ->assertJsonPath('operacao.reunioes.atual', 4)
            ->assertJsonPath('operacao.reunioes.anterior', 1)
            ->assertJsonPath('operacao.relatoriosEntregues.atual', 2)
            ->assertJsonPath('operacao.relatoriosAtrasados', 1)
            ->assertJsonPath('operacao.projetos', ['Em andamento' => 2, 'Em revisão' => 0, 'Planejado' => 0, 'Concluído' => 1]);

        $serie = $resposta->json('financeiro.receita.serie');
        $this->assertCount(12, $serie);
        $this->assertSame(['periodo' => '2025-12', 'valor' => 0], $serie[0]);
        $this->assertSame(['periodo' => '2026-11', 'valor' => 1500], $serie[11]);
    }

    public function test_mes_sem_leads_nao_tem_conversao(): void
    {
        $this->actingAs($this->usuario('Desenvolvedor'))
            ->getJson('/api/gestao/2026-11')
            ->assertOk()
            ->assertJsonPath('comercial.conversao', null)
            ->assertJsonPath('comercial.leads.atual', 0);
    }

    private function empresa(string $id, string $status): Empresa
    {
        return Empresa::query()->create([
            'id' => $id,
            'nome' => ucfirst($id),
            'setor' => 'Saúde',
            'status' => $status,
            'status_tag' => 'green',
        ]);
    }

    private function financeiro(Empresa $empresa, string $desde, int $total = 500): void
    {
        EmpresaFinanceiro::query()->create([
            'empresa_id' => $empresa->id,
            'regime' => 'Simples Nacional',
            'desde' => $desde,
            'primeiro' => 500,
            'atual' => 500,
            'total' => $total,
            'saldo' => 0,
            'receber' => 0,
            'despesas' => 0,
            'margem' => 100,
        ]);
    }

    private function indicadorComercial(string $periodo, int $leads, int $vendas, int $reunioes): void
    {
        IndicadorComercial::query()->create([
            'periodo' => $periodo,
            'leads' => $leads,
            'qualified' => 0,
            'meetings' => $reunioes,
            'proposals' => 0,
            'closed' => $vendas,
            'revenue' => 0,
            'average_ticket' => 0,
            'in_process' => 0,
            'monthly' => [],
            'origins' => [],
            'losses' => [],
            'sales' => [],
            'team' => [],
        ]);
    }

    private function reuniao(Empresa $empresa, string $data, string $status, ?string $horario = null): void
    {
        Reuniao::query()->create([
            'empresa_id' => $empresa->id,
            'tipo' => 'Alinhamento',
            'data' => $data,
            'horario' => $horario,
            'responsavel' => 'Beatriz',
            'participantes' => [],
            'resumo' => '',
            'decisoes' => [],
            'proximos_passos' => [],
            'status' => $status,
        ]);
    }

    private function projeto(string $id, string $status): void
    {
        Projeto::query()->create([
            'id' => $id,
            'nome' => "Projeto {$id}",
            'descricao' => '',
            'status' => $status,
            'prioridade' => 'Média',
            'responsavel' => 'Beatriz',
            'area' => 'Gestão',
            'progresso' => 0,
            'inicio' => '2026-01-01',
            'prazo' => '2026-12-31',
        ]);
    }
}
