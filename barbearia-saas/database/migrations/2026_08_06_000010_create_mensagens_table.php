<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cada mensagem individual da conversa. Apenas created_at (sem updated_at).
     */
    public function up(): void
    {
        Schema::create('mensagens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbearia_id')
                ->constrained('barbearias')
                ->cascadeOnDelete();

            $table->foreignId('conversa_id')
                ->constrained('conversas')
                ->cascadeOnDelete();

            $table->string('direcao', 10);   // MensagemDirecao: 'entrada' | 'saida'
            $table->text('conteudo');
            $table->string('tipo', 20)->default('texto'); // MensagemTipo
            $table->string('processado_por', 20)->nullable(); // MensagemProcessadoPor
            $table->json('llm_response')->nullable(); // resposta bruta do LLM (debug)
            $table->string('whatsapp_msg_id', 100)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['conversa_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mensagens');
    }
};
