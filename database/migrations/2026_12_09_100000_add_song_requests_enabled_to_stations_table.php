<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Off: listeners can't send song requests and the Request tab is hidden.
        Schema::table('stations', function (Blueprint $table) {
            $table->boolean('song_requests_enabled')->default(true)->after('rewards_page_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('stations', function (Blueprint $table) {
            $table->dropColumn('song_requests_enabled');
        });
    }
};
