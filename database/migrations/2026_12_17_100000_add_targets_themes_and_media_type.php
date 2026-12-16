<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Both tables are the team dashboard's own (2026_12_14), not the public site's.
 * - departments.settings: the Head's output targets and weekly day themes (SOP Tim Digital Bab 2-1, 6-2, Rencana: kalender mingguan).
 * - content_items.media_type: video, design ... for the brief lead time (SOP Tim Digital Bab 4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->jsonb('settings')->nullable();
        });

        Schema::table('content_items', function (Blueprint $table) {
            $table->string('media_type')->nullable()->after('format');
        });
    }

    public function down(): void
    {
        Schema::table('content_items', function (Blueprint $table) {
            $table->dropColumn('media_type');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn('settings');
        });
    }
};
