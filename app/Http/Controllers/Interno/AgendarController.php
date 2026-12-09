<?php

namespace App\Http\Controllers\Interno;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Acorda o Web free do Render e dispara o schedule (ou uma sync sob demanda).
 * Protegido por HC_SCHEDULE_TOKEN — sem o token certo responde 404.
 *
 * No Render free não há worker de fila: tarefas leves rodam na própria
 * requisição e devolvem a saída. Tarefas pesadas também rodam na requisição
 * (com limite alto) — "depois da resposta" / terminating não executa no
 * Apache/PHP-FPM do Render e a sync ficava em "iniciando" para sempre.
 *
 * ?tarefa=schedule        → php artisan schedule:run (padrão, para o cron-job.org)
 * ?tarefa=empresas        → hc:sincronizar-empresas
 * ?tarefa=unir-empresas   → hc:unir-empresas-duplicadas
 * ?tarefa=vinculos        → hc:sincronizar-omie-vinculos
 * ?tarefa=honorarios      → hc:sincronizar-honorarios
 * ?tarefa=comercial       → hc:sincronizar-comercial
 * ?tarefa=marketing       → hc:sincronizar-marketing (stub YT/IG)
 * ?tarefa=historicos      → hc:sincronizar-historicos-drive
 * ?tarefa=omie            → hc:sincronizar-omie
 * ?tarefa=tudo            → empresas + vínculos + honorários + comercial
 * ?tarefa=status          → resultado da última sync
 * ?tarefa=liberar         → solta trava presa em "iniciando"
 * ?tarefa=ip              → IP de saída do Render (Trusted Sources no DigitalOcean)
 */
class AgendarController extends Controller
{
    private const STATUS_KEY = 'hc.interno.sync_status';

    private const RUNNING_KEY = 'hc.interno.sync_running';

    /** @var array<string, list<string>> */
    private const TAREFAS = [
        'schedule' => ['schedule:run'],
        'empresas' => ['hc:sincronizar-empresas'],
        'unir-empresas' => ['hc:unir-empresas-duplicadas'],
        'vinculos' => ['hc:sincronizar-omie-vinculos'],
        'honorarios' => ['hc:sincronizar-honorarios'],
        'comercial' => ['hc:sincronizar-comercial'],
        'marketing' => ['hc:sincronizar-marketing'],
        'historicos' => ['hc:sincronizar-historicos-drive'],
        'omie' => ['hc:sincronizar-omie'],
        'tudo' => [
            'hc:sincronizar-empresas',
            'hc:sincronizar-omie-vinculos',
            'hc:sincronizar-honorarios',
            'hc:sincronizar-comercial',
        ],
    ];

    public function __invoke(Request $request, string $token): Response
    {
        $esperado = (string) config('hc.schedule_token');

        if ($esperado === '' || ! hash_equals($esperado, $token)) {
            throw new NotFoundHttpException;
        }

        $tarefa = (string) $request->query('tarefa', 'schedule');

        if ($tarefa === 'ip') {
            return $this->ipDeSaida();
        }

        if ($tarefa === 'status') {
            return $this->texto(Cache::get(self::STATUS_KEY, "nenhuma sync registrada ainda\n"));
        }

        if ($tarefa === 'liberar') {
            Cache::forget(self::RUNNING_KEY);
            $anterior = Cache::get(self::STATUS_KEY, '(vazio)');
            Cache::put(
                self::STATUS_KEY,
                "status=liberada\nanterior:\n{$anterior}\n",
                now()->addHours(6)
            );

            return $this->texto("trava liberada\nrode de novo ?tarefa=unir-empresas ou ?tarefa=empresas\n");
        }

        $comandos = self::TAREFAS[$tarefa] ?? null;

        if ($comandos === null) {
            throw new NotFoundHttpException;
        }

        if (Cache::get(self::RUNNING_KEY)) {
            return $this->texto(
                "já existe uma sync em andamento\n".
                "abra ?tarefa=status para acompanhar\n".
                "se estiver presa em iniciando, abra ?tarefa=liberar\n"
            );
        }

        ignore_user_abort(true);
        set_time_limit(300);

        Cache::put(self::RUNNING_KEY, true, now()->addMinutes(30));
        Cache::put(
            self::STATUS_KEY,
            "tarefa={$tarefa}\nstatus=rodando\ninicio=".now()->toIso8601String()."\ncomandos: ".implode(', ', $comandos)."\n",
            now()->addHours(6)
        );

        $linhas = [
            "tarefa={$tarefa}",
            'status=rodando',
            'inicio='.now()->toIso8601String(),
            'comandos: '.implode(', ', $comandos),
        ];

        try {
            foreach ($comandos as $comando) {
                $codigo = Artisan::call($comando);
                $saida = trim(Artisan::output());
                $linhas[] = "=== {$comando} (exit {$codigo}) ===";
                $linhas[] = $saida !== '' ? $saida : '(sem saída)';
                Cache::put(self::STATUS_KEY, implode("\n", $linhas)."\n", now()->addHours(6));
            }

            $linhas[] = 'status=ok';
            $linhas[] = 'fim='.now()->toIso8601String();
        } catch (Throwable $erro) {
            $linhas[] = 'status=erro';
            $linhas[] = 'ERRO: '.$erro->getMessage();
        } finally {
            Cache::put(self::STATUS_KEY, implode("\n", $linhas)."\n", now()->addHours(6));
            Cache::forget(self::RUNNING_KEY);
        }

        return $this->texto(implode("\n", $linhas)."\n");
    }

    private function ipDeSaida(): Response
    {
        try {
            $ip = trim((string) Http::connectTimeout(5)->timeout(10)->get('https://api.ipify.org')->body());
        } catch (Throwable $erro) {
            return $this->texto("ERRO ao descobrir IP: {$erro->getMessage()}", 500);
        }

        return $this->texto(
            "ip_saida={$ip}\n".
            "Adicione este IP (ou {$ip}/32) em Trusted Sources do banco Postgres no DigitalOcean.\n".
            "No plano free do Render o IP pode mudar; se voltar timeout, rode ?tarefa=ip de novo.\n"
        );
    }

    private function texto(string $corpo, int $status = 200): Response
    {
        return response(rtrim($corpo)."\n", $status)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
