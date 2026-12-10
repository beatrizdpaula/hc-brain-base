<?php

namespace App\Console\Commands;

use App\Models\Empresa;
use App\Models\HistoricoConhecimento;
use App\Support\GoogleDrive;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/**
 * Lê os PDFs de conversa (Hyperflow) na pasta do Drive e grava o vínculo
 * com a empresa pelo automacao_id embutido no nome do arquivo.
 */
class SincronizarHistoricosDrive extends Command
{
    protected $signature = 'hc:sincronizar-historicos-drive';

    protected $description = 'Sincroniza o histórico de conhecimento (PDFs) a partir do Google Drive';

    public function handle(): int
    {
        if (! GoogleDrive::configurada()) {
            $this->components->error('Defina HC_DRIVE_HISTORICOS_FOLDER_ID com a pasta compartilhada do Drive.');

            return self::FAILURE;
        }

        try {
            $pdfs = GoogleDrive::listarPdfsRecursivo();
        } catch (RuntimeException $erro) {
            $this->components->error($erro->getMessage());

            return self::FAILURE;
        } catch (Throwable $erro) {
            report($erro);
            $this->components->error('Falha ao listar o Drive: '.$erro->getMessage());

            return self::FAILURE;
        }

        $empresas = Empresa::query()->get(['id', 'automacao_id', 'codigo']);
        $empresaPorAutomacao = $empresas->whereNotNull('automacao_id')->pluck('id', 'automacao_id')->all();
        $empresaPorCodigo = $empresas
            ->filter(fn (Empresa $empresa) => filled($empresa->codigo) && ctype_digit(trim((string) $empresa->codigo)))
            ->mapWithKeys(fn (Empresa $empresa) => [(int) trim((string) $empresa->codigo) => $empresa->id])
            ->all();

        $novos = 0;
        $atualizados = 0;
        $semEmpresa = 0;
        $porCodigo = 0;
        $ignorados = 0;
        $agora = now();

        foreach ($pdfs as $pdf) {
            $meta = GoogleDrive::interpretarNome($pdf['nome']);

            if ($meta === null || $meta['automacao_empresa_id'] === null) {
                $ignorados++;

                continue;
            }

            $automacaoId = $meta['automacao_empresa_id'];
            $empresaId = $empresaPorAutomacao[$automacaoId] ?? null;

            if ($empresaId === null && isset($empresaPorCodigo[$automacaoId])) {
                $empresaId = $empresaPorCodigo[$automacaoId];
                $porCodigo++;
            }

            if ($empresaId === null) {
                $semEmpresa++;
            }

            $atributos = [
                'empresa_id' => $empresaId,
                'automacao_empresa_id' => $automacaoId,
                'nome' => $pdf['nome'],
                'atendente' => $meta['atendente'] ?? $pdf['atendente'],
                'busca' => $meta['busca'],
                'protocolo' => $meta['protocolo'],
                'url_drive' => $pdf['url'] !== '' ? $pdf['url'] : GoogleDrive::urlDoArquivo($pdf['id']),
                'sincronizado_em' => $agora,
            ];

            $existente = HistoricoConhecimento::query()
                ->where('drive_file_id', $pdf['id'])
                ->first();

            if ($existente === null) {
                HistoricoConhecimento::query()->create([
                    'drive_file_id' => $pdf['id'],
                    ...$atributos,
                ]);
                $novos++;

                continue;
            }

            $existente->update($atributos);
            $atualizados++;
        }

        $this->components->info(sprintf(
            'Históricos Drive: %d PDF(s) lidos, %d novo(s), %d atualizado(s), %d vinculado(s) pelo código, %d sem empresa na carteira, %d ignorado(s). Leitura: %s.',
            count($pdfs),
            $novos,
            $atualizados,
            $porCodigo,
            $semEmpresa,
            $ignorados,
            GoogleDrive::fonteDaUltimaListagem(),
        ));

        if (GoogleDrive::fonteDaUltimaListagem() !== 'api') {
            $this->components->warn(
                'Sem Drive API: a listagem pública pode não trazer todos os PDFs de pastas grandes. Defina HC_DRIVE_API_KEY.',
            );
        }

        return self::SUCCESS;
    }
}
