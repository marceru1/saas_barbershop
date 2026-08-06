<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clientes identificados por telefone (WhatsApp). Telefone único por barbearia.
     */
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbearia_id')
                ->constrained('barbearias')
                ->cascadeOnDelete();

            $table->string('nome', 150)->default('Cliente'); // preenchido na 1ª conversa
            $table->string('telefone', 20);
            $table->string('email', 255)->nullable();
            $table->date('data_nascimento')->nullable();
            $table->text('observacoes')->nullable(); // notas internas do admin
            $table->unsignedInteger('total_visitas')->default(0);
            $table->date('ultima_visita')->nullable();
            $table->timestamps();

            $table->unique(['barbearia_id', 'telefone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes');
    }
};
