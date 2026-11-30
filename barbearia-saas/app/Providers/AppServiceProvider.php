<?php

namespace App\Providers;

use App\Contracts\EvolutionInstanceResolver;
use App\Contracts\WhatsAppSender;
use App\Services\WhatsApp\BarbeariaInstanceResolver;
use App\Services\WhatsApp\EvolutionSender;
use App\Services\WhatsApp\LogSender;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Driver de envio WhatsApp conforme config('whatsapp.sender').
        // Singleton: job/bot resolvem uma vez por worker.
        $this->app->singleton(WhatsAppSender::class, function (Application $app): WhatsAppSender {
            return match ((string) config('whatsapp.sender')) {
                'evolution' => new EvolutionSender($app->make(EvolutionInstanceResolver::class)),
                default     => new LogSender,
            };
        });

        // Registro de instâncias Evolution (id + apikey) — injetável p/ testes.
        $this->app->singleton(EvolutionInstanceResolver::class, BarbeariaInstanceResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
