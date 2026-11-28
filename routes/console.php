<?php

use Illuminate\Foundation\Inspiring;
use App\Services\GuestWorkspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('guests:prune {--hours=24}', function (GuestWorkspace $guests) {
    $count = $guests->prune((int) $this->option('hours'));
    $this->info("Deleted {$count} guest workspace(s).");
})->purpose('Delete guest users and their sandbox tenants older than --hours');

// Guests who never signed out (app uninstalled, token lost) are cleaned up here.
Schedule::command('guests:prune')->hourly();
