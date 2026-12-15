<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One production (interview, event, studio moment) and the content versions made from it
 * (SOP Tim Produksi Bab 4-2 "Satu Produksi, Banyak Materi").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('productions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->dateTime('scheduled_at')->nullable();
            $table->text('brief')->nullable();
            $table->text('location_talent')->nullable();
            $table->string('usage_rights')->nullable();
            $table->string('drive_url')->nullable();
            $table->foreignId('pic_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('program_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('announcer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // The dashboard's own table (2026_12_14), not one of the public site's.
        Schema::table('content_items', function (Blueprint $table) {
            $table->foreignId('production_id')->nullable()->after('department_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('content_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('production_id');
        });

        Schema::dropIfExists('productions');
    }
};
