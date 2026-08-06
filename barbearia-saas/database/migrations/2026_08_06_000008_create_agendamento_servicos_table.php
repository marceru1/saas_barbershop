<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pivot: múltiplos serviços por agendamento.
     * `preco_cobrado` é snapshot do preço no momento do agendamento.
     *
     * Nota: inclui updated_at (além de created_at) porque o model usa
     * `->withTimestamps()` no belongsToMany, que exige ambas as colunas.
     */
    public function up(): void
    {
        Schema::create('agendamento_servicos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agendamento_id')
                ->constrained('agendamentos')
                ->cascadeOnDelete();

            $table->foreignId('servico_id')
                ->constrained('servicos')
                ->cascadeOnDelete();

            $table->decimal('preco_cobrado', 8, 2);
            $table->timestamps();

            $table->unique(['agendamento_id', 'servico_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agendamento_servicos');
    }
};
