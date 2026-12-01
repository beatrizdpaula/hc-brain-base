<?php

namespace Database\Factories;

use App\Models\SolicitacaoRelatorio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SolicitacaoRelatorio>
 */
class SolicitacaoRelatorioFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'titulo' => fake()->sentence(4),
            'descricao' => fake()->paragraph(),
            'solicitante' => fake()->name(),
            'area' => fake()->randomElement(['Financeiro', 'Comercial', 'Diretoria', 'Contábil']),
            'responsavel' => fake()->name(),
            'empresa_id' => null,
            'status' => 'Pendente',
            'prioridade' => 'Média',
            'prazo' => today()->addDays(7),
            'entregue_em' => null,
            'link_entrega' => null,
        ];
    }

    public function atrasada(): static
    {
        return $this->state(fn () => ['prazo' => today()->subDays(3)]);
    }

    public function entregue(): static
    {
        return $this->state(fn () => [
            'status' => 'Entregue',
            'entregue_em' => today(),
            'link_entrega' => 'https://drive.google.com/relatorio',
        ]);
    }
}
