<?php

namespace Database\Seeders;

use App\Enums\AgendamentoStatus;
use App\Models\Agendamento;
use App\Models\Barbeiro;
use App\Models\Cliente;
use Illuminate\Database\Seeder;

class AgendamentoSeeder extends Seeder
{
    /**
     * Agendamentos passados (histórico), de hoje e futuros.
     */
    public function run(): void
    {
        $clientes  = Cliente::where('barbearia_id', 1)->get();
        $barbeiros = Barbeiro::where('barbearia_id', 1)->get();

        if ($clientes->isEmpty() || $barbeiros->isEmpty()) {
            return;
        }

        // Histórico — status variados
        Agendamento::factory()->count(30)->create([
            'barbearia_id' => 1,
            'cliente_id'   => fn () => $clientes->random()->id,
            'barbeiro_id'  => fn () => $barbeiros->random()->id,
            'data'         => fn () => fake()->dateTimeBetween('-30 days', '-1 day')->format('Y-m-d'),
            'status'       => fn () => fake()->randomElement([
                AgendamentoStatus::Concluido,
                AgendamentoStatus::Cancelado,
                AgendamentoStatus::NoShow,
            ]),
        ]);

        // Hoje — para testar a dashboard
        Agendamento::factory()->count(5)->create([
            'barbearia_id' => 1,
            'cliente_id'   => fn () => $clientes->random()->id,
            'barbeiro_id'  => fn () => $barbeiros->random()->id,
            'data'         => now()->format('Y-m-d'),
            'status'       => fn () => fake()->randomElement([
                AgendamentoStatus::Pendente,
                AgendamentoStatus::Confirmado,
            ]),
        ]);

        // Futuros — para testar lembretes
        Agendamento::factory()->count(10)->create([
            'barbearia_id' => 1,
            'cliente_id'   => fn () => $clientes->random()->id,
            'barbeiro_id'  => fn () => $barbeiros->random()->id,
            'data'         => fn () => fake()->dateTimeBetween('+1 day', '+14 days')->format('Y-m-d'),
            'status'       => AgendamentoStatus::Pendente,
        ]);
    }
}
