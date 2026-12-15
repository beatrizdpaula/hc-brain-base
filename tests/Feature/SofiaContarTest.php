<?php

namespace Tests\Feature;

use App\Models\Reuniao;
use App\Models\User;
use App\Support\SofiaContexto;
use App\Support\SofiaTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Quantas reuniões estão agendadas?" não pode ser respondido com o total:
 * os totais da Sofia separam as reuniões por status.
 */
class SofiaContarTest extends TestCase
{
    use RefreshDatabase;

    public function test_totais_separam_reunioes_por_status(): void
    {
        $this->seed();
        SofiaContexto::definir(User::query()->where('perfil', User::DESENVOLVEDOR)->firstOrFail(), 'base');

        $corpo = json_decode(SofiaTools::executar('contar', []), true);

        $this->assertSame(Reuniao::count(), $corpo['reunioes']);
        $this->assertSame(
            Reuniao::query()->where('status', 'Agendada')->count(),
            $corpo['reunioes_por_status']['Agendada'],
        );
        $this->assertSame($corpo['reunioes'], array_sum($corpo['reunioes_por_status']));
    }
}
