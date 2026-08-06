<?php

namespace Database\Seeders;

use App\Enums\DiaSemana;
use App\Models\Barbearia;
use Illuminate\Database\Seeder;

class BarbeariaSeeder extends Seeder
{
    /**
     * Uma barbearia de dev.
     */
    public function run(): void
    {
        Barbearia::create([
            'nome'                   => 'Barbearia do Zé',
            'slug'                   => 'barbearia-do-ze',
            'telefone'               => '5592999990001',
            'endereco'               => 'Rua das Tesouras, 42 - Manaus/AM',
            'evolution_instance_id'  => 'barbearia_dev',
            'evolution_instance_key' => 'dev-key-placeholder',
            'horario_abertura'       => '08:00',
            'horario_fechamento'     => '19:00',
            'dias_funcionamento'     => [
                DiaSemana::Segunda->value,
                DiaSemana::Terca->value,
                DiaSemana::Quarta->value,
                DiaSemana::Quinta->value,
                DiaSemana::Sexta->value,
                DiaSemana::Sabado->value,
            ],
            'intervalo_agendamento'  => 30,
            'ativa'                  => true,
        ]);
    }
}
