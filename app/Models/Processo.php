<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'id', 'nome', 'descricao', 'area', 'responsavel',
    'frequencia', 'atualizado_em', 'etapas', 'ordem',
])]
class Processo extends Model
{
    use Auditavel;

    protected $table = 'processos';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['etapas' => 'array'];
    }
}
