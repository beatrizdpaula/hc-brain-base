<?php

namespace App\Http\Resources;

use App\Models\SolicitacaoRelatorio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SolicitacaoRelatorio */
class SolicitacaoRelatorioResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $aberta = in_array($this->status, SolicitacaoRelatorio::ABERTOS, true);

        return [
            'id' => $this->id,
            'titulo' => $this->titulo,
            'descricao' => $this->descricao,
            'solicitante' => $this->solicitante,
            'area' => $this->area,
            'responsavel' => $this->responsavel,
            'status' => $this->status,
            'prioridade' => $this->prioridade,
            'prazo' => $this->prazo->toDateString(),
            // Só o pedido em aberto corre contra o prazo; entregue ou cancelado não atrasa.
            'diasRestantes' => $aberta ? (int) today()->diffInDays($this->prazo, false) : null,
            'entregueEm' => $this->entregue_em?->toDateString(),
            'linkEntrega' => $this->link_entrega,
            'pedidoEm' => $this->created_at?->toDateString(),
            'empresaId' => $this->empresa_id,
            'empresa' => $this->whenLoaded('empresa', fn () => $this->empresa?->nome, null),
        ];
    }
}
