<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * O Administrador cuida do próprio setor: só vê as pessoas dele e só cadastra,
 * altera ou exclui Colaboradores dele. Outro Administrador e o Desenvolvedor
 * ficam fora do seu alcance.
 */
class UsuariosPorSetorTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $perfil, string $area): User
    {
        return User::create([
            'name' => fake()->unique()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'senha-forte-123',
            'perfil' => $perfil,
            'area' => $area,
            'status' => 'Ativo',
        ]);
    }

    /** @return array{nome: string, email: string, perfil: string, area: string, status: string} */
    private function edicao(User $alvo, string $perfil, ?string $area = null): array
    {
        return [
            'nome' => $alvo->name,
            'email' => $alvo->email,
            'perfil' => $perfil,
            'area' => $area ?? $alvo->area,
            'status' => 'Ativo',
        ];
    }

    public function test_administrador_ve_so_o_proprio_setor_e_so_os_colaboradores_sao_gerenciaveis(): void
    {
        $administrador = $this->usuario('Administrador', 'Comercial');
        $colaborador = $this->usuario('Colaborador', 'Comercial');
        $outroAdministrador = $this->usuario('Administrador', 'Comercial');
        $this->usuario('Colaborador', 'Financeiro');

        $usuarios = collect($this->actingAs($administrador)->getJson('/api/usuarios')->assertOk()->json('data'))
            ->pluck('gerenciavel', 'email');

        $this->assertEqualsCanonicalizing(
            [$administrador->email, $colaborador->email, $outroAdministrador->email],
            $usuarios->keys()->all(),
        );
        $this->assertTrue($usuarios[$colaborador->email]);
        $this->assertFalse($usuarios[$outroAdministrador->email]);
        $this->assertFalse($usuarios[$administrador->email]);
    }

    public function test_administrador_edita_colaborador_do_proprio_setor_mas_nao_o_promove(): void
    {
        $administrador = $this->usuario('Administrador', 'Comercial');
        $colaborador = $this->usuario('Colaborador', 'Comercial');

        $this->actingAs($administrador)
            ->putJson("/api/usuarios/{$colaborador->id}", $this->edicao($colaborador, 'Administrador'))
            ->assertForbidden();
        $this->assertSame('Colaborador', $colaborador->fresh()->perfil);

        $this->putJson("/api/usuarios/{$colaborador->id}", [...$this->edicao($colaborador, 'Colaborador'), 'nome' => 'Nome Novo'])
            ->assertOk();
        $this->assertSame('Nome Novo', $colaborador->fresh()->name);
    }

    public function test_administrador_nao_rebaixa_nem_exclui_outro_administrador(): void
    {
        $administrador = $this->usuario('Administrador', 'Comercial');
        $outroAdministrador = $this->usuario('Administrador', 'Comercial');

        $this->actingAs($administrador)
            ->putJson("/api/usuarios/{$outroAdministrador->id}", $this->edicao($outroAdministrador, 'Colaborador'))
            ->assertForbidden();
        $this->deleteJson("/api/usuarios/{$outroAdministrador->id}")->assertForbidden();

        $this->assertSame('Administrador', $outroAdministrador->fresh()->perfil);
    }

    public function test_administrador_nao_altera_colaborador_de_outro_setor_nem_leva_o_seu_para_outro(): void
    {
        $administrador = $this->usuario('Administrador', 'Comercial');
        $colaboradorDoSetor = $this->usuario('Colaborador', 'Comercial');
        $colaboradorDeOutroSetor = $this->usuario('Colaborador', 'Financeiro');

        $this->actingAs($administrador)
            ->putJson("/api/usuarios/{$colaboradorDeOutroSetor->id}", $this->edicao($colaboradorDeOutroSetor, 'Colaborador'))
            ->assertForbidden();
        $this->deleteJson("/api/usuarios/{$colaboradorDeOutroSetor->id}")->assertForbidden();
        $this->putJson("/api/usuarios/{$colaboradorDoSetor->id}", $this->edicao($colaboradorDoSetor, 'Colaborador', 'Financeiro'))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $colaboradorDeOutroSetor->id]);
        $this->assertSame('Comercial', $colaboradorDoSetor->fresh()->area);
    }

    public function test_administrador_exclui_colaborador_do_proprio_setor(): void
    {
        $administrador = $this->usuario('Administrador', 'Comercial');
        $colaborador = $this->usuario('Colaborador', 'Comercial');

        $this->actingAs($administrador)->deleteJson("/api/usuarios/{$colaborador->id}")->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $colaborador->id]);
    }

    public function test_administrador_nao_cadastra_em_outro_setor(): void
    {
        $this->actingAs($this->usuario('Administrador', 'Comercial'))->postJson('/api/usuarios', [
            'nome' => 'Conta Nova',
            'email' => 'conta.nova@healthcare.com.br',
            'senha' => 'senha-forte-123',
            'perfil' => 'Colaborador',
            'area' => 'Financeiro',
            'status' => 'Ativo',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'conta.nova@healthcare.com.br']);
    }

    public function test_desenvolvedor_rebaixa_administrador_de_qualquer_setor(): void
    {
        $desenvolvedor = $this->usuario('Desenvolvedor', 'Gestão');
        $administrador = $this->usuario('Administrador', 'Financeiro');

        $this->actingAs($desenvolvedor)
            ->putJson("/api/usuarios/{$administrador->id}", $this->edicao($administrador, 'Colaborador'))
            ->assertOk();

        $this->assertSame('Colaborador', $administrador->fresh()->perfil);
    }
}
