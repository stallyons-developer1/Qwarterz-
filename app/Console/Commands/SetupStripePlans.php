<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Laravel\Cashier\Cashier;

/**
 * Creates the Qwarterz products and monthly prices in Stripe (test or live, depending on
 * STRIPE_SECRET) and prints the price IDs to put in .env. Safe to run once per Stripe account.
 */
class SetupStripePlans extends Command
{
    protected $signature = 'plans:setup-stripe';

    protected $description = 'Create the Qwarterz products and monthly prices in Stripe';

    public function handle(): int
    {
        if (! config('cashier.secret')) {
            $this->error('Set STRIPE_SECRET in .env first.');

            return self::FAILURE;
        }

        $stripe = Cashier::stripe();
        $lines = [];

        foreach (config('qwarterz.plans') as $key => $plan) {
            if ($plan['price_id']) {
                $this->line("{$plan['name']}: already set ({$plan['price_id']}), skipped.");

                continue;
            }

            $product = $stripe->products->create([
                'name' => "Qwarterz {$plan['name']}",
                'description' => implode(' · ', $plan['perks']),
                'metadata' => ['qwarterz_plan' => $key],
            ]);
            $price = $stripe->prices->create([
                'product' => $product->id,
                'unit_amount' => (int) round($plan['amount'] * 100),
                'currency' => config('cashier.currency'),
                'recurring' => ['interval' => 'month'],
                'metadata' => ['qwarterz_plan' => $key],
            ]);

            $lines[] = 'STRIPE_PRICE_'.strtoupper($key).'='.$price->id;
            $this->info("{$plan['name']}: created {$price->id}");
        }

        if ($lines) {
            $this->newLine();
            $this->line('Add these to .env:');
            foreach ($lines as $line) {
                $this->line($line);
            }
        }

        return self::SUCCESS;
    }
}
