<?php

namespace Tests\Feature;

use App\Models\SolicitacaoRelatorio;
use App\Models\User;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SolicitacaoRelatorioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UsuarioSeeder::class);
    }

    private function autenticado(): static
    {
        return $this->actingAs(User::firstOrFail());
    }

    /** @return array<string, mixed> */
    private function solicitacaoValida(array $trocas = []): array
    {
        return [
            'titulo' => 'DRE trimestral',
            'descricao' => 'Resultado de julho a setembro por centro de custo.',
            'solicitante' => 'Diretoria',
            'area' => 'Financeiro',
            'responsavel' => 'Ana',
            'status' => 'Pendente',
            'prioridade' => 'Alta',
            'prazo' => today()->addDays(5)->toDateString(),
            'linkEntrega' => null,
            'empresaId' => null,
            ...$trocas,
        ];
    }

    public function test_solicitacoes_exigem_sessao(): void
    {
        $this->getJson('/api/relatorios')->assertUnauthorized();
        $this->postJson('/api/relatorios', $this->solicitacaoValida())->assertUnauthorized();
    }

    public function test_solicitacao_e_cadastrada_entregue_e_excluida(): void
    {
        $id = $this->autenticado()
            ->postJson('/api/relatorios', $this->solicitacaoValida())
            ->assertCreated()
            ->assertJsonPath('data.status', 'Pendente')
            ->assertJsonPath('data.diasRestantes', 5)
            ->assertJsonPath('data.entregueEm', null)
            ->json('data.id');

        $this->putJson("/api/relatorios/{$id}", $this->solicitacaoValida([
            'status' => 'Entregue',
            'linkEntrega' => 'https://drive.google.com/dre',
        ]))
            ->assertOk()
            ->assertJsonPath('data.entregueEm', today()->toDateString())
            ->assertJsonPath('data.diasRestantes', null)
            ->assertJsonPath('data.linkEntrega', 'https://drive.google.com/dre');

        $this->putJson("/api/relatorios/{$id}", $this->solicitacaoValida(['status' => 'Em produção']))
            ->assertOk()
            ->assertJsonPath('data.entregueEm', null);

        $this->deleteJson("/api/relatorios/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('solicitacoes_relatorios', ['id' => $id]);
    }

    public function test_lista_vem_ordenada_pelo_prazo_e_marca_atraso(): void
    {
        SolicitacaoRelatorio::factory()->create(['titulo' => 'Depois', 'prazo' => today()->addDays(10)]);
        SolicitacaoRelatorio::factory()->atrasada()->create(['titulo' => 'Atrasada']);

        $this->autenticado()
            ->getJson('/api/relatorios')
            ->assertOk()
            ->assertJsonPath('data.0.titulo', 'Atrasada')
            ->assertJsonPath('data.0.diasRestantes', -3)
            ->assertJsonPath('data.1.titulo', 'Depois');
    }

    public function test_solicitacao_invalida_e_recusada(): void
    {
        $this->autenticado()
            ->postJson('/api/relatorios', $this->solicitacaoValida([
                'status' => 'Arquivada',
                'linkEntrega' => 'drive/relatorio',
                'empresaId' => 'nao-existe',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'linkEntrega', 'empresaId']);

        $this->assertDatabaseCount('solicitacoes_relatorios', 0);
    }
}
