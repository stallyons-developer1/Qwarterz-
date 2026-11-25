<?php

namespace App\Console\Commands;

use App\Battles\BattleService;
use Illuminate\Console\Command;

/**
 * Expires old challenges and ends battles whose time ran out (runs every minute via the scheduler).
 */
class TidyBattles extends Command
{
    protected $signature = 'battles:tidy';

    protected $description = 'Expire old challenges and end battles whose time is up';

    public function handle(BattleService $battles): int
    {
        $changed = $battles->tidy();
        $this->info("Updated {$changed} battle(s).");

        return self::SUCCESS;
    }
}
