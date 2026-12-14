<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Documento;
use App\Models\Projeto;
use App\Models\Reuniao;
use App\Support\Contadores;
use App\Support\GoogleAgenda;
use App\Support\Telas;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * O painel do Início. Os números e a atividade recente eram texto escrito na
 * view; agora saem das mesmas tabelas que as outras telas, então a primeira
 * tela conta a situação real da base.
 */
class InicioController extends Controller
{
    /** Quantos itens cada lista do painel mostra. */
    private const LIMITE = 5;

    /** Reuniões e projetos só entram para quem abre essas telas. */
    public function index(Request $request): JsonResponse
    {
        $veReunioes = $request->user()->acessaTela('reunioes');
        $veProjetos = $request->user()->acessaTela('projetos');

        return response()->json([
            'contadores' => Contadores::doInicio(),
            'proximasReunioes' => $veReunioes ? $this->proximasReunioes() : [],
            'atividade' => $this->atividadeRecente($veReunioes, $veProjetos),
        ]);
    }

    /**
     * Só o que ainda vai acontecer: Agendada e com data/hora no futuro.
     * Concluída/Cancelada e o que já passou hoje ficam de fora.
     *
     * @return list<array<string, string>>
     */
    private function proximasReunioes(): array
    {
        $agora = now(GoogleAgenda::FUSO);
        $hoje = $agora->toDateString();

        return Reuniao::query()
            ->with('empresa')
            ->whereDate('data', '>=', $hoje)
            ->where('status', 'Agendada')
            ->orderBy('data')
            ->orderBy('horario')
            ->limit(self::LIMITE * 4)
            ->get()
            ->filter(fn (Reuniao $reuniao) => $this->aindaVaiAcontecer($reuniao, $agora))
            ->take(self::LIMITE)
            ->values()
            ->map(fn (Reuniao $reuniao) => Collection::make(
                $this->itemDeReuniao($reuniao, proxima: true),
            )->except('ordem')->all())
            ->all();
    }

    /**
     * Histórico recente: reuniões já ocorridas ou concluídas, projetos e
     * documentos atualizados. Reunião futura agendada não entra aqui.
     *
     * @return list<array<string, string>>
     */
    private function atividadeRecente(bool $veReunioes, bool $veProjetos): array
    {
        $hoje = now(GoogleAgenda::FUSO)->toDateString();

        $reunioes = ! $veReunioes ? collect() : Reuniao::query()
            ->with('empresa')
            ->where(function ($consulta) use ($hoje): void {
                $consulta->whereDate('data', '<', $hoje)
                    ->orWhere('status', 'Concluída');
            })
            ->where('status', '!=', 'Cancelada')
            ->orderByDesc('data')
            ->orderByDesc('horario')
            ->limit(self::LIMITE)
            ->get()
            ->map(fn (Reuniao $reuniao) => $this->itemDeReuniao($reuniao, proxima: false));

        $projetos = ! $veProjetos ? collect() : Projeto::query()
            ->orderByDesc('updated_at')
            ->limit(self::LIMITE)
            ->get()
            ->map(fn (Projeto $projeto) => [
                'titulo' => $projeto->nome,
                'detalhe' => "{$projeto->progresso}% concluído · responsável: {$projeto->responsavel}",
                'etiqueta' => $projeto->status,
                'quando' => $projeto->updated_at->timezone(GoogleAgenda::FUSO)->format('d/m/Y'),
                'ordem' => $projeto->updated_at->format('Y-m-d H:i:s'),
                'destino' => 'projetos',
                'caminho' => Telas::caminho('projetos'),
            ]);

        $documentos = Documento::query()
            ->with('pasta')
            ->orderByDesc('updated_at')
            ->limit(self::LIMITE)
            ->get()
            ->map(fn (Documento $documento) => [
                'titulo' => $documento->nomeDoArquivo(),
                'detalhe' => 'Arquivado em '.($documento->pasta?->nome ?: 'Documentos'),
                'etiqueta' => $documento->demonstrativo ? 'Demonstrativo' : 'Documento',
                'quando' => $documento->updated_at->timezone(GoogleAgenda::FUSO)->format('d/m/Y'),
                'ordem' => $documento->updated_at->format('Y-m-d H:i:s'),
                'destino' => 'documentos',
                'caminho' => Telas::caminho('documentos'),
            ]);

        // Cota por tipo: senão documentos/projetos recém-atualizados empurram
        // todas as reuniões passadas para fora da lista.
        return $reunioes->take(4)
            ->concat($projetos->take(3))
            ->concat($documentos->take(3))
            ->sortByDesc('ordem')
            ->map(fn (array $item) => Collection::make($item)->except('ordem')->all())
            ->values()
            ->all();
    }

    /**
     * @return array{titulo: string, detalhe: string, etiqueta: string, quando: string, ordem: string, destino: string, caminho: string}
     */
    private function itemDeReuniao(Reuniao $reuniao, bool $proxima): array
    {
        $horario = is_string($reuniao->horario) && $reuniao->horario !== ''
            ? ' · '.$reuniao->horario
            : '';

        return [
            'titulo' => "Reunião de {$reuniao->tipo} — {$reuniao->nomeDaEmpresa()}",
            'detalhe' => (string) ($reuniao->resumo ?: ($proxima
                ? "Status: {$reuniao->status}{$horario}"
                : "Status: {$reuniao->status}")),
            'etiqueta' => $proxima ? $reuniao->status : $reuniao->tipo,
            'quando' => $reuniao->data->format('d/m/Y').$horario,
            'ordem' => $reuniao->data->format('Y-m-d').' '.($reuniao->horario ?: '00:00'),
            'destino' => 'reunioes',
            'caminho' => Telas::caminho('reunioes').'?reuniao='.$reuniao->id,
        ];
    }

    /** Mesma regra da agenda: sem horário no dia de hoje ainda conta como por vir. */
    private function aindaVaiAcontecer(Reuniao $reuniao, CarbonInterface $agora): bool
    {
        if ($reuniao->status !== 'Agendada') {
            return false;
        }

        $dia = $reuniao->data->timezone(GoogleAgenda::FUSO)->toDateString();
        $hoje = $agora->toDateString();

        if ($dia > $hoje) {
            return true;
        }

        if ($dia < $hoje) {
            return false;
        }

        if (! is_string($reuniao->horario) || $reuniao->horario === '') {
            return true;
        }

        if (! preg_match('/^(\d{1,2}):(\d{2})/', $reuniao->horario, $partes)) {
            return true;
        }

        $minutosDaReuniao = ((int) $partes[1]) * 60 + (int) $partes[2];
        $minutosAgora = $agora->hour * 60 + $agora->minute;

        return $minutosDaReuniao > $minutosAgora;
    }
}
