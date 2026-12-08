<?php

namespace App\Console\Commands;

use App\Models\Empresa;
use App\Models\Socio;
use Database\Seeders\ImportEmpresasSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use stdClass;

/**
 * Traz as empresas do automacao-2-hc para a carteira do HC Brain.
 *
 * O automacao-2-hc é a fonte da verdade: nome, setor, status e sócio são
 * regravados a cada execução, então editar por aqui uma empresa que veio de lá
 * só dura até a próxima sincronização. Reuniões, fontes e financeiro são do
 * HC Brain e ficam como estão. É seguro repetir: a empresa é reconhecida pelo
 * `automacao_id`; se ainda não houver vínculo, pelo CNPJ/CPF, para não
 * duplicar a mesma empresa que já veio da planilha. Sem documento, o nome
 * sem automação ainda desempata com o código interno da HC.
 */
class SincronizarEmpresas extends Command
{
    protected $signature = 'hc:sincronizar-empresas';

    protected $description = 'Traz as empresas do automacao-2-hc para a carteira do HC Brain';

    /** @var array<string, array{0: string, 1: string}> status no automacao-2-hc => [rótulo, cor da etiqueta] */
    private const STATUS = [
        'ACTIVE' => ['Ativo', 'green'],
        'IN_OPENING' => ['Em abertura', 'blue'],
        'IN_TRANSFER' => ['Em transferência', 'purple'],
        'IN_DISCONNECTION' => ['Em desligamento', 'yellow'],
        'BLOCKED' => ['Bloqueado', 'red'],
        'INACTIVE' => ['Inativo', 'gray'],
    ];

    private const NAO_INFORMADO = '—';

    /** @var list<string> Tabelas com várias linhas por empresa. */
    private const RELACOES_VARIAS = [
        'fontes',
        'receitas_mensais',
        'transacoes',
        'reunioes',
        'empresa_treinamento',
        'projetos',
        'solicitacoes_relatorios',
    ];

    /** @var list<string> Tabelas 1:1 — se o destino já tem linha, a da origem some. */
    private const RELACOES_UNICAS = [
        'socios',
        'empresa_financeiros',
    ];

