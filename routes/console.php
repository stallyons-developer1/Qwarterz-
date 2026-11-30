<?php

use Illuminate\Support\Facades\Schedule;

// Expire old challenges and end battles whose time is up (production: run `php artisan schedule:work`
// or a cron calling `schedule:run` every minute).
Schedule::command('battles:tidy')->everyMinute()->withoutOverlapping();

// Dash Contests: start or cancel (refund) at registration close, rank at the end of the window.
Schedule::command('contests:tidy')->everyMinute()->withoutOverlapping();
