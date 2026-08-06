<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Profissionais da barbearia. `user_id` é opcional (acesso ao Filament).
     */
    public function up(): void
    {
        Schema::create('barbeiros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbearia_id')
                ->constrained('barbearias')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('nome', 150);
            $table->string('telefone', 20)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('foto_path', 500)->nullable();
            // Lista livre definida por cada barbearia, ex: ["corte","barba","coloração"]
            $table->json('especialidades')->nullable();
            $table->decimal('comissao_percentual', 5, 2)->default(0.00);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barbeiros');
    }
};