    public function handle(): int
    {
        try {
            $origem = DB::connection('automacao');
            $companies = $this->companies($origem);
            $socios = $this->sociosPorCompany($origem);
        } catch (QueryException $erro) {
            $this->components->error('Não foi possível ler o banco do automacao-2-hc: '.$erro->getMessage());

            return self::FAILURE;
        }

        $existentes = Empresa::query()->get(['id', 'nome', 'automacao_id', 'documento']);
        $idPorCompany = $existentes->whereNotNull('automacao_id')->pluck('id', 'automacao_id')->all();
        $idsOcupados = $existentes->pluck('id')->flip()->all();
        $donoDoNome = $existentes->pluck('id', 'nome')->all();
        $livrePorDocumento = [];

        foreach ($existentes as $empresa) {
            if ($empresa->automacao_id !== null) {
                continue;
            }

            $documentoLivre = $this->digitosDocumento($empresa->documento);

            if ($documentoLivre !== null && ! isset($livrePorDocumento[$documentoLivre])) {
                $livrePorDocumento[$documentoLivre] = $empresa->id;
            }
        }

        $empresas = [];
        $linhasSocio = [];
        $novas = 0;
        /** @var array<string, string> origem_id => destino_id */
        $absorver = [];

        foreach ($companies as $company) {
            $documento = $this->documentoDe($company);
            $nomeBase = $this->nomeDe($company);
            $id = $idPorCompany[$company->id] ?? null;

            $id ??= $documento !== null ? ($livrePorDocumento[$documento] ?? null) : null;

            if ($id === null) {
                $id = $this->chaveLivre($nomeBase, $idsOcupados);
                $idsOcupados[$id] = true;
                $novas++;
            } else {
                $idPorCompany[$company->id] = $id;
                unset($livrePorDocumento[$documento ?? '']);
            }

            $documentoNaCarteira = $documento
                ?? $this->digitosDocumento($existentes->firstWhere('id', $id)?->documento);

            if ($documentoNaCarteira !== null) {
                foreach ($existentes as $outra) {
                    if ($outra->id === $id || $this->digitosDocumento($outra->documento) !== $documentoNaCarteira) {
                        continue;
                    }

                    // Só absorve a cópia sem vínculo, ou a que já aponta para esta company.
                    if ($outra->automacao_id !== null && (int) $outra->automacao_id !== (int) $company->id) {
                        continue;
                    }

                    $absorver[$outra->id] = $id;
                    unset($donoDoNome[$outra->nome]);
                }
            }

            $nome = $this->nomeUnico($company, $id, $donoDoNome);
            $donoDoNome[$nome] = $id;
            [$status, $statusTag] = $this->status($company);

            $empresas[] = [
                'id' => $id,
                'automacao_id' => $company->id,
                'codigo' => $this->codigoDe($company),
                'documento' => $documento,
                'documento_tipo' => $this->documentoTipoDe($company),
                'nome' => $nome,
                'setor' => $this->setor($company),
                'status' => $status,
                'status_tag' => $statusTag,
            ];

            $linhasSocio[] = ['empresa_id' => $id, ...$this->socio($company, $socios[$company->id] ?? null)];
        }

        $unidas = 0;

        DB::transaction(function () use ($empresas, $linhasSocio, $absorver, &$unidas) {
            foreach ($absorver as $origemId => $destinoId) {
                $this->absorverEmpresa($origemId, $destinoId);
                $unidas++;
            }

            [$comDocumento, $semDocumento] = $this->separarPorDocumento($empresas);

            foreach (array_chunk($comDocumento, 500) as $lote) {
                Empresa::upsert($lote, ['id'], [
                    'automacao_id', 'codigo', 'documento', 'documento_tipo',
                    'nome', 'setor', 'status', 'status_tag',
                ]);
            }

            foreach (array_chunk($semDocumento, 500) as $lote) {
                Empresa::upsert($lote, ['id'], [
                    'automacao_id', 'codigo',
                    'nome', 'setor', 'status', 'status_tag',
                ]);
            }

            foreach (array_chunk($linhasSocio, 500) as $lote) {
                Socio::upsert($lote, ['empresa_id'], ['nome', 'cargo', 'email', 'telefone', 'participacao', 'desde']);
            }

            $unidas += $this->unirDuplicatasRestantesPorDocumento();
        });

        if (config('hc.completar_cnpj_planilha')) {
            app(ImportEmpresasSeeder::class)->completarDocumentos();
            $unidas += DB::transaction(fn () => $this->unirDuplicatasRestantesPorDocumento());
        }

        $atualizadas = count($empresas) - $novas;
        $mensagem = count($empresas)." empresas sincronizadas: {$novas} novas e {$atualizadas} atualizadas.";

        if ($unidas > 0) {
            $mensagem .= " {$unidas} duplicata(s) unida(s) pelo CNPJ/CPF.";
        }

        $this->components->info($mensagem);

        return self::SUCCESS;
    }

    /**
     * Documento vazio não entra na atualização. Sem isso, a leitura do CNPJ
     * que o usuário da automação não enxerga gravaria nulo por cima do
     * número que a planilha já tinha preenchido.
     *
     * @param  list<array<string, mixed>>  $empresas
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function separarPorDocumento(array $empresas): array
    {
        $comDocumento = [];
        $semDocumento = [];

        foreach ($empresas as $empresa) {
            if (filled($empresa['documento'])) {
                $comDocumento[] = $empresa;

                continue;
            }

            unset($empresa['documento'], $empresa['documento_tipo']);
            $semDocumento[] = $empresa;
        }

        return [$comDocumento, $semDocumento];
    }

    /**
     * Rascunho fica de fora porque ainda não é cliente. Empresa excluída no
     * automacao-2-hc continua vindo, com o status "Excluída", para não levar
     * junto as reuniões registradas aqui.
     *
     * @return Collection<int, object>
     */
    private function companies(ConnectionInterface $origem): Collection
    {
        $companies = $origem->table('companies')
            ->where('draft', false)
            ->orderBy('id')
            ->get([
                'id', 'code', 'name', 'trade_name', 'status', 'metier',
                'segment_type', 'contract_start_date', 'deleted_at',
            ]);

        $documentos = $this->documentosPorCompany($origem);

        return $companies->each(function (stdClass $company) use ($documentos): void {
            $documento = $documentos[$company->id] ?? null;
            $company->document_number = $documento->document_number ?? null;
            $company->document_type = $documento->document_type ?? null;
        });
    }

