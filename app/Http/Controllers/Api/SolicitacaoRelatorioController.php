<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalvarSolicitacaoRelatorioRequest;
use App\Http\Resources\SolicitacaoRelatorioResource;
use App\Models\SolicitacaoRelatorio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SolicitacaoRelatorioController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $solicitacoes = SolicitacaoRelatorio::with('empresa')
            ->orderBy('prazo')
            ->orderBy('id')
            ->get();

        return SolicitacaoRelatorioResource::collection($solicitacoes);
    }

    public function store(SalvarSolicitacaoRelatorioRequest $request): JsonResponse
    {
        $solicitacao = SolicitacaoRelatorio::create($request->paraOBanco());

        return (new SolicitacaoRelatorioResource($solicitacao->load('empresa')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        SalvarSolicitacaoRelatorioRequest $request,
        SolicitacaoRelatorio $solicitacao,
    ): SolicitacaoRelatorioResource {
        $solicitacao->update($request->paraOBanco());

        return new SolicitacaoRelatorioResource($solicitacao->load('empresa'));
    }

    public function destroy(SolicitacaoRelatorio $solicitacao): Response
    {
        $solicitacao->delete();

        return response()->noContent();
    }
}
