<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Quem está perguntando, em qual modo e em qual tela do HC Brain.
 * Vive no Context do request para o prompt e as ferramentas lerem
 * sem receber o usuário de mão em mão.
 */
final class SofiaContexto
{
    public const MODOS = ['search', 'base'];

    public static function definir(User $usuario, string $modo, ?string $tela = null): void
    {
        Context::add('sofia.usuario_id', $usuario->id);
        Context::add('sofia.pedido', (string) Str::uuid());
        Context::add('sofia.pergunta', '');
        Context::add('sofia.nome', $usuario->name);
        Context::add('sofia.perfil', (string) $usuario->perfil);
        Context::add('sofia.area', (string) $usuario->area);
        Context::add('sofia.modo', in_array($modo, self::MODOS, true) ? $modo : 'search');
        Context::add('sofia.tela', self::telaValida($tela) ?? '');
    }

    public static function registrarPergunta(string $pergunta): void
    {
        Context::add('sofia.pergunta', $pergunta);
    }

    /** O que a pessoa escreveu (ou falou) nesta mensagem — o modelo não consegue forjar. */
    public static function pergunta(): string
    {
        return (string) Context::get('sofia.pergunta', '');
    }

    /** Muda a cada mensagem enviada à Sofia. */
    public static function pedido(): string
    {
        return (string) Context::get('sofia.pedido', '');
    }

    public static function usuarioId(): ?int
    {
        $id = Context::get('sofia.usuario_id');

        return is_int($id) ? $id : null;
    }

    public static function nome(): string
    {
        return (string) Context::get('sofia.nome', '');
    }

    public static function perfil(): string
    {
        return (string) Context::get('sofia.perfil', '');
    }

    /** A Sofia só mostra e faz o que o perfil e a área de quem pergunta abririam na tela. */
    public static function acessaTela(string $id): bool
    {
        return Telas::acessa(self::perfil(), self::area(), $id);
    }

    public static function area(): string
    {
        return (string) Context::get('sofia.area', '');
    }

    public static function modo(): string
    {
        $modo = (string) Context::get('sofia.modo', 'search');

        return in_array($modo, self::MODOS, true) ? $modo : 'search';
    }

    public static function ehPesquisa(): bool
    {
        return self::modo() === 'search';
    }

    /** Id da tela atual (ex.: reunioes), ou vazio se veio da Sofia IA. */
    public static function tela(): string
    {
        return (string) Context::get('sofia.tela', '');
    }

    public static function telaValida(?string $tela): ?string
    {
        if ($tela === null || $tela === '') {
            return null;
        }

        return Telas::porId($tela) !== null ? $tela : null;
    }

    public static function tituloDaTela(): ?string
    {
        $id = self::tela();
        if ($id === '') {
            return null;
        }

        $tela = Telas::porId($id);

        return is_array($tela) ? (string) ($tela['titulo'] ?? $id) : null;
    }
}
