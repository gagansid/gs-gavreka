<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('gavreka:publish-scheduled')->everyMinute()->withoutOverlapping();
