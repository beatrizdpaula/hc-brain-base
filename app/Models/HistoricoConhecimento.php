<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um PDF de conversa do Hyperflow, vindo do Drive e ligado à empresa
 * quando o automacao_id do nome do arquivo bate com a carteira.
 */
#[Fillable([
    'empresa_id',
    'automacao_empresa_id',
    'drive_file_id',
    'nome',
    'atendente',
    'busca',
    'protocolo',
    'url_drive',
    'sincronizado_em',
])]
class HistoricoConhecimento extends Model
{
    protected $table = 'historico_conhecimentos';

    protected function casts(): array
    {
        return [
            'sincronizado_em' => 'datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }
}
