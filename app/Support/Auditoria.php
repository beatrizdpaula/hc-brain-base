<?php

namespace App\Support;

use App\Models\ContaGoogle;
use App\Models\Distrato;
use App\Models\Documento;
use App\Models\Empresa;
use App\Models\MarketingIdeia;
use App\Models\OmieApp;
use App\Models\Pasta;
use App\Models\Processo;
use App\Models\Projeto;
use App\Models\RegistroAuditoria;
use App\Models\Reuniao;
use App\Models\SolicitacaoRelatorio;
use App\Models\Treinamento;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * TRILHA DE AUDITORIA
 * Quem criou, alterou, excluiu ou abriu o quê, quando e por onde. Os modelos
 * com a trait Auditavel chegam aqui sozinhos; entrada, saída e abertura de
 * documento são registradas por quem as executa.
 *
 * Só há registro quando existe alguém logado: as sincronizações agendadas e
 * os comandos de terminal não são ações de uma pessoa e encheriam a trilha.
 */
final class Auditoria
{
    /**
     * Nome de cada tipo de registro na trilha, com o artigo usado na frase
     * ("criou **o usuário** Joana").
     *
     * @var array<class-string<Model>, array{0: string, 1: string}>
     */
    public const ENTIDADES = [
        User::class => ['Usuário', 'o'],
        Empresa::class => ['Empresa', 'a'],
        Reuniao::class => ['Reunião', 'a'],
        Projeto::class => ['Projeto', 'o'],
        Processo::class => ['Processo', 'o'],
        Documento::class => ['Documento', 'o'],
        Pasta::class => ['Pasta', 'a'],
        Treinamento::class => ['Treinamento', 'o'],
        Distrato::class => ['Distrato', 'o'],
        SolicitacaoRelatorio::class => ['Solicitação de relatório', 'a'],
        MarketingIdeia::class => ['Ideia de marketing', 'a'],
        OmieApp::class => ['App Omie', 'o'],
        ContaGoogle::class => ['Conta Google', 'a'],
    ];

    /** Entrada e saída do sistema não têm um registro alterado: a entidade é o acesso. */
    public const ENTIDADE_ACESSO = 'Acesso';

    /** Colunas que mudam sozinhas e não dizem nada sobre o que a pessoa fez. */
    private const IGNORADAS = ['created_at', 'updated_at', 'ultimo_acesso', 'remember_token', 'email_verified_at', 'sincronizada_em'];

    private const LIMITE_VALOR = 300;

    private static string $origem = RegistroAuditoria::ORIGEM_TELA;

    private static bool $silenciada = false;

    /**
     * Executa o que a Sofia faz em nome de quem pergunta: tudo o que for
     * gravado aqui dentro sai na trilha com a origem "Sofia".
     *
     * @template T
     *
     * @param  callable(): T  $acao
     * @return T
     */
    public static function pelaSofia(callable $acao): mixed
    {
        $anterior = self::$origem;
        self::$origem = RegistroAuditoria::ORIGEM_SOFIA;

        try {
            return $acao();
        } finally {
            self::$origem = $anterior;
        }
    }

    /**
     * Sincronização disparada por um botão: quem clicou pediu para buscar os
     * dados de fora, não escreveu cada registro que veio junto.
     *
     * @template T
     *
     * @param  callable(): T  $acao
     * @return T
     */
    public static function semRegistro(callable $acao): mixed
    {
        $anterior = self::$silenciada;
        self::$silenciada = true;

        try {
            return $acao();
        } finally {
            self::$silenciada = $anterior;
        }
    }

    /** Chamado pela trait Auditavel nos eventos created, updated e deleted. */
    public static function registrarModelo(string $acao, Model $modelo): void
    {
        $alteracoes = self::alteracoes($acao, $modelo);

        // Só mudou o que a trilha ignora (o "último acesso", por exemplo).
        if ($acao === 'alterou' && $alteracoes === []) {
            return;
        }

        [$entidade] = self::ENTIDADES[$modelo::class] ?? [class_basename($modelo), 'o'];

        self::registrar($acao, $entidade, (string) $modelo->getKey(), self::rotulo($modelo), $alteracoes ?: null);
    }

    /** Entrada e saída do HC Brain: o próprio acesso de quem entrou ou saiu. */
    public static function registrarAcesso(string $acao, User $usuario): void
    {
        self::registrar($acao, self::ENTIDADE_ACESSO, (string) $usuario->id, $usuario->name, null, $usuario);
    }

