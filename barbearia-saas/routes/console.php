<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Task 4.1 — pipeline de lembretes: a cada minuto varre a janela de alvo
 * (24h/1h antes do horário do agendamento) das barbearias ativas e enfileira
 * o envio. withoutOverlapping evita duas execuções simultâneas do comando
 * (mutex por cache) quando o cron atrasa/encavalca.
 */
Schedule::command('lembretes:gerar')->everyMinute()->withoutOverlapping();
