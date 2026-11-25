<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Multiplayer (duel, 2 players) and Group (3–21 players) games on the same board.
     */
    public function up(): void
    {
        Schema::create('battles', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 10); // duel | group
            $table->string('level', 20);
            $table->unsignedInteger('seed');
            // pending (challenge sent) | waiting (group lobby) | active | finished | cancelled
            $table->string('status', 12);
            $table->foreignId('host_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('max_players')->default(2);
            $table->boolean('ranked')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('winner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['mode', 'status']);
        });

        Schema::create('battle_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // invited | joined | declined | left | done
            $table->string('status', 10);
            // live progress (shown to others, not trusted) and the checked final result
            $table->unsignedInteger('points')->default(0);
            $table->unsignedSmallInteger('rows')->default(0);
            $table->unsignedInteger('moves')->default(0);
            $table->boolean('solved')->default(false);
            $table->unsignedInteger('time_ms')->nullable();
            $table->boolean('verified')->default(false);
            $table->unsignedSmallInteger('place')->nullable();
            $table->longText('move_log')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['battle_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('battle_players');
        Schema::dropIfExists('battles');
    }
};
