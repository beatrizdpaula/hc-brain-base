<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Inscritos ganhos e perdidos no canal YouTube por mês, desde a criação do
 * canal (YouTube Analytics, como em Studio › Inscritos › Todo o período).
 */
#[Fillable(['periodo', 'ganhos', 'perdidos'])]
class InscricaoYoutubeMensal extends Model
{
    protected $table = 'inscricoes_youtube_mensais';
}
