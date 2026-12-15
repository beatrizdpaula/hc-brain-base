<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trilha de quem viu ou alterou o quê no HC Brain. O nome de quem fez fica
 * copiado na linha para continuar legível depois que o usuário for excluído.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('usuario');
            $table->string('acao');
            $table->string('entidade');
            $table->string('entidade_id')->nullable();
            $table->string('titulo');
            $table->json('alteracoes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->index();

            $table->index(['entidade', 'entidade_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditorias');
    }
};
