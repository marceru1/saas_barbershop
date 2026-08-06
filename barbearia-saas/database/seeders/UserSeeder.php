<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Silber\Bouncer\BouncerFacade as Bouncer;

class UserSeeder extends Seeder
{
    /**
     * Admin principal + barbeiro com acesso ao painel.
     *
     * Requer que as migrations do Bouncer (roles/abilities) existam —
     * rodar `php artisan bouncer:install` após o composer install.
     */
    public function run(): void
    {
        $admin = User::create([
            'barbearia_id' => 1,
            'name'         => 'Zé Admin',
            'email'        => 'admin@barbearia.dev',
            'password'     => Hash::make('password'),
            'telefone'     => '5592999990000',
            'ativo'        => true,
        ]);
        Bouncer::assign(Role::Admin->value)->to($admin);

        $userBarbeiro = User::create([
            'barbearia_id' => 1,
            'name'         => 'João Silva',
            'email'        => 'joao@barbearia.dev',
            'password'     => Hash::make('password'),
            'ativo'        => true,
        ]);
        Bouncer::assign(Role::Barbeiro->value)->to($userBarbeiro);
    }
}
