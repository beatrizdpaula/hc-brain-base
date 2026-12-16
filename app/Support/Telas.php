<?php

namespace App\Support;

use App\Models\User;

/**
 * MAPA DAS TELAS
 * Fonte única para as rotas, o menu lateral, os atalhos do Início e
 * qualquer link entre páginas. O id de cada tela é o nome dos seus
 * arquivos: a tela "reunioes" vive em resources/views/telas/reunioes.blade.php,
 * resources/css/reunioes.css e resources/js/paginas/reunioes.ts.
 *
 * O mapa é serializado para o navegador pelo layout, então o TypeScript monta
 * a barra lateral a partir daqui em vez de manter uma segunda lista.
 */
final class Telas
{
    /** Telas com entrada no menu lateral, na ordem em que aparecem. */
    public const MENU = [
        ['id' => 'inicio', 'titulo' => 'Início', 'icone' => 'home', 'grupo' => 'Geral', 'rota' => '/'],
        ['id' => 'pesquisa', 'titulo' => 'Pesquisa', 'icone' => 'search', 'grupo' => 'Geral', 'rota' => '/pesquisa'],
        ['id' => 'sofia-ia', 'titulo' => 'Sofia IA', 'icone' => 'sparkles', 'grupo' => 'Geral', 'rota' => '/sofia-ia'],
        ['id' => 'gestao', 'titulo' => 'Gestão estratégica', 'icone' => 'trending-up', 'grupo' => 'Gestão', 'rota' => '/gestao', 'perfis' => User::PERFIS_GESTAO],
        ['id' => 'financeiro', 'titulo' => 'Financeiro geral', 'icone' => 'circle-dollar-sign', 'grupo' => 'Gestão', 'rota' => '/financeiro', 'perfis' => User::PERFIS_GESTAO, 'areas' => ['Financeiro']],
        ['id' => 'comercial', 'titulo' => 'Comercial', 'icone' => 'layout-grid', 'grupo' => 'Gestão', 'rota' => '/comercial', 'areas' => ['Comercial']],
        ['id' => 'marketing', 'titulo' => 'Marketing', 'icone' => 'megaphone', 'grupo' => 'Gestão', 'rota' => '/marketing', 'areas' => ['Comercial']],
        ['id' => 'clientes', 'titulo' => 'Empresas & clientes', 'icone' => 'building-2', 'grupo' => 'Clientes e operação', 'rota' => '/clientes'],
        ['id' => 'movimentacao', 'titulo' => 'Novos clientes & distratos', 'icone' => 'user-plus', 'grupo' => 'Clientes e operação', 'rota' => '/movimentacao', 'areas' => ['Comercial']],
        ['id' => 'reunioes', 'titulo' => 'Reuniões', 'icone' => 'calendar', 'grupo' => 'Clientes e operação', 'rota' => '/reunioes', 'contador' => 'reunioes', 'areas' => User::AREAS_OPERACAO],
        ['id' => 'projetos', 'titulo' => 'Projetos', 'icone' => 'rocket', 'grupo' => 'Clientes e operação', 'rota' => '/projetos', 'areas' => User::AREAS_OPERACAO],
        ['id' => 'processos', 'titulo' => 'Processos', 'icone' => 'settings', 'grupo' => 'Clientes e operação', 'rota' => '/processos', 'areas' => User::AREAS_OPERACAO],
        ['id' => 'relatorios', 'titulo' => 'Solicitações de relatórios', 'icone' => 'clipboard-list', 'grupo' => 'Clientes e operação', 'rota' => '/relatorios', 'areas' => User::AREAS_OPERACAO],
        ['id' => 'documentos', 'titulo' => 'Documentos', 'icone' => 'folder', 'grupo' => 'Conhecimento', 'rota' => '/documentos'],
        ['id' => 'treinamentos', 'titulo' => 'Treinamentos', 'icone' => 'graduation-cap', 'grupo' => 'Conhecimento', 'rota' => '/treinamentos'],
        ['id' => 'usuarios', 'titulo' => 'Usuários', 'icone' => 'users', 'grupo' => 'Administração', 'rota' => '/usuarios', 'perfis' => User::PERFIS_ADMINISTRACAO],
        // Quem fez o quê: o Administrador lê só o que o próprio setor fez (RegistroAuditoria::visivelPara).
        ['id' => 'auditoria', 'titulo' => 'Auditoria', 'icone' => 'shield-check', 'grupo' => 'Administração', 'rota' => '/auditoria', 'perfis' => User::PERFIS_ADMINISTRACAO],
    ];

