<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Disponibilidade por dia da semana de cada barbeiro.
     *
     * `dia_semana` guarda o valor do enum App\Enums\DiaSemana ('mon'...'sun').
     * (No design original era TINYINT 0-6; unificado via enum para casar
     * com barbearias.dias_funcionamento.)
     */
    public function up(): void
    {
        Schema::create('barbeiro_horarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbeiro_id')
                ->constrained('barbeiros')
                ->cascadeOnDelete();

            $table->string('dia_semana', 3);
            $table->time('hora_inicio');
            $table->time('hora_fim');
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['barbeiro_id', 'dia_semana']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barbeiro_horarios');
    }
};
