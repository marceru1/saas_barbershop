<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catálogo de serviços. `categoria` é VARCHAR livre: cada barbearia
     * controla suas próprias categorias (sem enum).
     */
    public function up(): void
    {
        Schema::create('servicos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbearia_id')
                ->constrained('barbearias')
                ->cascadeOnDelete();

            $table->string('nome', 150);
            $table->text('descricao')->nullable();
            $table->decimal('preco', 8, 2);
            $table->smallInteger('duracao_minutos'); // usado para calcular horario_fim
            $table->string('categoria', 100)->nullable(); // ex: "corte", "barba", "estética"
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('servicos');
    }
};
