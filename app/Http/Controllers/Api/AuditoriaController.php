<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RegistroAuditoriaResource;
use App\Models\RegistroAuditoria;
use App\Support\Auditoria;
use App\Support\GoogleAgenda;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Leitura da trilha de auditoria. A trilha só cresce, então ela sai paginada
 * e filtrada no servidor, e não inteira para o navegador filtrar.
 */
class AuditoriaController extends Controller
{
    public const POR_PAGINA = 50;

    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate([
            'busca' => ['nullable', 'string', 'max:255'],
            'acao' => ['nullable', Rule::in(RegistroAuditoria::ACOES)],
            'origem' => ['nullable', Rule::in(RegistroAuditoria::ORIGENS)],
            'entidade' => ['nullable', 'string', 'max:255'],
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $consulta = RegistroAuditoria::query()
            ->visivelPara($request->user())
            ->busca((string) ($filtros['busca'] ?? ''))
            ->latest('created_at')
            ->latest('id');

        foreach (['acao', 'origem', 'entidade'] as $coluna) {
            if (! empty($filtros[$coluna])) {
                $consulta->where($coluna, $filtros[$coluna]);
            }
        }

        // As datas da tela são dias de Brasília; o banco guarda no fuso da aplicação.
        if (! empty($filtros['de'])) {
            $consulta->where('created_at', '>=', $this->emFusoDaAplicacao(Carbon::parse($filtros['de'], GoogleAgenda::FUSO)->startOfDay()));
        }

        if (! empty($filtros['ate'])) {
            $consulta->where('created_at', '<=', $this->emFusoDaAplicacao(Carbon::parse($filtros['ate'], GoogleAgenda::FUSO)->endOfDay()));
        }

        return RegistroAuditoriaResource::collection($consulta->paginate(self::POR_PAGINA))
            ->additional(['entidades' => [...array_column(Auditoria::ENTIDADES, 0), Auditoria::ENTIDADE_ACESSO]]);
    }

    private function emFusoDaAplicacao(Carbon $momento): Carbon
    {
        return $momento->setTimezone(config('app.timezone'));
    }
}
