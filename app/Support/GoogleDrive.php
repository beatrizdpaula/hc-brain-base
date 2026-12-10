<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Lista pastas e PDFs do Google Drive. Preferência: Drive API v3 com chave
 * (HC_DRIVE_API_KEY). Sem chave, lê pastas públicas compartilhadas via HTML
 * (embedded folderview + metadados da página).
 *
 * @phpstan-type ItemDrive array{id: string, nome: string, mime: string, url: string}
 */
final class GoogleDrive
{
    private const API = 'https://www.googleapis.com/drive/v3/files';

    private const PASTA_MIME = 'application/vnd.google-apps.folder';

    private const PDF_MIME = 'application/pdf';

    public static function pastaRaiz(): string
    {
        return (string) config('hc.historicos_drive.pasta_id', '');
    }

    public static function chaveApi(): ?string
    {
        $chave = config('hc.historicos_drive.api_key')
            ?: config('hc.marketing.youtube_api_key');

        return filled($chave) ? (string) $chave : null;
    }

    public static function configurada(): bool
    {
        return self::pastaRaiz() !== '';
    }

    /**
     * Lista recursiva de PDFs sob a pasta (subpastas de atendente inclusive).
     *
     * @return list<ItemDrive&array{atendente: ?string}>
     */
    public static function listarPdfsRecursivo(?string $pastaId = null): array
    {
        $raiz = $pastaId ?? self::pastaRaiz();

        if ($raiz === '') {
            throw new RuntimeException('Configure hc.historicos_drive.pasta_id (HC_DRIVE_HISTORICOS_FOLDER_ID).');
        }

        self::$fontesUsadas = [];
        $pdfs = [];
        self::coletar($raiz, null, $pdfs);

        return $pdfs;
    }

    /**
     * Como a última listagem leu o Drive: "api" (completa), "público" (página
     * compartilhada, pode faltar arquivo em pasta grande) ou "misto".
     */
    public static function fonteDaUltimaListagem(): string
    {
        $fontes = array_unique(self::$fontesUsadas);

        return match (true) {
            $fontes === [] => 'nenhuma',
            count($fontes) > 1 => 'misto',
            default => $fontes[0],
        };
    }

    /** @var list<string> */
    private static array $fontesUsadas = [];

    /**
     * Extrai empresa/busca/protocolo/atendente do nome do arquivo Hyperflow.
     *
     * @return array{atendente: ?string, automacao_empresa_id: ?int, busca: ?string, protocolo: ?string}|null
     */
    public static function interpretarNome(string $nome): ?array
    {
        if (! preg_match(
            '/^(?:(?P<atendente>.+?)__)?empresa_(?P<empresa>\d+)(?:__busca_(?P<busca>[^_]+))?(?:__protocolo_(?P<protocolo>.+))?\.pdf$/i',
            $nome,
            $m,
        )) {
            return null;
        }

        return [
            'atendente' => isset($m['atendente']) && $m['atendente'] !== '' ? $m['atendente'] : null,
            'automacao_empresa_id' => isset($m['empresa']) ? (int) $m['empresa'] : null,
            'busca' => $m['busca'] ?? null,
            'protocolo' => isset($m['protocolo']) ? rtrim($m['protocolo'], '.') : null,
        ];
    }

    public static function urlDoArquivo(string $fileId): string
    {
        return 'https://drive.google.com/file/d/'.$fileId.'/view';
    }

    /**
     * @param  list<ItemDrive&array{atendente: ?string}>  $pdfs
     */
    private static function coletar(string $pastaId, ?string $atendente, array &$pdfs): void
    {
        foreach (self::listarFilhos($pastaId) as $item) {
            if ($item['mime'] === self::PASTA_MIME) {
                self::coletar($item['id'], $item['nome'], $pdfs);

                continue;
            }

            if (! str_ends_with(strtolower($item['nome']), '.pdf')
                && $item['mime'] !== self::PDF_MIME) {
                continue;
            }

            $pdfs[] = [
                ...$item,
                'atendente' => $atendente,
            ];
        }
    }

    /**
     * @return list<ItemDrive>
     */
    private static function listarFilhos(string $pastaId): array
    {
        if (self::chaveApi() !== null) {
            try {
                $itens = self::listarViaApi($pastaId);
                self::$fontesUsadas[] = 'api';

                return $itens;
            } catch (Throwable $erro) {
                report($erro);
            }
        }

        self::$fontesUsadas[] = 'público';

        return self::listarViaPublico($pastaId);
    }

