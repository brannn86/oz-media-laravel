<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * content_items is the team dashboard's own table (2026_12_14), not the public site's.
 * - commercial_brief: Marketing & Sales' official brief for commercial content (SOP Tim Digital Bab 3-4).
 * - publish_checked_at/by: the pre-publishing check (SOP Tim Digital Bab 6-1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_items', function (Blueprint $table) {
            $table->json('commercial_brief')->nullable();
            $table->dateTime('publish_checked_at')->nullable();
            $table->foreignId('publish_checked_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('content_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('publish_checked_by');
            $table->dropColumn(['commercial_brief', 'publish_checked_at']);
        });
    }
};
