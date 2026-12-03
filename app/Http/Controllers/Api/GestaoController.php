<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\GestaoEstrategica;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GestaoController extends Controller
{
    public function periodos(Request $request): JsonResponse
    {
        self::autorizar($request);

        return response()->json(GestaoEstrategica::periodos());
    }

    public function show(Request $request, string $periodo): JsonResponse
    {
        self::autorizar($request);

        return response()->json(GestaoEstrategica::resumo(GestaoEstrategica::periodoOuAtual($periodo)));
    }

    private static function autorizar(Request $request): void
    {
        abort_unless($request->user()->acessaGestaoEstrategica(), 403, 'Só administradores e gestores veem a Gestão estratégica.');
    }
}
