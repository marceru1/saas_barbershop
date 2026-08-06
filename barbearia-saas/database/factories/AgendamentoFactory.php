<?php

namespace Database\Factories;

use App\Enums\AgendamentoOrigem;
use App\Enums\AgendamentoStatus;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\Cliente;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Agendamento>
 */
class AgendamentoFactory extends Factory
{
    protected $model = Agendamento::class;

    public function definition(): array
    {
        return [
            'barbearia_id' => Barbearia::factory(),
            'cliente_id' => function (array $attributes) {
                return Cliente::factory()->create([
                    'barbearia_id' => $attributes['barbearia_id'],
                ])->id;
            },
            'barbeiro_id' => function (array $attributes) {
                return Barbeiro::factory()->create([
                    'barbearia_id' => $attributes['barbearia_id'],
                ])->id;
            },
            'data' => function () {
                return fake()->dateTimeBetween('now', '+14 days')->format('Y-m-d');
            },
            'horario_inicio'     => '10:00',
            'horario_fim'        => '11:00',
            'status'             => AgendamentoStatus::Pendente,
            'origem'             => AgendamentoOrigem::Whatsapp,
            'observacoes'        => fake()->optional()->sentence(),
            'cancelamento_motivo' => null,
        ];
    }
}
