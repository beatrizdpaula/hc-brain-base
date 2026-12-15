<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Desativar alguém na tela de Usuários corta o acesso na hora: a sessão
 * aberta e o "lembrar de mim" de quem ficou Inativo deixam de valer na
 * próxima requisição, sem esperar a sessão expirar.
 */
class EncerrarAcessoInativo
{
    private const MENSAGEM = 'Seu acesso ao HC Brain está inativo. Fale com o administrador do seu setor.';

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario === null || $usuario->estaAtivo()) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            abort(401, self::MENSAGEM);
        }

        return redirect('/login')->withErrors(['email' => self::MENSAGEM]);
    }
}
