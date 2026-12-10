<?php

use App\Support\PlatformFeatures;
use Illuminate\Support\Facades\Schedule;

// Lock expiry (minutes) bounds how long a crashed run can block the next one; the default is 24 hours.
Schedule::command('gavreka:publish-scheduled')->everyMinute()->withoutOverlapping(5)->when(fn (): bool => PlatformFeatures::cmsWebsite());

Schedule::command('gavreka:heartbeat')->everyMinute()->withoutOverlapping(5);

Schedule::command('gavreka:health --store')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
Schedule::command('gavreka:client-project-tick')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground()->when(fn (): bool => PlatformFeatures::clientProjects());
Schedule::command('gavreka:queue-tick')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('gavreka:backup')->dailyAt('02:00')->withoutOverlapping(120)->runInBackground();