    /** Documento aberto ou baixado: é aqui que a trilha registra quem viu o quê. */
    public static function registrarAbertura(Model $modelo): void
    {
        [$entidade] = self::ENTIDADES[$modelo::class] ?? [class_basename($modelo), 'o'];

        self::registrar('abriu', $entidade, (string) $modelo->getKey(), self::rotulo($modelo), null);
    }

    /**
     * Frase pronta para a tela e para a Sofia, como "Beatriz criou o usuário
     * Joana Mendes pela Sofia".
     */
    public static function frase(RegistroAuditoria $registro): string
    {
        $complemento = match ($registro->acao) {
            'entrou' => 'entrou no HC Brain',
            'saiu' => 'saiu do HC Brain',
            default => $registro->acao.' '.self::artigo($registro->entidade).' '.mb_strtolower($registro->entidade).' '.$registro->registro,
        };

        $origem = $registro->origem === RegistroAuditoria::ORIGEM_SOFIA ? ' pela Sofia' : '';

        return $registro->autor.' '.$complemento.$origem;
    }

    private static function artigo(string $entidade): string
    {
        foreach (self::ENTIDADES as [$nome, $artigo]) {
            if ($nome === $entidade) {
                return $artigo;
            }
        }

        return 'o';
    }

    /**
     * @param  list<array{campo: string, antes: mixed, depois: mixed}>|null  $alteracoes
     */
    private static function registrar(
        string $acao,
        string $entidade,
        ?string $registroId,
        string $rotulo,
        ?array $alteracoes,
        ?User $autor = null,
    ): void {
        $autor ??= Auth::user();

        if (self::$silenciada || ! $autor instanceof User) {
            return;
        }

        RegistroAuditoria::create([
            'user_id' => $autor->id,
            'autor' => $autor->name,
            'autor_area' => $autor->area,
            'origem' => self::$origem,
            'acao' => $acao,
            'entidade' => $entidade,
            'registro_id' => $registroId,
            'registro' => Str::limit($rotulo, 250),
            'alteracoes' => $alteracoes,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * Campo a campo, o antes e o depois. Senha, token e conteúdo de arquivo
     * (os atributos ocultos do modelo) entram só como "valor protegido".
     *
     * @return list<array{campo: string, antes: mixed, depois: mixed}>
     */
    private static function alteracoes(string $acao, Model $modelo): array
    {
        $campos = match ($acao) {
            'alterou' => array_keys($modelo->getChanges()),
            'excluiu' => array_keys($modelo->getOriginal()),
            default => array_keys($modelo->getAttributes()),
        };

        $ocultos = $modelo->getHidden();
        $lista = [];

        foreach ($campos as $campo) {
            if (in_array($campo, self::IGNORADAS, true) || $campo === $modelo->getKeyName()) {
                continue;
            }

            $protegido = in_array($campo, $ocultos, true);
            $antes = $acao === 'criou' ? null : $modelo->getOriginal($campo);
            $depois = $acao === 'excluiu' ? null : $modelo->getAttribute($campo);

            // Na criação e na exclusão, campo vazio não diz nada.
            if ($acao !== 'alterou' && ($antes ?? $depois) === null) {
                continue;
            }

            $lista[] = [
                'campo' => $campo,
                'antes' => $protegido ? ($antes === null ? null : 'valor protegido') : self::valor($antes),
                'depois' => $protegido ? ($depois === null ? null : 'valor protegido') : self::valor($depois),
            ];
        }

        return $lista;
    }

    private static function valor(mixed $valor): mixed
    {
        if ($valor instanceof DateTimeInterface) {
            return $valor->format('Y-m-d H:i');
        }

        if ($valor instanceof BackedEnum) {
            $valor = $valor->value;
        }

        if (is_array($valor) || is_object($valor)) {
            $valor = json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }

        return is_string($valor) ? Str::limit($valor, self::LIMITE_VALOR) : $valor;
    }

    /** O nome pelo qual a equipe reconhece o registro. */
    private static function rotulo(Model $modelo): string
    {
        if ($modelo instanceof Distrato) {
            return (string) ($modelo->empresa?->nome ?? $modelo->empresa_id);
        }

        foreach (['titulo', 'nome', 'name', 'tipo', 'email'] as $atributo) {
            $valor = $modelo->getAttribute($atributo);
            if (is_string($valor) && trim($valor) !== '') {
                return $valor;
            }
        }

        return (string) $modelo->getKey();
    }
}
