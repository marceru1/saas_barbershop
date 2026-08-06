<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Uma conversa por cliente por sessão de atendimento via WhatsApp.
     * `status`/`modo` guardam valores dos enums ConversaStatus/ConversaModo.
     */
    public function up(): void
    {
        Schema::create('conversas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbearia_id')
                ->constrained('barbearias')
                ->cascadeOnDelete();

            $table->foreignId('cliente_id')
                ->constrained('clientes')
                ->cascadeOnDelete();

            $table->foreignId('agendamento_id')
                ->nullable()
                ->constrained('agendamentos')
                ->nullOnDelete();

            $table->string('status', 20)->default('ativa');
            $table->string('canal', 20)->default('whatsapp');
            // Estado atual da conversa para o LLM (ex: { intenção, serviço, data })
            $table->json('contexto')->nullable();
            $table->unsignedTinyInteger('tentativas_llm')->default(0);
            $table->string('modo', 10)->default('llm');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversas');
    }
};
