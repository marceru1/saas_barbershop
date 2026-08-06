<?php

namespace Database\Seeders;

use App\Models\Servico;
use Illuminate\Database\Seeder;

class ServicoSeeder extends Seeder
{
    /**
     * Serviços padrão. `categoria` é livre (VARCHAR), controlada por barbearia.
     */
    public function run(): void
    {
        $servicos = [
            ['nome' => 'Corte de Cabelo', 'preco' => 35.00, 'duracao_minutos' => 30, 'categoria' => 'corte'],
            ['nome' => 'Barba', 'preco' => 25.00, 'duracao_minutos' => 20, 'categoria' => 'barba'],
            ['nome' => 'Corte + Barba', 'preco' => 55.00, 'duracao_minutos' => 50, 'categoria' => 'combo'],
            ['nome' => 'Hidratação', 'preco' => 45.00, 'duracao_minutos' => 40, 'categoria' => 'estética'],
            ['nome' => 'Sobrancelha', 'preco' => 15.00, 'duracao_minutos' => 15, 'categoria' => 'estética'],
        ];

        foreach ($servicos as $servico) {
            Servico::create(array_merge($servico, [
                'barbearia_id' => 1,
                'ativo'        => true,
            ]));
        }
    }
}
