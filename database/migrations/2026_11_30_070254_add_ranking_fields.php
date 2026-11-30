<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * National ranking (M9): an Elo rating from ranked Multiplayer duels.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('rating')->default(1200)->after('settings');
            $table->unsignedInteger('ranked_wins')->default(0)->after('rating');
            $table->unsignedInteger('ranked_losses')->default(0)->after('ranked_wins');
            $table->unsignedInteger('ranked_draws')->default(0)->after('ranked_losses');
            $table->index(['country', 'rating']);
            $table->index('rating');
        });

        Schema::table('battle_players', function (Blueprint $table) {
            $table->smallInteger('rating_change')->nullable()->after('place');
        });
    }

    public function down(): void
    {
        Schema::table('battle_players', function (Blueprint $table) {
            $table->dropColumn('rating_change');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['country', 'rating']);
            $table->dropIndex(['rating']);
            $table->dropColumn(['rating', 'ranked_wins', 'ranked_losses', 'ranked_draws']);
        });
    }
};