    /**
     * @return list<ItemDrive>
     */
    private static function listarViaApi(string $pastaId): array
    {
        $chave = self::chaveApi();
        $itens = [];
        $pageToken = null;

        do {
            $resposta = Http::connectTimeout(5)
                ->timeout(30)
                ->retry([200, 500, 1000], 0, function (Throwable $exception) {
                    return $exception instanceof ConnectionException
                        || ($exception instanceof RequestException
                            && ($exception->response->serverError() || $exception->response->status() === 429));
                })
                ->get(self::API, array_filter([
                    'q' => sprintf("'%s' in parents and trashed = false", $pastaId),
                    'fields' => 'nextPageToken,files(id,name,mimeType,webViewLink)',
                    'pageSize' => 1000,
                    'supportsAllDrives' => 'true',
                    'includeItemsFromAllDrives' => 'true',
                    'key' => $chave,
                    'pageToken' => $pageToken,
                ]))
                ->throw();

            foreach ($resposta->json('files', []) as $arquivo) {
                $id = (string) ($arquivo['id'] ?? '');
                $nome = (string) ($arquivo['name'] ?? '');

                if ($id === '' || $nome === '') {
                    continue;
                }

                $itens[] = [
                    'id' => $id,
                    'nome' => $nome,
                    'mime' => (string) ($arquivo['mimeType'] ?? ''),
                    'url' => (string) ($arquivo['webViewLink'] ?? self::urlDoArquivo($id)),
                ];
            }

            $pageToken = $resposta->json('nextPageToken');
        } while (filled($pageToken));

        return $itens;
    }

    /**
     * Pastas compartilhadas "qualquer pessoa com o link": folderview embutida
     * (PDFs) + metadados escapados da página (subpastas).
     *
     * @return list<ItemDrive>
     */
    private static function listarViaPublico(string $pastaId): array
    {
        $porId = [];

        // PDFs primeiro; subpastas sobrescrevem se o folderview listar a pasta
        // como "entry" sem extensão (acontece na raiz por atendente).
        foreach (self::pdfsNoEmbedded($pastaId) as $item) {
            if (! str_ends_with(strtolower($item['nome']), '.pdf')) {
                continue;
            }

            $porId[$item['id']] = $item;
        }

        foreach (self::pastasNoHtml($pastaId) as $item) {
            $porId[$item['id']] = $item;
        }

        return array_values($porId);
    }

    /**
     * @return list<ItemDrive>
     */
    private static function pastasNoHtml(string $pastaId): array
    {
        $html = self::baixar('https://drive.google.com/drive/folders/'.$pastaId);
        $itens = [];

        if (preg_match_all(
            '/\\\\x5b\\\\x22([0-9A-Za-z_-]+)\\\\x22,\\\\x5b\\\\x22'
            .preg_quote($pastaId, '/')
            .'\\\\x22\\\\x5d,\\\\x22([^\\\\]+)\\\\x22(?:,\\\\x22application\\\\\/vnd\.google-apps\.folder\\\\x22)?/',
            $html,
            $matches,
            PREG_SET_ORDER,
        )) {
            foreach ($matches as $m) {
                $nome = stripcslashes($m[2]);

                if (str_ends_with(strtolower($nome), '.pdf')) {
                    continue;
                }

                $itens[$m[1]] = [
                    'id' => $m[1],
                    'nome' => $nome,
                    'mime' => self::PASTA_MIME,
                    'url' => 'https://drive.google.com/drive/folders/'.$m[1],
                ];
            }
        }

        if ($itens === []) {
            foreach (self::pastasPorAria($html) as $item) {
                $itens[$item['id']] = $item;
            }
        }

        return array_values($itens);
    }

    /**
     * @return list<ItemDrive>
     */
    private static function pastasPorAria(string $html): array
    {
        $itens = [];

        if (! preg_match_all('/aria-label="([^"]+) Shared folder"/', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        foreach ($matches[1] as [$nome, $offset]) {
            $janela = substr($html, max(0, $offset - 500), 700);
            if (! preg_match('/data-id="([0-9A-Za-z_-]{20,})"/', $janela, $id)) {
                continue;
            }

            $itens[$id[1]] = [
                'id' => $id[1],
                'nome' => html_entity_decode($nome, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'mime' => self::PASTA_MIME,
                'url' => 'https://drive.google.com/drive/folders/'.$id[1],
            ];
        }

        return array_values($itens);
    }

    /**
     * @return list<ItemDrive>
     */
    private static function pdfsNoEmbedded(string $pastaId): array
    {
        $html = self::baixar('https://drive.google.com/embeddedfolderview?id='.$pastaId.'#list');
        $itens = [];

        if (preg_match_all(
            '/id="entry-([0-9A-Za-z_-]+)"[\s\S]*?flip-entry-title"[^>]*>([^<]+)/',
            $html,
            $matches,
            PREG_SET_ORDER,
        )) {
            foreach ($matches as $m) {
                $nome = html_entity_decode(trim($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $itens[$m[1]] = [
                    'id' => $m[1],
                    'nome' => $nome,
                    'mime' => str_ends_with(strtolower($nome), '.pdf') ? self::PDF_MIME : '',
                    'url' => self::urlDoArquivo($m[1]),
                ];
            }
        }

        return array_values($itens);
    }

    private static function baixar(string $url): string
    {
        return Http::connectTimeout(5)
            ->timeout(45)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; HC-Brain/1.0)',
                'Accept-Language' => 'pt-BR,pt;q=0.9,en;q=0.8',
            ])
            ->retry([200, 500, 1000], 0, function (Throwable $exception) {
                return $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && ($exception->response->serverError() || $exception->response->status() === 429));
            })
            ->get($url)
            ->throw()
            ->body();
    }
}
