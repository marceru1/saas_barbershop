<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Ordem importa por causa das FKs:
     * barbearia → users → barbeiros → servicos → clientes → agendamentos.
     */
    public function run(): void
    {
        $this->call([
            BarbeariaSeeder::class,
            UserSeeder::class,
            BarbeiroSeeder::class,
            ServicoSeeder::class,
            ClienteSeeder::class,
            AgendamentoSeeder::class,
        ]);
    }
}
