<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'usuario', 'acao', 'entidade', 'entidade_id', 'titulo', 'alteracoes', 'ip', 'created_at'])]
class Auditoria extends Model
{
    use MassPrunable;

    protected $table = 'auditorias';

    public const UPDATED_AT = null;

    public const ACOES = ['Criou', 'Alterou', 'Excluiu', 'Visualizou', 'Entrou', 'Saiu', 'Login recusado'];

    /** Quantos dias a trilha fica guardada antes de ser apagada pelo `model:prune`. */
    public const DIAS_GUARDADOS = 365;

    protected function casts(): array
    {
        return [
            'alteracoes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::DIAS_GUARDADOS));
    }
}
