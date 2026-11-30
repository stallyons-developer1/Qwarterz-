<?php

namespace App\Console\Commands;

use App\Contests\ContestService;
use Illuminate\Console\Command;

/**
 * Starts contests whose registration closed (or cancels + refunds them with too few players),
 * ranks contests whose play window ended, and retries refunds Stripe refused before.
 */
class TidyContests extends Command
{
    protected $signature = 'contests:tidy';

    protected $description = 'Start, cancel (with refunds) and finish Dash Contests on time';

    public function handle(ContestService $contests): int
    {
        $counts = $contests->tidy();

        if (array_sum($counts) > 0) {
            $this->info(collect($counts)->map(fn ($n, $what) => "$what: $n")->implode(', '));
        }

        return $counts['refunds_failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
