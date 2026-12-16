<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trilha de auditoria: quem criou, alterou, excluiu ou abriu o quê, quando e
 * por onde (tela ou Sofia). O nome e a área de quem fez ficam copiados no
 * registro para a trilha continuar legível depois que o acesso for excluído.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registros_auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('autor');
            $table->string('autor_area')->nullable()->index();
            $table->string('origem', 20)->index();
            $table->string('acao', 20)->index();
            $table->string('entidade')->index();
            $table->string('registro_id')->nullable();
            $table->string('registro');
            $table->json('alteracoes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registros_auditoria');
    }
};
