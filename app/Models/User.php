<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Notifications\RedefinirSenha;
use App\Support\Telas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * Equipe com acesso ao HC Brain. Os campos extras (perfil, área, status e
 * último acesso) são os mesmos exibidos na tela de Usuários.
 */
#[Fillable(['name', 'email', 'password', 'perfil', 'area', 'status', 'ultimo_acesso'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use Auditavel, Notifiable;

    public const DESENVOLVEDOR = 'Desenvolvedor';

    public const ADMINISTRADOR = 'Administrador';

    public const COLABORADOR = 'Colaborador';

    public const PERFIS = [self::DESENVOLVEDOR, self::ADMINISTRADOR, self::COLABORADOR];

    public const AREAS = ['Gestão', 'Comercial', 'Operações', 'Atendimento', 'Financeiro', 'Projetos'];

    public const STATUS = ['Ativo', 'Inativo'];

    /** Perfis que veem a Gestão estratégica e o Financeiro: receita e honorários são números da diretoria. */
    public const PERFIS_GESTAO = [self::DESENVOLVEDOR, self::ADMINISTRADOR];

    /**
     * Perfis que abrem a tela de Usuários (e as ferramentas de usuários da
     * Sofia). O Administrador só gerencia os Colaboradores do próprio setor.
     */
    public const PERFIS_ADMINISTRACAO = [self::DESENVOLVEDOR, self::ADMINISTRADOR];

    /** Perfis que enxergam as telas de todos os departamentos. */
    public const PERFIS_TODAS_AS_AREAS = [self::DESENVOLVEDOR];

    /** Área que enxerga as telas de todos os departamentos, como o Desenvolvedor. */
    public const AREA_GESTAO = 'Gestão';

    /** Departamentos da operação: Reuniões, Projetos, Processos e Relatórios. */
    public const AREAS_OPERACAO = ['Operações', 'Atendimento', 'Projetos'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'ultimo_acesso' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Quem governa o sistema inteiro: integrações, todos os setores e todos os acessos. */
    public function ehDesenvolvedor(): bool
    {
        return $this->perfil === self::DESENVOLVEDOR;
    }

    /** Administrador de um setor: a área dele é o setor que administra. */
    public function ehAdministrador(): bool
    {
        return $this->perfil === self::ADMINISTRADOR;
    }

    /**
     * Quem esta pessoa pode ver e alterar na tela de Usuários. O Desenvolvedor
     * vê todos; o Administrador só os Colaboradores do próprio setor — nunca
     * outro Administrador, um Desenvolvedor ou a si mesmo.
     */
    public function gerenciaUsuario(User $alvo): bool
    {
        if ($this->ehDesenvolvedor()) {
            return true;
        }

        return $this->ehAdministrador()
            && $alvo->perfil === self::COLABORADOR
            && $alvo->area === $this->area;
    }

    /**
     * Se esta pessoa pode deixar um acesso com este perfil e esta área. O
     * Administrador só cadastra Colaboradores do próprio setor: promover
     * alguém a Administrador ou Desenvolvedor é com o Desenvolvedor.
     */
    public function podeAtribuirAcesso(string $perfil, string $area): bool
    {
        if ($this->ehDesenvolvedor()) {
            return true;
        }

        return $this->ehAdministrador()
            && $perfil === self::COLABORADOR
            && $area === $this->area;
    }

    /**
     * Perfis que esta pessoa pode escolher ao cadastrar ou editar alguém.
     *
     * @return list<string>
     */
    public function perfisAtribuiveis(): array
    {
        return array_values(array_filter(
            self::PERFIS,
            fn (string $perfil) => $this->podeAtribuirAcesso($perfil, (string) $this->area),
        ));
    }

    /**
     * Quem organiza o acervo compartilhado: renomeia e exclui pastas, altera
     * qualquer documento e mantém os Treinamentos. Os demais só alteram os
     * documentos que eles mesmos enviaram.
     */
    public function cuidaDoAcervo(): bool
    {
        return in_array($this->perfil, self::PERFIS_ADMINISTRACAO, true);
    }

    /** Inativo não entra nem continua logado. */
    public function estaAtivo(): bool
    {
        return $this->status === 'Ativo';
    }

    /**
     * Senha de quem é semeado ou importado. Sem `HC_SENHA_SEMEADA` em
     * produção, é uma senha aleatória que ninguém conhece: a pessoa entra
     * pelo "Esqueci a senha" ou recebe uma senha pela tela de Usuários.
     */
    public static function senhaInicial(): string
    {
        return (string) config('hc.senha_semeada') ?: Str::password(32);
    }

    /** Se o perfil e a área abrem a tela, conforme os `perfis` e as `areas` do mapa em Telas. */
    public function acessaTela(string $id): bool
    {
        return Telas::acessa((string) $this->perfil, (string) $this->area, $id);
    }

    public function sofiaConversas(): HasMany
    {
        return $this->hasMany(SofiaConversa::class)->orderByDesc('updated_at');
    }

    /** O e-mail de recuperação sai em português e com a marca do HC Brain. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new RedefinirSenha($token));
    }

    /**
     * Iniciais do avatar. É derivação do nome, não informação própria, então
     * sai do nome toda vez em vez de virar uma coluna que pode desencontrar.
     */
    protected function iniciais(): Attribute
    {
        return Attribute::get(fn (): string => self::iniciaisDe($this->name));
    }

    /** Até duas letras do nome, em caixa alta. */
    public static function iniciaisDe(string $nome): string
    {
        $iniciais = collect(preg_split('/\s+/u', trim($nome), -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->take(2)
            ->map(fn (string $parte) => Str::upper(Str::substr($parte, 0, 1)))
            ->implode('');

        return $iniciais !== '' ? $iniciais : 'U';
    }
}
