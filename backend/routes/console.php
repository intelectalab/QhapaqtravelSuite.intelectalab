<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('jobs:run-due')->everyMinute()->withoutOverlapping(5)->onOneServer();

Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('backups:daily')->dailyAt('03:00')->timezone('America/Lima')->withoutOverlapping(240)->onOneServer()->runInBackground();
Schedule::command('backups:cleanup')->hourly()->onOneServer();
Schedule::command('catalog:purge-wizard-photos')->hourly()->onOneServer()->withoutOverlapping(30);
Schedule::command('backups:health')->everyFifteenMinutes()->onOneServer()->withoutOverlapping(10);