    /**
     * CNPJ/CPF numa leitura à parte: se o usuário de leitura não puder ver
     * essas colunas, código e status continuam sendo gravados.
     *
     * @return array<int, object>
     */
    private function documentosPorCompany(ConnectionInterface $origem): array
    {
        $ultimo = null;

        foreach ([['id', 'document_number', 'document_type'], ['id', 'document_number']] as $colunas) {
            try {
                return $origem->table('companies')
                    ->where('draft', false)
                    ->get($colunas)
                    ->keyBy('id')
                    ->all();
            } catch (QueryException $erro) {
                $this->limparConsultaFalhada($origem);
                $ultimo = $erro;
            }
        }

        $this->components->warn('CNPJ/CPF da automação não foi lido: '.($ultimo?->getMessage() ?? 'consulta recusada'));

        return [];
    }

    /**
     * No Postgres, uma coluna sem permissão aborta a transação da conexão.
     * Sem este rollback, a leitura seguinte de código e status também falha.
     */
    private function limparConsultaFalhada(ConnectionInterface $origem): void
    {
        try {
            if ($origem->transactionLevel() > 0) {
                $origem->rollBack();

                return;
            }

            $origem->unprepared('ROLLBACK');
        } catch (\Throwable) {
            // Não havia transação aberta: a próxima leitura segue.
        }
    }

    /**
     * Um sócio por empresa: o administrador quando há, senão o vínculo mais
     * antigo ainda ativo, com o primeiro e-mail e telefone preenchidos dele.
     *
     * @return array<int, array{nome: string, administrador: bool, email: ?string, telefone: ?string}>
     */
    private function sociosPorCompany(ConnectionInterface $origem): array
    {
        $vinculos = $origem->table('company_partner')
            ->join('partners', 'partners.id', '=', 'company_partner.partner_id')
            ->whereNull('company_partner.deleted_at')
            ->whereNull('partners.deleted_at')
            ->where(fn ($query) => $query->whereNull('company_partner.status')->orWhere('company_partner.status', '!=', 'INACTIVE'))
            ->orderByDesc('company_partner.is_administrator')
            ->orderBy('company_partner.id')
            ->get(['company_partner.company_id', 'company_partner.partner_id', 'company_partner.is_administrator', 'partners.name'])
            ->unique('company_id');

        $contatos = $origem->table('partner_contact')
            ->join('contacts', 'contacts.id', '=', 'partner_contact.contact_id')
            ->whereNull('partner_contact.deleted_at')
            ->whereNull('contacts.deleted_at')
            ->orderByDesc('partner_contact.is_primary_contact')
            ->orderBy('partner_contact.id')
            ->get(['partner_contact.partner_id', 'contacts.email', 'contacts.phone_number'])
            ->groupBy('partner_id');

        return $vinculos->mapWithKeys(function (object $vinculo) use ($contatos) {
            $doSocio = $contatos->get($vinculo->partner_id, collect());

            return [$vinculo->company_id => [
                'nome' => $vinculo->name,
                'administrador' => (bool) $vinculo->is_administrator,
                'email' => $doSocio->pluck('email')->first(fn (?string $email) => filled($email)),
                'telefone' => $doSocio->pluck('phone_number')->first(fn (?string $telefone) => filled($telefone)),
            ]];
        })->all();
    }

    private function nomeDe(object $company): string
    {
        return trim((string) $company->trade_name) ?: trim((string) $company->name);
    }

    private function codigoDe(object $company): ?string
    {
        $codigo = trim((string) $company->code);

        return $codigo === '' ? null : $codigo;
    }

    private function documentoDe(object $company): ?string
    {
        return $this->digitosDocumento($company->document_number ?? null);
    }

    private function digitosDocumento(mixed $documento): ?string
    {
        $digitos = preg_replace('/\D+/', '', (string) $documento) ?? '';

        return $digitos === '' ? null : $digitos;
    }

    /**
     * Junta a empresa da planilha (sem automacao_id) na que veio da automação
     * com o mesmo CNPJ/CPF, levando reuniões e o restante junto.
     */
    private function absorverEmpresa(string $origemId, string $destinoId): void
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

