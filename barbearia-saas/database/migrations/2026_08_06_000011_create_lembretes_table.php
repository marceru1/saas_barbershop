<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lembretes enviados por agendamento. Evita reenvio e permite auditagem.
     * `tipo`/`status` guardam valores dos enums LembreteTipo/LembreteStatus.
     */
    public function up(): void
    {
        Schema::create('lembretes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbearia_id')
                ->constrained('barbearias')
                ->cascadeOnDelete();

            $table->foreignId('agendamento_id')
                ->constrained('agendamentos')
                ->cascadeOnDelete();

            $table->string('tipo', 20); // '24h' | '1h' | 'confirmacao' | 'cancelamento'
            $table->timestamp('enviado_em')->nullable();
            $table->string('status', 20)->default('pendente');
            $table->text('erro_msg')->nullable(); // log de erro se falhar
            $table->timestamps();

            $table->unique(['agendamento_id', 'tipo']);
            $table->index(['barbearia_id', 'status', 'enviado_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lembretes');
    }
};
