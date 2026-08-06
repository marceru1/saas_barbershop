<?php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Isolamento multi-tenant via global scope + auto-assign de barbearia_id.
 *
 * O scope só é aplicado quando existe `session('barbearia_id')` — em
 * contexto de console/queue não há sessão e nada é filtrado (seeders e
 * jobs rodam sem tenant). Para produção, escopar via request/tenant
 * middleware é mais robusto que sessão (ver relatório).
 */
trait BelongsToBarbearia
{
    protected static function bootBelongsToBarbearia(): void
    {
        static::addGlobalScope('barbearia', function (Builder $query) {
            if (session('barbearia_id')) {
                $query->where('barbearia_id', session('barbearia_id'));
            }
        });

        static::creating(function (Model $model) {
            if (! $model->barbearia_id && session('barbearia_id')) {
                $model->barbearia_id = session('barbearia_id');
            }
        });
    }
}
