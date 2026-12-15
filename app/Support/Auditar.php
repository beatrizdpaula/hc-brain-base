<?php

namespace App\Support;

use App\Models\Auditoria;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Grava a trilha de auditoria. Só registra o que alguém logado fez pelo
 * navegador ou pela Sofia: as sincronizações rodam sem usuário e regravariam
 * milhares de linhas por hora sem dizer nada sobre quem mexeu no quê.
 */
final class Auditar
{
    /** Campos que mudam sozinhos e não contam como alteração de alguém. */
    private const SEMPRE_IGNORADOS = ['created_at', 'updated_at', 'ordem', 'remember_token', 'ultimo_acesso'];

    /** Texto longo cabe na tela de auditoria só até aqui. */
    private const LIMITE_DO_VALOR = 300;

    /** @var array<string, string> classe do modelo => nome na tela */
    public const ROTULOS = [
        'Empresa' => 'Empresa',
        'Socio' => 'Sócio',
        'Fonte' => 'Fonte',
        'Reuniao' => 'Reunião',
        'Projeto' => 'Projeto',
        'Processo' => 'Processo',
        'Treinamento' => 'Treinamento',
        'Documento' => 'Documento',
        'Pasta' => 'Pasta',
        'SolicitacaoRelatorio' => 'Solicitação de relatório',
        'Distrato' => 'Distrato',
        'OmieApp' => 'App do Omie',
        'MarketingIdeia' => 'Ideia de marketing',
        'User' => 'Usuário',
        'ContaGoogle' => 'Conta Google',
        'ContaYoutubeAnalytics' => 'Conta do YouTube',
    ];

    private static bool $pausada = false;

    /**
     * Roda sem registrar nada: para sincronizações disparadas por um botão,
     * em que quem clicou não editou cada registro que a sincronização regrava.
     *
     * @template T
     *
     * @param  callable(): T  $tarefa
     * @return T
     */
    public static function semRegistrar(callable $tarefa): mixed
    {
        $antes = self::$pausada;
        self::$pausada = true;

        try {
            return $tarefa();
        } finally {
            self::$pausada = $antes;
        }
    }

    /** @param  array<string, array{de: ?string, para: ?string}>|null  $alteracoes */
    public static function registrar(
        string $acao,
        string $entidade,
        ?string $entidadeId,
        string $titulo,
        ?array $alteracoes = null,
        ?User $usuario = null,
        ?string $nomeDoUsuario = null,
    ): void {
        $usuario ??= Auth::user();

        if (self::$pausada || ($usuario === null && $nomeDoUsuario === null)) {
            return;
        }

        Auditoria::query()->create([
            'user_id' => $usuario?->id,
            'usuario' => $usuario->name ?? $nomeDoUsuario,
            'acao' => $acao,
            'entidade' => $entidade,
            'entidade_id' => $entidadeId,
            'titulo' => Str::limit($titulo, 250),
            'alteracoes' => $alteracoes ?: null,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }

    public static function modelo(Model $modelo, string $acao): void
    {
        $alteracoes = $acao === 'Alterou' ? self::alteracoes($modelo) : null;

        if ($acao === 'Alterou' && $alteracoes === []) {
            return;
        }

        self::registrar(
            $acao,
            self::rotulo($modelo),
            (string) $modelo->getKey(),
            self::titulo($modelo),
            $alteracoes,
        );
    }

    /** Nome do tipo de registro como aparece na tela ("Empresa", "Reunião"). */
    public static function rotulo(Model $modelo): string
    {
        return self::ROTULOS[class_basename($modelo)] ?? Str::headline(class_basename($modelo));
    }

    private static function titulo(Model $modelo): string
    {
        foreach (['nome', 'titulo', 'name', 'assunto', 'email'] as $campo) {
            $valor = $modelo->getAttribute($campo);

            if (is_string($valor) && trim($valor) !== '') {
                return $valor;
            }
        }

        if (method_exists($modelo, 'empresa') && $modelo->getAttribute('empresa_id') !== null) {
            return (string) ($modelo->empresa?->nome ?? $modelo->getAttribute('empresa_id'));
        }

        return '#'.$modelo->getKey();
    }

    /**
     * O antes e o depois de cada campo alterado. Campo escondido (senha,
     * segredo, token) aparece só como "alterado", sem o valor.
     *
     * @return array<string, array{de: ?string, para: ?string}>
     */
    private static function alteracoes(Model $modelo): array
    {
        $escondidos = $modelo->getHidden();
        $resultado = [];

        foreach (array_keys($modelo->getChanges()) as $campo) {
            if (in_array($campo, self::SEMPRE_IGNORADOS, true)) {
                continue;
            }

            if (in_array($campo, $escondidos, true)) {
                $resultado[$campo] = ['de' => null, 'para' => '(alterado)'];

                continue;
            }

            $de = self::texto($modelo->getOriginal($campo));
            $para = self::texto($modelo->getAttribute($campo));

            if ($de !== $para) {
                $resultado[$campo] = ['de' => $de, 'para' => $para];
            }
        }

        return $resultado;
    }

    private static function texto(mixed $valor): ?string
    {
        $texto = match (true) {
            $valor === null => null,
            $valor instanceof DateTimeInterface => $valor->format('Y-m-d H:i'),
            $valor instanceof BackedEnum => (string) $valor->value,
            is_bool($valor) => $valor ? 'sim' : 'não',
            is_array($valor) || is_object($valor) => json_encode($valor, JSON_UNESCAPED_UNICODE),
            default => (string) $valor,
        };

        return $texto === null ? null : Str::limit($texto, self::LIMITE_DO_VALOR);
    }
}
