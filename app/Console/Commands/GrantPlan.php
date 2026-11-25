<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Gives a player a plan for free for some days (support, giveaways, or local testing without
 * Stripe). Stored like a Cashier subscription that ends on its own; nothing is sent to Stripe.
 */
class GrantPlan extends Command
{
    protected $signature = 'plans:grant {email} {plan} {--days=30 : How long the free plan lasts}';

    protected $description = 'Give a player a plan for free (no Stripe charge)';

    public function handle(): int
    {
        $plan = $this->argument('plan');
        $config = config("qwarterz.plans.$plan");
        if (! $config) {
            $this->error('Unknown plan. Use one of: '.implode(', ', array_keys(config('qwarterz.plans'))));

            return self::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No player with that email.');

            return self::FAILURE;
        }

        $days = max(1, (int) $this->option('days'));
        $user->subscriptions()->create([
            'type' => $plan,
            'stripe_id' => 'comp_'.Str::random(20),
            'stripe_status' => 'active',
            'stripe_price' => $config['price_id'] ?: 'comp',
            'quantity' => 1,
            'ends_at' => now()->addDays($days),
        ]);

        $this->info("{$user->email} has the {$config['name']} plan for {$days} days.");

        return self::SUCCESS;
    }
}
