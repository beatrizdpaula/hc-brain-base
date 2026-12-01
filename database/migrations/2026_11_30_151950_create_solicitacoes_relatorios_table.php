<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pedidos de relatório: quem pediu, o que precisa, para quando e onde está a
 * entrega. O histórico fica na base para servir de modelo ao próximo pedido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitacoes_relatorios', function (Blueprint $table) {
            $table->id();
            $table->string('titulo');
            $table->text('descricao');
            $table->string('solicitante');
            $table->string('area');
            $table->string('responsavel')->nullable();
            $table->string('empresa_id')->nullable();
            $table->string('status');
            $table->string('prioridade');
            $table->date('prazo');
            $table->date('entregue_em')->nullable();
            $table->string('link_entrega', 2048)->nullable();
            $table->timestamps();

            $table->foreign('empresa_id')->references('id')->on('empresas')->nullOnDelete();
            $table->index(['status', 'prazo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitacoes_relatorios');
    }
};
