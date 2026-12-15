<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * O antigo Administrador vira Desenvolvedor e o antigo Gestor vira
 * Administrador; a ordem importa para ninguém virar Desenvolvedor por engano.
 */
class RenomearPerfisTest extends TestCase
{
    use RefreshDatabase;

    public function test_renomeia_os_perfis_antigos_e_volta_atras(): void
    {
        $migracao = require database_path('migrations/2026_12_15_153515_renomear_perfis_para_desenvolvedor_e_administrador.php');

        $perfisAntigos = ['Administrador', 'Gestor', 'Colaborador'];
        $usuarios = collect($perfisAntigos)->map(fn (string $perfil) => User::create([
            'name' => "Antigo {$perfil}",
            'email' => fake()->unique()->safeEmail(),
            'password' => 'senha-forte-123',
            'perfil' => $perfil,
            'area' => 'Gestão',
            'status' => 'Ativo',
        ]));

        $migracao->up();

        $this->assertSame(
            ['Desenvolvedor', 'Administrador', 'Colaborador'],
            $usuarios->map(fn (User $usuario) => $usuario->fresh()->perfil)->all(),
        );

        $migracao->down();

        $this->assertSame($perfisAntigos, $usuarios->map(fn (User $usuario) => $usuario->fresh()->perfil)->all());
    }
}
