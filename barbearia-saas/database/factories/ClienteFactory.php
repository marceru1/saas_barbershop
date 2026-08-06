<?php

namespace Database\Factories;

use App\Models\Barbearia;
use App\Models\Cliente;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Cliente>
 */
class ClienteFactory extends Factory
{
    protected $model = Cliente::class;

    public function definition(): array
    {
        return [
            'barbearia_id'   => Barbearia::factory(),
            'nome'           => fake('pt_BR')->name('male'),
            'telefone'       => '559299'.fake()->numerify('#######'),
            'email'          => fake()->optional()->safeEmail(),
            'data_nascimento' => fake()->optional()->dateTimeBetween('-70 years', '-18 years'),
            'observacoes'    => fake()->optional()->sentence(),
            'total_visitas'  => fake()->numberBetween(0, 20),
            'ultima_visita'  => fake()->optional()->dateTimeBetween('-6 months', 'now'),
        ];
    }
}
