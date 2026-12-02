<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cards on the About page, each opening its own page (/{station}/about/{slug}).
        Schema::create('about_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->text('body')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['station_id', 'slug']);
            $table->index(['station_id', 'is_active']);
        });

        // The people behind the scenes, shown on the About page like the announcers.
        Schema::create('crew_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('role')->nullable();
            $table->text('bio')->nullable();
            $table->jsonb('social_links')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['station_id', 'is_active']);
        });

        // About page sections: on/off and an optional heading (empty: the default).
        Schema::table('stations', function (Blueprint $table) {
            $table->boolean('about_cards_enabled')->default(true)->after('about_content');
            $table->string('about_cards_heading')->nullable()->after('about_cards_enabled');
            $table->boolean('crew_enabled')->default(true)->after('about_cards_heading');
            $table->string('crew_heading')->nullable()->after('crew_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('stations', function (Blueprint $table) {
            $table->dropColumn(['about_cards_enabled', 'about_cards_heading', 'crew_enabled', 'crew_heading']);
        });

        Schema::dropIfExists('crew_members');
        Schema::dropIfExists('about_cards');
    }
};
