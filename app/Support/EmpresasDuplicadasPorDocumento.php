<?php

namespace App\Support;

use App\Models\Empresa;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Une empresas da carteira que compartilham o mesmo CNPJ/CPF.
 */
class EmpresasDuplicadasPorDocumento
{
    /** @var list<string> */
    private const RELACOES_VARIAS = [
        'fontes',
        'receitas_mensais',
        'transacoes',
        'reunioes',
        'empresa_treinamento',
        'projetos',
        'solicitacoes_relatorios',
    ];

    /** @var list<string> */
    private const RELACOES_UNICAS = [
        'socios',
        'empresa_financeiros',
    ];

    /** @var list<string> */
    private array $falhas = [];

    public function digitos(mixed $documento): ?string
    {
        $digitos = preg_replace('/\D+/', '', (string) $documento) ?? '';

        return $digitos === '' ? null : $digitos;
    }

    /** @return list<string> */
    public function falhas(): array
    {
        return $this->falhas;
    }

    /**
     * @return int Quantidade de empresas removidas por serem duplicata.
     */
    public function unir(): int
    {
        $this->falhas = [];
        $grupos = [];

        foreach (Empresa::query()->get(['id', 'nome', 'automacao_id', 'documento', 'codigo']) as $empresa) {
            $documento = $this->digitos($empresa->documento);

            if ($documento === null) {
                continue;
            }

            $grupos[$documento][] = $empresa;
        }

        $unidas = 0;

        foreach ($grupos as $documento => $empresas) {
            if (count($empresas) < 2) {
                continue;
            }

            try {
                $unidas += DB::transaction(function () use ($empresas) {
                    return $this->unirGrupo($empresas);
                });
            } catch (Throwable $erro) {
                $this->falhas[] = "CNPJ/CPF {$documento}: ".$erro->getMessage();
            }
        }

        return $unidas;
    }

    /**
     * @param  list<Empresa>  $empresas
     */
    private function unirGrupo(array $empresas): int
    {
        usort($empresas, function (Empresa $a, Empresa $b): int {
            $porAutomacao = ((int) ($a->automacao_id === null)) <=> ((int) ($b->automacao_id === null));

            if ($porAutomacao !== 0) {
                return $porAutomacao;
            }

            $sufixoA = preg_match('/\s\(\d+\)\s*$/', (string) $a->nome) === 1 ? 1 : 0;
            $sufixoB = preg_match('/\s\(\d+\)\s*$/', (string) $b->nome) === 1 ? 1 : 0;

            if ($sufixoA !== $sufixoB) {
                return $sufixoA <=> $sufixoB;
            }

            return strcmp((string) $a->id, (string) $b->id);
        });

        $destino = array_shift($empresas);
        $unidas = 0;

        foreach ($empresas as $origem) {
            $this->absorver($origem->id, $destino->id);
            $unidas++;
        }

        if ($destino->automacao_id !== null && preg_match('/\s\(\d+\)\s*$/', (string) $destino->nome) === 1) {
            $nomeLimpo = trim(preg_replace('/\s\(\d+\)\s*$/', '', (string) $destino->nome) ?? (string) $destino->nome);

            if ($nomeLimpo !== '' && ! Empresa::query()->where('nome', $nomeLimpo)->whereKeyNot($destino->id)->exists()) {
                $destino->forceFill(['nome' => $nomeLimpo])->save();
            }
        }

        return $unidas;
    }

    public function absorver(string $origemId, string $destinoId): void
    {
        if ($origemId === $destinoId || ! Empresa::query()->whereKey($origemId)->exists()) {
            return;
        }

        foreach (self::RELACOES_UNICAS as $tabela) {
            if (! Schema::hasTable($tabela)) {
                continue;
            }

            if (DB::table($tabela)->where('empresa_id', $destinoId)->exists()) {
                DB::table($tabela)->where('empresa_id', $origemId)->delete();

                continue;
            }

            DB::table($tabela)->where('empresa_id', $origemId)->update(['empresa_id' => $destinoId]);
        }

        foreach (self::RELACOES_VARIAS as $tabela) {
            if (! Schema::hasTable($tabela)) {
                continue;
            }

            if ($tabela === 'empresa_treinamento') {
                $jaNoDestino = DB::table($tabela)->where('empresa_id', $destinoId)->pluck('treinamento_id');
                DB::table($tabela)
                    ->where('empresa_id', $origemId)
                    ->whereIn('treinamento_id', $jaNoDestino)
                    ->delete();
            }

            $this->moverRelacaoComRetry($tabela, $origemId, $destinoId);
        }

        Empresa::query()->whereKey($origemId)->delete();
    }

    private function moverRelacaoComRetry(string $tabela, string $origemId, string $destinoId): void
    {
        $tentativas = 0;

        while (true) {
            try {
                DB::table($tabela)->where('empresa_id', $origemId)->update(['empresa_id' => $destinoId]);

                return;
            } catch (QueryException $erro) {
                $tentativas++;

                if ($tentativas >= 3 || ! str_contains($erro->getMessage(), 'Lock wait timeout')) {
                    throw $erro;
                }

                usleep(250_000 * $tentativas);
            }
        }
    }
}
