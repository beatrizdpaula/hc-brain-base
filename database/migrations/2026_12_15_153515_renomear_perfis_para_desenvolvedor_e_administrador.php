<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O antigo Administrador (dono do sistema) vira Desenvolvedor, e o Gestor
 * vira o Administrador do setor. A ordem importa: primeiro libera o nome
 * "Administrador", depois o reaproveita para quem era Gestor.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('users')->where('perfil', 'Administrador')->update(['perfil' => 'Desenvolvedor']);
            DB::table('users')->where('perfil', 'Gestor')->update(['perfil' => 'Administrador']);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('users')->where('perfil', 'Administrador')->update(['perfil' => 'Gestor']);
            DB::table('users')->where('perfil', 'Desenvolvedor')->update(['perfil' => 'Administrador']);
        });
    }
};
