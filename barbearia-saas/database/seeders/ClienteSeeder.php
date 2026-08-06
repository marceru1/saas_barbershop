<?php

namespace Database\Seeders;

use App\Models\Cliente;
use Illuminate\Database\Seeder;

class ClienteSeeder extends Seeder
{
    /**
     * 10 clientes fake para dev.
     */
    public function run(): void
    {
        Cliente::factory()->count(10)->create(['barbearia_id' => 1]);
    }
}
