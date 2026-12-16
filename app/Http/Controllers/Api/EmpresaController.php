<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AtualizarOmieEmpresaRequest;
use App\Http\Resources\EmpresaResource;
use App\Http\Resources\HistoricoConhecimentoResource;
use App\Http\Resources\ReuniaoResource;
use App\Http\Resources\TreinamentoResource;
use App\Models\Empresa;
use App\Models\ReceitaMensal;
use App\Models\Transacao;
use App\Support\Auditoria;
use App\Support\OmieFinanceiroSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Throwable;

class EmpresaController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $empresas = Empresa::with(['socio', 'ultimaReuniao', 'financeiro:id,empresa_id,regime'])
            ->withCount(['reunioes', 'fontes', 'historicosConhecimento'])
            ->orderBy('nome')
            ->get();

        return EmpresaResource::collection($empresas);
    }

    /**
     * Tudo o que o detalhe do cliente mostra, em uma resposta só. Honorários,
     * saldo e lançamentos só vão para quem abre o Financeiro.
     */
    public function show(Request $request, Empresa $empresa): JsonResponse
    {
        $empresa->load([
            'socio', 'fontes', 'ultimaReuniao', 'reunioes.empresa.socio', 'treinamentos',
            'historicosConhecimento', 'financeiro', 'omieApp',
        ]);

        $financeiro = $request->user()->acessaTela('financeiro') ? $empresa->financeiro : null;
        if ($financeiro !== null) {
            $empresa->load(['receitasMensais', 'transacoes']);
        }

        return response()->json([
            'empresa' => new EmpresaResource($empresa),
            'reunioes' => ReuniaoResource::collection($empresa->reunioes),
            'treinamentos' => TreinamentoResource::collection($empresa->treinamentos),
            'historicosConhecimento' => HistoricoConhecimentoResource::collection(
                $empresa->historicosConhecimento,
            ),
            'financeiro' => $financeiro === null ? null : [
                'regime' => $financeiro->regime,
                'desde' => $financeiro->desde->format('Y-m-d'),
                'meses' => $financeiro->mesesDeVida(),
                'primeiro' => $financeiro->primeiro,
                'atual' => $financeiro->atual,
                'total' => $financeiro->total,
                'saldo' => $financeiro->saldo,
                'receber' => $financeiro->receber,
                'despesas' => $financeiro->despesas,
                'margem' => $financeiro->margem,
                'receitaMensal' => $empresa->receitasMensais
                    ->map(fn (ReceitaMensal $item) => ['mes' => $item->mes, 'valor' => $item->valor])
                    ->all(),
                'transacoes' => $empresa->transacoes->map(fn (Transacao $item) => [
                    'data' => $item->data,
                    'desc' => $item->descricao,
                    'cat' => $item->categoria,
                    'tipo' => $item->tipo,
                    'valor' => $item->valor,
                    'status' => $item->status,
                ])->all(),
            ],
        ]);
    }

    /**
     * A carteira é só leitura no Brain: empresas entram pela sincronização
     * com a automação. Ninguém com acesso ao HC Brain cria ou edita por aqui.
     */
    public function store(Request $request): JsonResponse
    {
        abort(403, 'Empresas são só para consulta. O cadastro vem da automação.');
    }

    public function update(Request $request, Empresa $empresa): JsonResponse
    {
        abort(403, 'Empresas são só para consulta. O cadastro vem da automação.');
    }

    public function destroy(Empresa $empresa): Response
    {
        abort(403, 'Empresas são só para consulta. O cadastro vem da automação.');
    }

    /**
     * Único campo editável da carteira no Brain: o código do cliente no Omie,
     * necessário para puxar o financeiro sem CNPJ local.
     */
    public function atualizarOmie(AtualizarOmieEmpresaRequest $request, Empresa $empresa): EmpresaResource
    {
        $empresa->update([
            'omie_app_id' => $request->validated('omieAppId'),
            'omie_codigo_cliente' => $request->validated('omieCodigoCliente'),
        ]);

        return new EmpresaResource($empresa->load(['socio', 'ultimaReuniao', 'omieApp']));
    }

    /** Sincroniza agora o financeiro dessa empresa a partir do Omie. */
    public function sincronizarOmie(Request $request, Empresa $empresa): JsonResponse
    {
        $empresa->loadMissing('omieApp');

        if ($empresa->omie_codigo_cliente === null || $empresa->omieApp === null) {
            return response()->json([
                'message' => 'Escolha o app Omie e o código do cliente antes de sincronizar.',
            ], 422);
        }

        if (! $empresa->omieApp->estaPronta()) {
            return response()->json([
                'message' => 'O app Omie vinculado está inativo ou sem credenciais.',
            ], 503);
        }

        try {
            Auditoria::semRegistro(fn () => OmieFinanceiroSync::sincronizar($empresa->fresh(['omieApp'])));
        } catch (Throwable $erro) {
            report($erro);

            return response()->json([
                'message' => 'Falha ao sincronizar com o Omie: '.$erro->getMessage(),
            ], 502);
        }

        return $this->show($request, $empresa->fresh());
    }
}
