<?php

namespace App\Filament\Resources\Conversas\Schemas;

use Filament\Schemas\Schema;

/**
 * O recurso é somente leitura; o schema existe apenas para cumprir o
 * contrato da Resource (nada é criado/editado no painel).
 */
class ConversaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                //
            ]);
    }
}
