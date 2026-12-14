<?php

namespace App\Http\Middleware;

use App\Support\Telas;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Barra a tela e a API dela para quem não tem o perfil listado em `perfis`
 * no mapa de Telas. Esconder do menu não basta: a URL e a API continuam
 * abertas para quem souber o endereço.
 */
class AcessarTela
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, string $tela): Response
    {
        abort_unless(
            $request->user()?->acessaTela($tela) ?? false,
            403,
            'Seu perfil ou departamento não tem acesso a '.(Telas::porId($tela)['titulo'] ?? 'esta área').'.',
        );

        return $next($request);
    }
}
