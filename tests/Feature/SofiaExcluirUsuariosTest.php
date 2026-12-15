<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SofiaContexto;
use App\Support\SofiaTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A Sofia só exclui usuários depois que o Desenvolvedor ou Administrador responde "confirmo"
 * numa mensagem seguinte à que preparou a exclusão.
 */
class SofiaExcluirUsuariosTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $perfil = 'Colaborador', string $status = 'Ativo', string $area = 'Gestão'): User
    {
        return User::create([
            'name' => fake()->unique()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'senha-forte-123',
            'perfil' => $perfil,
            'area' => $area,
            'status' => $status,
        ]);
    }

    /**
     * @param  array<string, mixed>  $argumentos
     * @return array<string, mixed>
     */
    private function mensagem(User $quem, string $texto, array $argumentos): array
    {
        SofiaContexto::definir($quem, 'search');
        SofiaContexto::registrarPergunta($texto);

        return json_decode(SofiaTools::executar('excluir_usuarios', $argumentos), true);
    }

    public function test_prepara_sem_excluir_e_exclui_quando_a_proxima_mensagem_confirma(): void
    {
        $administrador = $this->usuario('Desenvolvedor');
        $fica = $this->usuario();
        $sai = $this->usuario();
        $tambemSai = $this->usuario('Administrador');

        $preparo = $this->mensagem($administrador, 'exclua todos menos eu e o fica', [
            'ids' => [$sai->id, $tambemSai->id, $administrador->id],
        ]);

        $this->assertFalse($preparo['excluido']);
        $this->assertEqualsCanonicalizing([$sai->id, $tambemSai->id], array_column($preparo['vao_ser_excluidos'], 'id'));
        $this->assertSame($administrador->email, $preparo['mantidos'][0]['email']);
        $this->assertDatabaseHas('users', ['id' => $sai->id]);

        $resultado = $this->mensagem($administrador, 'Confirmo', ['confirmar' => true]);

        $this->assertSame(2, $resultado['total_excluidos']);
        $this->assertDatabaseMissing('users', ['id' => $sai->id]);
        $this->assertDatabaseMissing('users', ['id' => $tambemSai->id]);
        $this->assertDatabaseHas('users', ['id' => $fica->id]);
        $this->assertDatabaseHas('users', ['id' => $administrador->id]);

        $repetida = $this->mensagem($administrador, 'confirmo', ['confirmar' => true]);
        $this->assertStringStartsWith('Não há exclusão preparada', $repetida['erro']);
    }

    public function test_nao_exclui_na_mesma_mensagem_que_preparou(): void
    {
        $administrador = $this->usuario('Desenvolvedor');
        $sai = $this->usuario();

        SofiaContexto::definir($administrador, 'search');
        SofiaContexto::registrarPergunta('confirmo, exclua o usuário');
        SofiaTools::executar('excluir_usuarios', ['ids' => [$sai->id]]);
        $resultado = json_decode(SofiaTools::executar('excluir_usuarios', ['confirmar' => true]), true);

        $this->assertStringStartsWith('Nada foi excluído', $resultado['erro']);
        $this->assertDatabaseHas('users', ['id' => $sai->id]);
    }

    public function test_nao_exclui_se_a_proxima_mensagem_nao_confirma(): void
    {
        $administrador = $this->usuario('Desenvolvedor');
        $sai = $this->usuario();

        $this->mensagem($administrador, 'exclua esse usuário', ['ids' => [$sai->id]]);
        $resultado = $this->mensagem($administrador, 'espera, deixa eu ver antes', ['confirmar' => true]);

        $this->assertStringStartsWith('Nada foi excluído', $resultado['erro']);
        $this->assertDatabaseHas('users', ['id' => $sai->id]);
    }

    public function test_nao_confirma_exclusao_preparada_por_outra_pessoa(): void
    {
        $administrador = $this->usuario('Desenvolvedor');
        $outroAdministrador = $this->usuario('Desenvolvedor');
        $sai = $this->usuario();

        $this->mensagem($outroAdministrador, 'exclua esse usuário', ['ids' => [$sai->id]]);
        $resultado = $this->mensagem($administrador, 'confirmo', ['confirmar' => true]);

        $this->assertStringStartsWith('Não há exclusão preparada', $resultado['erro']);
        $this->assertDatabaseHas('users', ['id' => $sai->id]);
    }

    public function test_mantem_o_ultimo_desenvolvedor_ativo(): void
    {
        $administradorInativo = $this->usuario('Desenvolvedor', 'Inativo');
        $unicoAtivo = $this->usuario('Desenvolvedor');
        $sai = $this->usuario();

        $preparo = $this->mensagem($administradorInativo, 'exclua os dois', ['ids' => [$unicoAtivo->id, $sai->id]]);

        $this->assertSame([$sai->id], array_column($preparo['vao_ser_excluidos'], 'id'));
        $this->assertSame('O sistema ficaria sem desenvolvedor ativo.', $preparo['mantidos'][0]['motivo']);
    }

    public function test_administrador_so_exclui_colaboradores_do_proprio_setor(): void
    {
        $administrador = $this->usuario('Administrador', area: 'Comercial');
        $colaboradorDoSetor = $this->usuario(area: 'Comercial');
        $outroAdministrador = $this->usuario('Administrador', area: 'Comercial');
        $colaboradorDeOutroSetor = $this->usuario(area: 'Financeiro');

        $preparo = $this->mensagem($administrador, 'exclua esses três', [
            'ids' => [$colaboradorDoSetor->id, $outroAdministrador->id, $colaboradorDeOutroSetor->id],
        ]);

        $this->assertSame([$colaboradorDoSetor->id], array_column($preparo['vao_ser_excluidos'], 'id'));
        $this->assertEqualsCanonicalizing(
            [$outroAdministrador->email, $colaboradorDeOutroSetor->email],
            array_column($preparo['mantidos'], 'email'),
        );

        $this->mensagem($administrador, 'confirmo', ['confirmar' => true]);

        $this->assertDatabaseMissing('users', ['id' => $colaboradorDoSetor->id]);
        $this->assertDatabaseHas('users', ['id' => $outroAdministrador->id]);
        $this->assertDatabaseHas('users', ['id' => $colaboradorDeOutroSetor->id]);
    }
}
