<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma linha da trilha de auditoria. Só é escrita por App\Support\Auditoria e
 * nunca é alterada: por isso não tem `updated_at`.
 */
#[Fillable(['user_id', 'autor', 'autor_area', 'origem', 'acao', 'entidade', 'registro_id', 'registro', 'alteracoes', 'ip', 'created_at'])]
class RegistroAuditoria extends Model
{
    protected $table = 'registros_auditoria';

    public const UPDATED_AT = null;

    public const ORIGEM_TELA = 'Tela';

    public const ORIGEM_SOFIA = 'Sofia';

    public const ORIGENS = [self::ORIGEM_TELA, self::ORIGEM_SOFIA];

    public const ACOES = ['criou', 'alterou', 'excluiu', 'abriu', 'entrou', 'saiu'];

    protected function casts(): array
    {
        return [
            'alteracoes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function autorAtual(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * O que cada pessoa pode ler da trilha. O Desenvolvedor e a área Gestão
     * leem tudo; o Administrador lê o que as pessoas do próprio setor fizeram;
     * quem não abre a tela de Auditoria não lê nada.
     *
     * @param  Builder<RegistroAuditoria>  $consulta
     */
    public function scopeVisivelPara(Builder $consulta, User $usuario): void
    {
        if (! $usuario->acessaTela('auditoria')) {
            $consulta->whereRaw('1 = 0');

            return;
        }

        if ($usuario->ehDesenvolvedor() || $usuario->area === User::AREA_GESTAO) {
            return;
        }

        $consulta->where('autor_area', $usuario->area);
    }

    /**
     * Busca livre por quem fez, o que foi mexido e o tipo de registro.
     *
     * @param  Builder<RegistroAuditoria>  $consulta
     */
    public function scopeBusca(Builder $consulta, string $termo): void
    {
        $termo = trim($termo);
        if ($termo === '') {
            return;
        }

        $como = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $termo).'%';

        $consulta->where(function (Builder $dentro) use ($como): void {
            $dentro->where('autor', 'like', $como)
                ->orWhere('registro', 'like', $como)
                ->orWhere('entidade', 'like', $como);
        });
    }
}
