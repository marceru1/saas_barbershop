<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * O coração do sistema. `barbeiro_id` NULL = qualquer barbeiro disponível.
     * `status`/`origem` guardam valores dos enums App\Enums\AgendamentoStatus
     * e App\Enums\AgendamentoOrigem.
     */
    public function up(): void
    {
        Schema::create('agendamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbearia_id')
                ->constrained('barbearias')
                ->cascadeOnDelete();

            $table->foreignId('cliente_id')
                ->constrained('clientes')
                ->cascadeOnDelete();

            $table->foreignId('barbeiro_id')
                ->nullable()
                ->constrained('barbeiros')
                ->nullOnDelete();

            $table->date('data');
            $table->time('horario_inicio');
            $table->time('horario_fim'); // calculado pela soma das durações dos serviços
            $table->string('status', 20)->default('pendente');
            $table->string('origem', 20)->default('whatsapp');
            $table->text('observacoes')->nullable();
            $table->text('cancelamento_motivo')->nullable();
            $table->timestamps();

            $table->index(['barbearia_id', 'data', 'status']);
            $table->index(['barbearia_id', 'barbeiro_id', 'data']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agendamentos');
    }
};
