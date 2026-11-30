<?php

namespace App\Filament\Resources\Lembretes\Schemas;

use Filament\Schemas\Schema;

/**
 * O recurso é somente leitura; o schema existe apenas para cumprir o
 * contrato da Resource (nada é criado/editado no painel).
 */
class LembreteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                //
            ]);
    }
}
