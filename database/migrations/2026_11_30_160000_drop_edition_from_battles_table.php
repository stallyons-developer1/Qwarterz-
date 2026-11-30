<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Breeze Qwarterz is its own project now (separate database), so battles no longer carry a site.
     */
    public function up(): void
    {
        Schema::table('battles', function (Blueprint $table) {
            $table->dropIndex(['edition', 'mode', 'status']);
            $table->dropColumn('edition');
        });
    }

    public function down(): void
    {
        Schema::table('battles', function (Blueprint $table) {
            $table->string('edition', 10)->default('qwarterz')->after('mode');
            $table->index(['edition', 'mode', 'status']);
        });
    }
};
