<?php

namespace App\Models\Concerns;

use App\Support\Auditar;
use Illuminate\Database\Eloquent\Model;

/**
 * Registra na auditoria quem criou, alterou ou excluiu o registro. Upserts em
 * massa das sincronizações não disparam esses eventos e ficam de fora.
 */
trait Auditavel
{
    public static function bootAuditavel(): void
    {
        static::created(fn (Model $modelo) => Auditar::modelo($modelo, 'Criou'));
        static::updated(fn (Model $modelo) => Auditar::modelo($modelo, 'Alterou'));
        static::deleted(fn (Model $modelo) => Auditar::modelo($modelo, 'Excluiu'));
    }
}