    /** Telas que existem sem entrada no menu. */
    public const AUXILIARES = [
        ['id' => 'login', 'titulo' => 'Entrar', 'rota' => '/login'],
        // As duas telas de senha compartilham esta folha e este script; a de
        // nova senha só é alcançada pelo link do e-mail, com o token na URL.
        ['id' => 'senha', 'titulo' => 'Recuperar acesso', 'rota' => '/esqueci-a-senha'],
        // O detalhe de um cliente mantém "Empresas & clientes" ativo no menu.
        ['id' => 'cliente', 'titulo' => 'Detalhe do cliente', 'rota' => '/clientes/{id}', 'menu' => 'clientes'],
        // O perfil é de quem está logado, não um lugar para onde se navega:
        // ele é alcançado pelo bloco do usuário no rodapé da barra lateral.
        ['id' => 'perfil', 'titulo' => 'Meu perfil', 'rota' => '/perfil'],
    ];

    /** Folhas compartilhadas por toda tela que tem o shell (menu, topo e modais). */
    public const CSS_COMUM = ['base', 'layout', 'sidebar', 'componentes', 'modal', 'sofia-agente'];

    /**
     * Folhas e script que o Vite precisa entregar para uma tela, na ordem em
     * que o navegador deve recebê-los: primeiro o comum, depois o da tela.
     *
     * @param  array<int, string>  $comuns
     * @return array<int, string>
     */
    public static function assets(string $id, array $comuns = self::CSS_COMUM): array
    {
        return [
            ...array_map(fn (string $nome) => "resources/css/comum/{$nome}.css", $comuns),
            "resources/css/{$id}.css",
            "resources/js/paginas/{$id}.ts",
        ];
    }

    /**
     * Menu de quem está logado. Uma tela com `perfis` ou `areas` só aparece
     * para quem passa nas duas listas; a rota e a API dela passam pelo
     * middleware `tela`, que checa o mesmo mapa.
     *
     * @return list<array<string, mixed>>
     */
    public static function menuPara(User $usuario): array
    {
        return array_values(array_filter(
            self::MENU,
            fn (array $tela) => $usuario->acessaTela($tela['id']),
        ));
    }

    /**
     * Tela sem `perfis` vale para qualquer perfil, e sem `areas` para qualquer
     * departamento. O Desenvolvedor e a área Gestão passam por cima das `areas`,
     * mas não dos `perfis`.
     */
    public static function acessa(string $perfil, string $area, string $id): bool
    {
        $tela = self::porId($id);

        $perfis = $tela['perfis'] ?? null;
        if ($perfis !== null && ! in_array($perfil, $perfis, true)) {
            return false;
        }

        $areas = $tela['areas'] ?? null;

        return $areas === null
            || in_array($perfil, User::PERFIS_TODAS_AS_AREAS, true)
            || $area === User::AREA_GESTAO
            || in_array($area, $areas, true);
    }

    /** @return array<string, mixed>|null */
    public static function porId(string $id): ?array
    {
        foreach ([...self::MENU, ...self::AUXILIARES] as $tela) {
            if ($tela['id'] === $id) {
                return $tela;
            }
        }

        return null;
    }

    /** Caminho navegável de uma tela, com os parâmetros já aplicados. */
    public static function caminho(string $id, array $parametros = []): string
    {
        $tela = self::porId($id);
        if ($tela === null) {
            return '/';
        }

        $caminho = $tela['rota'];
        foreach ($parametros as $chave => $valor) {
            $caminho = str_replace('{'.$chave.'}', rawurlencode((string) $valor), $caminho);
        }

        return $caminho;
    }
}
