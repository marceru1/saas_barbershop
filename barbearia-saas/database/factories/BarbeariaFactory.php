<?php

namespace Database\Factories;

use App\Models\Barbearia;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Barbearia>
 */
class BarbeariaFactory extends Factory
{
    protected $model = Barbearia::class;

    public function definition(): array
    {
        return [
            'nome'                   => fake()->company().' Barbearia',
            'slug'                   => fake()->unique()->slug(),
            'telefone'               => '559299'.fake()->numerify('#######'),
            'endereco'               => fake()->address(),
            'evolution_instance_id'  => fake()->slug(2),
            'evolution_instance_key' => 'dev-key-'.fake()->uuid(),
            'horario_abertura'       => '08:00',
            'horario_fechamento'     => '19:00',
            'dias_funcionamento'     => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
            'intervalo_agendamento'  => 30,
            'ativa'                  => true,
        ];
    }
}
