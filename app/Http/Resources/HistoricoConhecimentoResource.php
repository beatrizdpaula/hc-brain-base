<?php

namespace App\Http\Resources;

use App\Models\HistoricoConhecimento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HistoricoConhecimento */
class HistoricoConhecimentoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'atendente' => $this->atendente,
            'busca' => $this->busca,
            'protocolo' => $this->protocolo,
            'url' => $this->url_drive,
            'sincronizadoEm' => $this->sincronizado_em?->toIso8601String(),
        ];
    }
}
