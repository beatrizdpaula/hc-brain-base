<?php

namespace App\Models\Concerns;

use App\Support\Auditoria;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo cujo cadastro, alteração e exclusão entram na trilha de auditoria.
 * Vale para qualquer caminho que passe pelo Eloquent: tela, API ou Sofia.
 */
trait Auditavel
{
    public static function bootAuditavel(): void
    {
        static::created(fn (Model $modelo) => Auditoria::registrarModelo('criou', $modelo));
        static::updated(fn (Model $modelo) => Auditoria::registrarModelo('alterou', $modelo));
        static::deleted(fn (Model $modelo) => Auditoria::registrarModelo('excluiu', $modelo));
    }
}
