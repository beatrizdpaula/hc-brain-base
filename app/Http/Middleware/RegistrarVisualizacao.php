<?php

namespace App\Http\Middleware;

use App\Models\Auditoria;
use App\Models\Empresa;
use App\Support\Auditar;
use App\Support\Telas;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registra na auditoria quem abriu cada tela e cada ficha de cliente. Só as
 * páginas contam, não a API que elas chamam, e a mesma página aberta de novo
 * em poucos minutos não gera outra linha.
 */
class RegistrarVisualizacao
{
    private const MINUTOS_SEM_REPETIR = 10;

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);

        $usuario = $request->user();
        $tela = Telas::porId((string) $request->route()?->getName());

        if ($usuario === null || ! $request->isMethod('GET') || $tela === null || ! $resposta->isSuccessful()) {
            return $resposta;
        }

        [$entidade, $entidadeId, $titulo] = $tela['id'] === 'cliente'
            ? $this->empresa((string) $request->route('empresa'))
            : ['Tela', $tela['id'], $tela['titulo']];

        $repetida = Auditoria::query()
            ->where('user_id', $usuario->id)
            ->where('acao', 'Visualizou')
            ->where('entidade', $entidade)
            ->where('entidade_id', $entidadeId)
            ->where('created_at', '>=', now()->subMinutes(self::MINUTOS_SEM_REPETIR))
            ->exists();

        if (! $repetida) {
            Auditar::registrar('Visualizou', $entidade, $entidadeId, $titulo, usuario: $usuario);
        }

        return $resposta;
    }

    /** @return array{string, string, string} */
    private function empresa(string $id): array
    {
        return ['Empresa', $id, Empresa::query()->whereKey($id)->value('nome') ?? $id];
    }
}
