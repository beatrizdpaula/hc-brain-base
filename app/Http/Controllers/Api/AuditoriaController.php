<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class AuditoriaController extends Controller
{
    private const POR_PAGINA = 50;

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'busca' => ['nullable', 'string', 'max:120'],
            'usuario' => ['nullable', 'integer'],
            'acao' => ['nullable', Rule::in(Auditoria::ACOES)],
            'entidade' => ['nullable', 'string', 'max:120'],
            'de' => ['nullable', 'date'],
            'ate' => ['nullable', 'date'],
            'pagina' => ['nullable', 'integer', 'min:1'],
        ]);

        $pagina = Auditoria::query()
            ->when($filtros['busca'] ?? null, function ($consulta, string $busca) {
                $termo = '%'.mb_strtolower($busca).'%';
                $consulta->where(fn ($ou) => $ou
                    ->whereRaw('lower(titulo) like ?', [$termo])
                    ->orWhereRaw('lower(usuario) like ?', [$termo])
                    ->orWhereRaw('lower(entidade_id) like ?', [$termo]));
            })
            ->when($filtros['usuario'] ?? null, fn ($consulta, int $id) => $consulta->where('user_id', $id))
            ->when($filtros['acao'] ?? null, fn ($consulta, string $acao) => $consulta->where('acao', $acao))
            ->when($filtros['entidade'] ?? null, fn ($consulta, string $entidade) => $consulta->where('entidade', $entidade))
            ->when($filtros['de'] ?? null, fn ($consulta, string $de) => $consulta->where('created_at', '>=', Carbon::parse($de)->startOfDay()))
            ->when($filtros['ate'] ?? null, fn ($consulta, string $ate) => $consulta->where('created_at', '<=', Carbon::parse($ate)->endOfDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::POR_PAGINA, page: $filtros['pagina'] ?? 1);

        return response()->json([
            'data' => collect($pagina->items())->map(fn (Auditoria $registro) => [
                'id' => $registro->id,
                'quando' => $registro->created_at->toIso8601String(),
                'usuarioId' => $registro->user_id,
                'usuario' => $registro->usuario,
                'acao' => $registro->acao,
                'entidade' => $registro->entidade,
                'entidadeId' => $registro->entidade_id,
                'titulo' => $registro->titulo,
                'alteracoes' => $registro->alteracoes ?? [],
                'ip' => $registro->ip,
            ])->all(),
            'meta' => [
                'pagina' => $pagina->currentPage(),
                'ultimaPagina' => $pagina->lastPage(),
                'total' => $pagina->total(),
                'porPagina' => $pagina->perPage(),
            ],
            'opcoes' => [
                'acoes' => Auditoria::ACOES,
                'entidades' => Auditoria::query()->distinct()->orderBy('entidade')->pluck('entidade')->all(),
                'usuarios' => Auditoria::query()
                    ->whereNotNull('user_id')
                    ->select('user_id', 'usuario')
                    ->distinct()
                    ->orderBy('usuario')
                    ->get()
                    ->unique('user_id')
                    ->map(fn (Auditoria $registro) => ['id' => $registro->user_id, 'nome' => $registro->usuario])
                    ->values()
                    ->all(),
            ],
        ]);
    }
}
