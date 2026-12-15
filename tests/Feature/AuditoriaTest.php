<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Empresa;
use App\Models\Projeto;
use App\Models\User;
use App\Support\Telas;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private User $administrador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UsuarioSeeder::class);
        $this->administrador = User::query()->where('perfil', 'Administrador')->firstOrFail();
    }

    public function test_registra_quem_criou_alterou_e_excluiu_com_o_antes_e_depois(): void
    {
        $this->actingAs($this->administrador);

        $id = $this->postJson('/api/projetos', $this->projeto(['nome' => 'Portal do paciente']))
            ->assertCreated()
            ->json('data.id');

        $this->putJson("/api/projetos/{$id}", $this->projeto(['nome' => 'Portal do paciente', 'progresso' => 40]))->assertOk();
        $this->deleteJson("/api/projetos/{$id}")->assertNoContent();

        $registros = Auditoria::query()->where('entidade', 'Projeto')->orderBy('id')->get();

        $this->assertSame(['Criou', 'Alterou', 'Excluiu'], $registros->pluck('acao')->all());
        $this->assertSame('Portal do paciente', $registros[0]->titulo);
        $this->assertSame($this->administrador->id, $registros[0]->user_id);
        $this->assertSame(['progresso' => ['de' => '0', 'para' => '40']], $registros[1]->alteracoes);
    }

    public function test_senha_aparece_so_como_alterada_e_ultimo_acesso_nao_conta(): void
    {
        $colega = User::query()->where('perfil', 'Colaborador')->firstOrFail();

        $this->actingAs($this->administrador)
            ->putJson("/api/usuarios/{$colega->id}", [
                'nome' => $colega->name,
                'email' => $colega->email,
                'perfil' => $colega->perfil,
                'area' => $colega->area,
                'status' => $colega->status,
                'senha' => 'uma-senha-nova-123',
            ])
            ->assertOk();

        $colega->refresh()->forceFill(['ultimo_acesso' => now()->addHour()])->save();

        $registros = Auditoria::query()->where('entidade', 'Usuário')->get();
        $this->assertCount(1, $registros);
        $this->assertSame(['password' => ['de' => null, 'para' => '(alterado)']], $registros[0]->alteracoes);
    }

    public function test_alteracao_sem_ninguem_logado_nao_entra_na_trilha(): void
    {
        Empresa::query()->create(['id' => 'sincronizada', 'nome' => 'Sincronizada', 'setor' => 'Saúde', 'status' => 'Ativo', 'status_tag' => 'green']);

        $this->assertDatabaseCount('auditorias', 0);
    }

    public function test_registra_entrada_login_recusado_e_saida(): void
    {
        $this->post('/login', ['email' => $this->administrador->email, 'password' => 'errada'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $this->administrador->email, 'password' => config('hc.senha_semeada')])->assertRedirect('/');
        $this->post('/logout')->assertRedirect('/login');

        $registros = Auditoria::query()->where('entidade', 'Acesso')->orderBy('id')->get();

        $this->assertSame(['Login recusado', 'Entrou', 'Saiu'], $registros->pluck('acao')->all());
        $this->assertSame($this->administrador->id, $registros[0]->user_id);
        $this->assertSame($this->administrador->email, $registros[0]->titulo);
    }

    public function test_registra_tela_e_ficha_aberta_sem_repetir_em_poucos_minutos(): void
    {
        $this->withoutVite();
        Empresa::query()->create(['id' => 'clinica', 'nome' => 'Clínica Vida', 'setor' => 'Saúde', 'status' => 'Ativo', 'status_tag' => 'green']);

        $this->actingAs($this->administrador);
        $this->get('/clientes/clinica')->assertOk();
        $this->get('/clientes/clinica')->assertOk();
        $this->get('/projetos')->assertOk();
        $this->getJson('/api/projetos')->assertOk();

        $this->travel(11)->minutes();
        $this->get('/clientes/clinica')->assertOk();

        $vistos = Auditoria::query()->where('acao', 'Visualizou')->orderBy('id')->get();
        $this->assertSame(
            [['Empresa', 'clinica', 'Clínica Vida'], ['Tela', 'projetos', 'Projetos'], ['Empresa', 'clinica', 'Clínica Vida']],
            $vistos->map(fn (Auditoria $registro) => [$registro->entidade, $registro->entidade_id, $registro->titulo])->all(),
        );
    }

    public function test_so_administrador_abre_a_auditoria(): void
    {
        $gestor = User::query()->where('perfil', 'Gestor')->firstOrFail();

        $this->actingAs($gestor)->get('/auditoria')->assertForbidden();
        $this->getJson('/api/auditoria')->assertForbidden();
        $this->assertNotContains('auditoria', array_column(Telas::menuPara($gestor), 'id'));
        $this->assertContains('auditoria', array_column(Telas::menuPara($this->administrador), 'id'));
    }

    public function test_lista_filtra_e_pagina(): void
    {
        $this->actingAs($this->administrador);
        Projeto::query()->create([...$this->projetoNoBanco(), 'id' => 'p1', 'nome' => 'Portal']);
        Projeto::query()->create([...$this->projetoNoBanco(), 'id' => 'p2', 'nome' => 'Intranet']);
        Auditoria::query()->create([
            'usuario' => 'Antigo', 'acao' => 'Alterou', 'entidade' => 'Projeto', 'titulo' => 'Portal',
            'created_at' => now()->subDays(40),
        ]);

        $this->getJson('/api/auditoria?acao=Criou&busca=portal')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.titulo', 'Portal')
            ->assertJsonPath('data.0.usuario', $this->administrador->name)
            ->assertJsonPath('opcoes.usuarios.0.id', $this->administrador->id);

        $this->getJson('/api/auditoria?de='.now()->subDays(41)->toDateString().'&ate='.now()->subDays(39)->toDateString())
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.usuario', 'Antigo');
    }

    public function test_trilha_com_mais_de_um_ano_e_apagada(): void
    {
        Auditoria::query()->create(['usuario' => 'X', 'acao' => 'Entrou', 'entidade' => 'Acesso', 'titulo' => 'velho', 'created_at' => now()->subDays(400)]);
        Auditoria::query()->create(['usuario' => 'X', 'acao' => 'Entrou', 'entidade' => 'Acesso', 'titulo' => 'novo', 'created_at' => now()->subDays(10)]);

        $this->artisan('model:prune', ['--model' => [Auditoria::class]])->assertSuccessful();

        $this->assertSame(['novo'], Auditoria::query()->pluck('titulo')->all());
    }

    /** @return array<string, mixed> */
    private function projeto(array $dados): array
    {
        return [
            'descricao' => 'Área logada para acompanhar exames.',
            'status' => 'Planejado',
            'prioridade' => 'Alta',
            'responsavel' => 'Ana Souza',
            'area' => 'Projetos',
            'progresso' => 0,
            'inicio' => '2026-10-01',
            'prazo' => '2027-02-01',
            'empresaId' => null,
            ...$dados,
        ];
    }

    /** @return array<string, mixed> */
    private function projetoNoBanco(): array
    {
        return [
            'descricao' => 'Teste',
            'status' => 'Planejado',
            'prioridade' => 'Alta',
            'responsavel' => 'Ana',
            'area' => 'Projetos',
            'progresso' => 0,
            'inicio' => '2026-10-01',
            'prazo' => '2027-02-01',
            'ordem' => 1,
        ];
    }
}
