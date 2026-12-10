<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PDFs de conversas (Hyperflow) sincronizados do Google Drive e
 * vinculados à empresa pelo automacao_id extraído do nome do arquivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historico_conhecimentos', function (Blueprint $table) {
            $table->id();
            $table->string('empresa_id')->nullable()->index();
            $table->unsignedBigInteger('automacao_empresa_id')->nullable()->index();
            $table->string('drive_file_id')->unique();
            $table->string('nome');
            $table->string('atendente')->nullable();
            $table->string('busca')->nullable();
            $table->string('protocolo')->nullable();
            $table->string('url_drive');
            $table->timestamp('sincronizado_em')->nullable();
            $table->timestamps();

            $table->foreign('empresa_id')->references('id')->on('empresas')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historico_conhecimentos');
    }
};
