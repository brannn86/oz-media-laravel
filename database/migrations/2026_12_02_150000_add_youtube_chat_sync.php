<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The YouTube channel connected for live chat sync (Station Settings > Streaming).
        Schema::table('stations', function (Blueprint $table) {
            $table->text('youtube_refresh_token')->nullable();
            $table->string('youtube_channel_id')->nullable();
            $table->string('youtube_channel_title')->nullable();
        });

        // YouTube messages have no website user: they carry their YouTube author instead.
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('source', 16)->default('website');
            $table->string('youtube_id')->nullable()->unique();
            $table->string('author_name')->nullable();
            $table->string('author_avatar', 500)->nullable();
            $table->string('author_channel_id')->nullable()->index();
            // Website messages sent while YouTube is live: pending, sent or failed.
            $table->string('youtube_status', 16)->nullable();
        });

        Schema::table('chat_message_archives', function (Blueprint $table) {
            $table->string('source', 16)->default('website');
            $table->string('author_name')->nullable();
            $table->string('author_channel_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chat_message_archives', function (Blueprint $table) {
            $table->dropColumn(['source', 'author_name', 'author_channel_id']);
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropUnique(['youtube_id']);
            $table->dropIndex(['author_channel_id']);
            $table->dropColumn(['source', 'youtube_id', 'author_name', 'author_avatar', 'author_channel_id', 'youtube_status']);
        });

        Schema::table('stations', function (Blueprint $table) {
            $table->dropColumn(['youtube_refresh_token', 'youtube_channel_id', 'youtube_channel_title']);
        });
    }
};
