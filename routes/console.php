<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// backup automático todo dia de madrugada (na HostGator: cron do cPanel chamando "schedule:run" a cada minuto)
Schedule::command('pista1:backup')->dailyAt(config('oficina.backup.hour', '03:00'))->withoutOverlapping();
