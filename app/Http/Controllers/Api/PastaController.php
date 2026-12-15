<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalvarPastaRequest;
use App\Models\Pasta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Qualquer pessoa cria uma pasta; renomear ou excluir mexe nos documentos
 * de todo mundo, então fica com quem cuida do acervo.
 */
class PastaController extends Controller
{
    private const SO_QUEM_CUIDA_DO_ACERVO = 'Só administradores e desenvolvedores renomeiam ou excluem pastas.';

    public function store(SalvarPastaRequest $request): JsonResponse
    {
        $pasta = Pasta::create([
            'nome' => $request->string('nome')->toString(),
            'ordem' => (int) Pasta::max('ordem') + 1,
        ]);

        return response()->json([
            'id' => $pasta->id,
            'nome' => $pasta->nome,
            'total' => 0,
        ], 201);
    }

    public function update(SalvarPastaRequest $request, Pasta $pasta): JsonResponse
    {
        abort_unless($request->user()->cuidaDoAcervo(), 403, self::SO_QUEM_CUIDA_DO_ACERVO);

        $pasta->update(['nome' => $request->string('nome')->toString()]);

        return response()->json([
            'id' => $pasta->id,
            'nome' => $pasta->nome,
            'total' => $pasta->documentos()->count(),
        ]);
    }

    /**
     * Excluir a pasta leva os arquivos dela junto. O banco apaga as linhas em
     * cascata, mas os arquivos no disco só somem se alguém os apagar — então
     * é aqui, antes do delete, que isso acontece.
     */
    public function destroy(Request $request, Pasta $pasta): Response
    {
        abort_unless($request->user()->cuidaDoAcervo(), 403, self::SO_QUEM_CUIDA_DO_ACERVO);

        $pasta->documentos->each->apagarArquivo();
        $pasta->delete();

        return response()->noContent();
    }
}
