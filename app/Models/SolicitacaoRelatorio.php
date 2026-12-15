<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Database\Factories\SolicitacaoRelatorioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'titulo', 'descricao', 'solicitante', 'area', 'responsavel', 'empresa_id',
    'status', 'prioridade', 'prazo', 'entregue_em', 'link_entrega',
])]
class SolicitacaoRelatorio extends Model
{
    use Auditavel;

    /** @use HasFactory<SolicitacaoRelatorioFactory> */
    use HasFactory;

    protected $table = 'solicitacoes_relatorios';

    /** @var list<string> */
    public const STATUS = ['Pendente', 'Em produção', 'Entregue', 'Cancelada'];

    /** @var list<string> */
    public const PRIORIDADES = ['Alta', 'Média', 'Baixa'];

    /** Status que ainda correm contra o prazo. */
    public const ABERTOS = ['Pendente', 'Em produção'];

    protected function casts(): array
    {
        return [
            'prazo' => 'date',
            'entregue_em' => 'date',
        ];
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }
}
