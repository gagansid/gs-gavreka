<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('gavreka:publish-scheduled')->everyMinute()->withoutOverlapping();

Schedule::command('gavreka:heartbeat')->everyMinute()->withoutOverlapping();

Schedule::command('gavreka:health --store')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('gavreka:backup')->dailyAt('02:00')->withoutOverlapping();
