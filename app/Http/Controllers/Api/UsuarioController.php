<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AtualizarUsuarioRequest;
use App\Http\Requests\CadastrarUsuarioRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class UsuarioController extends Controller
{
    private const SO_COLABORADORES_DO_SETOR = 'Como Administrador, você só altera Colaboradores do seu setor.';

    /** O Desenvolvedor vê a equipe inteira; o Administrador, só o próprio setor. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $quem = $request->user();

        return UsuarioResource::collection(
            User::query()
                ->when(! $quem->ehDesenvolvedor(), fn ($consulta) => $consulta->where('area', $quem->area))
                ->orderBy('id')
                ->get()
        );
    }

    /**
     * O cadastro feito na tela de Usuários entra no banco, então o contador do
     * menu lateral muda para todo mundo — não só para a aba que cadastrou.
     */
    public function store(CadastrarUsuarioRequest $request): JsonResponse
    {
        $dados = $request->validated();

        $this->recusarSeNaoPodeAtribuir($request->user(), $dados['perfil'], $dados['area']);

        $usuario = User::create([
            'name' => $dados['nome'],
            'email' => $dados['email'],
            'password' => $dados['senha'],
            'perfil' => $dados['perfil'],
            'area' => $dados['area'],
            'status' => $dados['status'],
        ]);

        return (new UsuarioResource($usuario))->response()->setStatusCode(201);
    }

    public function update(AtualizarUsuarioRequest $request, User $usuario): UsuarioResource
    {
        $dados = $request->validated();
        $quem = $request->user();

        abort_unless($quem->gerenciaUsuario($usuario), 403, self::SO_COLABORADORES_DO_SETOR);
        $this->recusarSeNaoPodeAtribuir($quem, $dados['perfil'], $dados['area']);

        $this->recusarSeUltimoDesenvolvedor(
            $usuario,
            $dados['perfil'] !== User::DESENVOLVEDOR || $dados['status'] !== 'Ativo',
            'Esta é a única pessoa com perfil de Desenvolvedor ativo: promova outra antes de mudar este acesso.'
        );

        // Senha em branco significa "não mexer", não "apagar a senha".
        $senha = $dados['senha'] ?? '';

        $usuario->update([
            'name' => $dados['nome'],
            'email' => $dados['email'],
            'perfil' => $dados['perfil'],
            'area' => $dados['area'],
            'status' => $dados['status'],
            ...($senha !== '' ? ['password' => $senha] : []),
        ]);

        return new UsuarioResource($usuario);
    }

    public function destroy(Request $request, User $usuario): Response
    {
        abort_if(
            $request->user()->is($usuario),
            422,
            'Você não pode excluir o seu próprio acesso.'
        );

        abort_unless($request->user()->gerenciaUsuario($usuario), 403, self::SO_COLABORADORES_DO_SETOR);

        $this->recusarSeUltimoDesenvolvedor(
            $usuario,
            true,
            'Esta é a única pessoa com perfil de Desenvolvedor ativo: o sistema ficaria sem quem administra.'
        );

        $usuario->delete();

        return response()->noContent();
    }

    private function recusarSeNaoPodeAtribuir(User $quem, string $perfil, string $area): void
    {
        abort_unless(
            $quem->podeAtribuirAcesso($perfil, $area),
            403,
            "Como Administrador, você só cadastra Colaboradores ou Administradores do seu setor ({$quem->area})."
        );
    }

    /**
     * Um HC Brain sem desenvolvedor ativo é um sistema que ninguém consegue
     * mais governar — e não há como desfazer isso pela interface.
     */
    private function recusarSeUltimoDesenvolvedor(User $usuario, bool $perderiaOPerfil, string $mensagem): void
    {
        if (! $perderiaOPerfil || $usuario->perfil !== User::DESENVOLVEDOR || $usuario->status !== 'Ativo') {
            return;
        }

        $outros = User::where('perfil', User::DESENVOLVEDOR)
            ->where('status', 'Ativo')
            ->whereKeyNot($usuario->getKey())
            ->exists();

        abort_if(! $outros, 422, $mensagem);
    }
}
