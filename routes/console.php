<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sinkronisasi ETL EIS (dim_staff + fact_staff_daily) dari database utama ke database EIS.
Schedule::command('eis:sync')->everyFifteenMinutes()->withoutOverlapping();
