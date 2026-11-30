<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admin panel part 2 (M13): editable site content and chat/message reports.
     */
    public function up(): void
    {
        // Content the admin changed (affirmations, failure messages, profanity words, backgrounds, music).
        // A missing key means "use the default from the code".
        Schema::create('contents', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reported_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');                               // copy of the message (it may be deleted)
            $table->string('reason')->nullable();
            $table->string('status', 20)->default('open');      // open, resolved
            $table->string('resolution', 20)->nullable();       // deleted, banned, dismissed
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['reporter_id', 'message_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
        Schema::dropIfExists('contents');
    }
};