            DB::table($tabela)->where('empresa_id', $origemId)->update(['empresa_id' => $destinoId]);
        }

        Empresa::query()->whereKey($origemId)->delete();
    }

    /**
     * Limpa pares que já estão na carteira com o mesmo CNPJ/CPF — inclusive
     * quando a automação não devolveu o documento nesta execução.
     */
    private function unirDuplicatasRestantesPorDocumento(): int
    {
        $grupos = [];

        foreach (Empresa::query()->get(['id', 'nome', 'automacao_id', 'documento', 'codigo']) as $empresa) {
            $documento = $this->digitosDocumento($empresa->documento);

            if ($documento === null) {
                continue;
            }

            $grupos[$documento][] = $empresa;
        }

        $unidas = 0;

        foreach ($grupos as $empresas) {
            if (count($empresas) < 2) {
                continue;
            }

            usort($empresas, function (Empresa $a, Empresa $b): int {
                // Com automacao_id primeiro; sem sufixo "(551)" em seguida.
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

            foreach ($empresas as $origem) {
                $this->absorverEmpresa($origem->id, $destino->id);
                $unidas++;
            }

            if ($destino->automacao_id !== null && preg_match('/\s\(\d+\)\s*$/', (string) $destino->nome) === 1) {
                $nomeLimpo = trim(preg_replace('/\s\(\d+\)\s*$/', '', (string) $destino->nome) ?? (string) $destino->nome);

                if ($nomeLimpo !== '' && ! Empresa::query()->where('nome', $nomeLimpo)->whereKeyNot($destino->id)->exists()) {
                    $destino->forceFill(['nome' => $nomeLimpo])->save();
                }
            }
        }

        return $unidas;
    }

    /** @return 'CNPJ'|'CPF'|null */
    private function documentoTipoDe(object $company): ?string
    {
        $tipo = strtoupper(trim((string) ($company->document_type ?? '')));

        if (in_array($tipo, ['CNPJ', 'CPF'], true)) {
            return $tipo;
        }

        $digitos = preg_replace('/\D+/', '', (string) ($company->document_number ?? '')) ?? '';

        return match (strlen($digitos)) {
            14 => 'CNPJ',
            11 => 'CPF',
            default => null,
        };
    }

    /**
     * O nome é único na carteira. Duas empresas com o mesmo nome fantasia
     * (filiais, por exemplo) se diferenciam pelo código interno da HC.
     *
     * @param  array<string, string>  $donoDoNome
     */
    private function nomeUnico(object $company, string $id, array $donoDoNome): string
    {
        foreach ([$this->nomeDe($company), "{$this->nomeDe($company)} ({$company->code})"] as $nome) {
            if (($donoDoNome[$nome] ?? $id) === $id) {
                return $nome;
            }
        }

        return "{$this->nomeDe($company)} (#{$company->id})";
    }

    /**
     * Mesma regra do `Chave::apartirDe`, mas contra os ids já reservados nesta
     * execução, porque as empresas novas só são gravadas no fim, todas juntas.
     *
     * @param  array<string, bool>  $idsOcupados
     */
    private function chaveLivre(string $nome, array $idsOcupados): string
    {
        $base = Str::slug($nome) ?: 'empresa';
        $chave = $base;
        $sufixo = 2;

        while (isset($idsOcupados[$chave])) {
            $chave = "{$base}-{$sufixo}";
            $sufixo++;
        }

        return $chave;
    }

    /** O ramo de atuação quando preenchido; senão, o primeiro segmento da empresa. */
    private function setor(object $company): string
    {
        if (filled($company->metier)) {
            return trim($company->metier);
        }

        $segmentos = json_decode((string) $company->segment_type, true);
        $segmento = is_array($segmentos) ? ($segmentos[0] ?? null) : $company->segment_type;

        return filled($segmento) ? (string) $segmento : 'Não informado';
    }

    /** @return array{0: string, 1: string} */
    private function status(object $company): array
    {
        if ($company->deleted_at !== null) {
            return ['Excluída', 'gray'];
        }

        return self::STATUS[$company->status] ?? [Str::headline((string) $company->status), 'gray'];
    }

    /**
     * @param  array{nome: string, administrador: bool, email: ?string, telefone: ?string}|null  $socio
     * @return array{nome: string, cargo: string, email: string, telefone: string, participacao: string, desde: string}
     */
    private function socio(object $company, ?array $socio): array
    {
        $desde = $company->contract_start_date === null
            ? self::NAO_INFORMADO
            : 'Cliente desde '.Carbon::parse($company->contract_start_date)->locale('pt_BR')->translatedFormat('M/Y');

        return [
            'nome' => $socio['nome'] ?? 'Sócio não cadastrado',
            'cargo' => match ($socio['administrador'] ?? null) {
                true => 'Sócio administrador',
                false => 'Sócio',
                null => self::NAO_INFORMADO,
            },
            'email' => $socio['email'] ?? self::NAO_INFORMADO,
            'telefone' => $socio['telefone'] ?? self::NAO_INFORMADO,
            'participacao' => self::NAO_INFORMADO,
            'desde' => $desde,
        ];
    }
}
