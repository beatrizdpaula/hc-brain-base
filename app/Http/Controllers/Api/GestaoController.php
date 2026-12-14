<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\GestaoEstrategica;
use Illuminate\Http\JsonResponse;

/** O acesso por perfil fica na rota (middleware `tela:gestao`). */
class GestaoController extends Controller
{
    public function periodos(): JsonResponse
    {
        return response()->json(GestaoEstrategica::periodos());
    }

    public function show(string $periodo): JsonResponse
    {
        return response()->json(GestaoEstrategica::resumo(GestaoEstrategica::periodoOuAtual($periodo)));
    }
}
