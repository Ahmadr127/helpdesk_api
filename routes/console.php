<?php

use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    /** @var ClosureCommand $this */
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

Schedule::command('pengajuan:auto-confirm')->everyMinute()->withoutOverlapping();

// Sinkronisasi user dua arah dengan SSO (reconcile) — no-op bila SSO_SYNC_ENABLED=false.
Schedule::command('sso:sync')->everyMinute()->withoutOverlapping()->runInBackground();
