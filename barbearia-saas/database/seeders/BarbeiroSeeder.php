<?php

namespace Database\Seeders;

use App\Enums\DiaSemana;
use App\Models\Barbeiro;
use App\Models\BarbeiroHorario;
use App\Models\User;
use Illuminate\Database\Seeder;

class BarbeiroSeeder extends Seeder
{
    /**
     * Dois barbeiros com horários de trabalho por dia da semana.
     */
    public function run(): void
    {
        $userBarbeiro = User::where('email', 'joao@barbearia.dev')->first();

        // Barbeiro 1 — João (seg, qua, sex, sáb)
        $joao = Barbeiro::create([
            'barbearia_id'        => 1,
            'user_id'             => $userBarbeiro?->id,
            'nome'                => 'João Silva',
            'especialidades'      => ['corte', 'barba'],
            'comissao_percentual' => 50.00,
            'ativo'               => true,
        ]);
        foreach ([DiaSemana::Segunda, DiaSemana::Quarta, DiaSemana::Sexta, DiaSemana::Sabado] as $dia) {
            BarbeiroHorario::create([
                'barbeiro_id' => $joao->id,
                'dia_semana'  => $dia->value,
                'hora_inicio' => '08:00',
                'hora_fim'    => '18:00',
                'ativo'       => true,
            ]);
        }

        // Barbeiro 2 — Pedro (ter, qui, sáb)
        $pedro = Barbeiro::create([
            'barbearia_id'        => 1,
            'nome'                => 'Pedro Alves',
            'especialidades'      => ['corte', 'barba', 'coloração'],
            'comissao_percentual' => 45.00,
            'ativo'               => true,
        ]);
        foreach ([DiaSemana::Terca, DiaSemana::Quinta, DiaSemana::Sabado] as $dia) {
            BarbeiroHorario::create([
                'barbeiro_id' => $pedro->id,
                'dia_semana'  => $dia->value,
                'hora_inicio' => '09:00',
                'hora_fim'    => '19:00',
                'ativo'       => true,
            ]);
        }
    }
}
