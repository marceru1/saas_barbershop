<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adiciona vínculo de tenant e campos extra ao users padrão do Laravel.
     *
     * Nota: `barbearia_id` é nullable para permitir um super-admin global
     * (sem barbearia) e migração segura em tabela já existente.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('barbearia_id')
                ->nullable()
                ->after('id')
                ->constrained('barbearias')
                ->cascadeOnDelete();

            $table->string('telefone', 20)->nullable()->after('email');
            $table->boolean('ativo')->default(true)->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('barbearia_id');
            $table->dropColumn(['telefone', 'ativo']);
        });
    }
};
