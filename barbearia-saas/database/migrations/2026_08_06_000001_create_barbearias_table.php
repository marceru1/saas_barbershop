<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tenant raiz do sistema. Tudo está vinculado a uma barbearia.
     */
    public function up(): void
    {
        Schema::create('barbearias', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 150);
            $table->string('slug', 150)->unique();
            $table->string('telefone', 20)->nullable();
            $table->text('endereco')->nullable();
            $table->string('evolution_instance_id', 100);
            $table->string('evolution_instance_key', 255)->nullable();
            $table->time('horario_abertura')->default('08:00');
            $table->time('horario_fechamento')->default('19:00');
            // Lista de valores do enum App\Enums\DiaSemana, ex: ["mon","tue","wed"]
            $table->json('dias_funcionamento');
            $table->smallInteger('intervalo_agendamento')->default(30); // em minutos
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barbearias');
    }
};
