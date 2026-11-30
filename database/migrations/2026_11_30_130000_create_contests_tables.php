<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dash Contests (M10): paid entry, 3 boards per player inside a play window, prizes for the top 3.
     */
    public function up(): void
    {
        Schema::create('contests', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('level', 20);
            $table->unsignedInteger('entry_fee');          // cents
            $table->json('prizes');                         // cents, 1st..
            $table->unsignedSmallInteger('min_players');
            $table->dateTime('starts_at');                 // registration closes, play opens
            $table->dateTime('ends_at');                   // play window closes
            $table->json('seeds');                          // one board per game, secret until a player starts it
            $table->string('status', 20)->default('open');  // open, running, finished, cancelled
            $table->string('cancel_reason')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });

        Schema::create('contest_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('pending'); // pending, paid, refunded, expired
            $table->unsignedInteger('amount');                 // cents
            $table->string('checkout_session_id')->nullable()->index();
            $table->string('payment_intent')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->string('refund_error')->nullable();
            $table->unsignedTinyInteger('solved')->default(0);
            $table->unsignedBigInteger('total_time_ms')->default(0);
            $table->unsignedInteger('total_points')->default(0);
            $table->timestamp('completed_at')->nullable();     // all games played
            $table->unsignedInteger('place')->nullable();
            $table->unsignedInteger('prize')->nullable();      // cents
            $table->string('payout_status', 20)->nullable();   // pending, paid
            $table->timestamp('payout_at')->nullable();
            $table->string('payout_note')->nullable();
            $table->timestamps();

            $table->unique(['contest_id', 'user_id']);
        });

        Schema::create('contest_games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->string('status', 20)->default('playing'); // playing, won, gave_up, rejected, expired
            $table->dateTime('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('time_ms')->nullable();
            $table->unsignedInteger('moves')->default(0);
            $table->unsignedInteger('points')->default(0);
            $table->json('move_log')->nullable();
            $table->string('rejection')->nullable();
            $table->timestamps();

            $table->unique(['contest_entry_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contest_games');
        Schema::dropIfExists('contest_entries');
        Schema::dropIfExists('contests');
    }
};
