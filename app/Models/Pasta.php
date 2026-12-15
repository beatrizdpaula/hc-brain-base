<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nome', 'ordem'])]
class Pasta extends Model
{
    use Auditavel;

    protected $table = 'pastas';

    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class);
    }
}
