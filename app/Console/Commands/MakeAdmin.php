<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Turns a player account into an admin (or back with --remove). The admin area is /admin.
 */
class MakeAdmin extends Command
{
    protected $signature = 'admin:make {email} {--remove : Take admin rights away}';

    protected $description = 'Give a player admin rights (or remove them)';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No player with that email.');

            return self::FAILURE;
        }

        $admin = ! $this->option('remove');
        $user->forceFill(['is_admin' => $admin])->save();

        $this->info($admin
            ? "{$user->email} is now an admin. Open /admin after logging in."
            : "{$user->email} is no longer an admin.");

        return self::SUCCESS;
    }
}
