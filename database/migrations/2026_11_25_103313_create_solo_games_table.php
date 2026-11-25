<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('solo_games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('level', 20);
            $table->unsignedInteger('seed');
            // playing | won | abandoned | rejected
            $table->string('status', 12)->default('playing');
            $table->unsignedInteger('moves')->nullable();
            $table->unsignedInteger('points')->nullable();
            $table->unsignedInteger('time_ms')->nullable();
            $table->longText('move_log')->nullable();
            $table->string('rejection')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'level', 'status', 'time_ms']);
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('solo_games');
    }
};
