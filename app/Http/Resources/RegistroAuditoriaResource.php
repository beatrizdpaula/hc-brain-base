<?php

namespace App\Http\Resources;

use App\Models\RegistroAuditoria;
use App\Support\Auditoria;
use App\Support\GoogleAgenda;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RegistroAuditoria */
class RegistroAuditoriaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quando' => $this->created_at->setTimezone(GoogleAgenda::FUSO)->format('d/m/Y H:i'),
            'autor' => $this->autor,
            'autorArea' => $this->autor_area,
            'origem' => $this->origem,
            'acao' => $this->acao,
            'entidade' => $this->entidade,
            'registro' => $this->registro,
            'frase' => Auditoria::frase($this->resource),
            'alteracoes' => $this->alteracoes ?? [],
        ];
    }
}
