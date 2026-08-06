<?php

namespace Database\Factories;

use App\Models\Barbearia;
use App\Models\Barbeiro;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Barbeiro>
 */
class BarbeiroFactory extends Factory
{
    protected $model = Barbeiro::class;

    public function definition(): array
    {
        return [
            'barbearia_id'        => Barbearia::factory(),
            'nome'                => fake('pt_BR')->name('male'),
            'telefone'            => '559299'.fake()->numerify('#######'),
            'email'               => fake()->unique()->safeEmail(),
            'foto_path'           => null,
            'especialidades'      => fake()->randomElements(
                ['corte', 'barba', 'coloração', 'hidratação', 'sobrancelha'],
                fake()->numberBetween(1, 3)
            ),
            'comissao_percentual' => fake()->randomFloat(2, 30, 60),
            'ativo'               => true,
        ];
    }
}
