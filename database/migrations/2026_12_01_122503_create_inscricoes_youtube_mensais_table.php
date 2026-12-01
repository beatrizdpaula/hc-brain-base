<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico mensal de inscritos do YouTube (ganhos e perdidos) de todo o
 * período do canal. Fica fora de marketing_metricas para não transformar
 * cada mês desde a criação do canal em um período do painel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inscricoes_youtube_mensais', function (Blueprint $table) {
            $table->id();
            $table->string('periodo')->unique(); // YYYY-MM
            $table->unsignedInteger('ganhos')->default(0);
            $table->unsignedInteger('perdidos')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inscricoes_youtube_mensais');
    }
};
