<?php

use App\Http\Controllers\Api\WebhookEvolutionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API (prefixo /api/v1)
|--------------------------------------------------------------------------
| Entregável WhatsApp: webhook público da Evolution + ping de verificação.
| CSRF off naturalmente aqui (grupo api), autenticação por header apikey.
*/

Route::prefix('v1')->group(function () {
    Route::get('/ping', function () {
        return response()->json(['pong' => true, 'time' => now()->toIso8601String()]);
    })->name('api.v1.ping');

    Route::post('/webhooks/evolution/{instanceId}', WebhookEvolutionController::class)
        ->name('api.v1.webhooks.evolution');
});
