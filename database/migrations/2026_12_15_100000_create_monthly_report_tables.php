<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team dashboard v1.1: monthly platform figures and the monthly report to management. New tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_metrics', function (Blueprint $table) {
            $table->id();
            $table->date('month'); // first day of the month
            $table->string('channel');
            $table->unsignedBigInteger('followers')->nullable();
            $table->unsignedBigInteger('reach')->nullable();
            $table->unsignedBigInteger('impressions')->nullable();
            $table->unsignedBigInteger('engagement')->nullable();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('watch_time_minutes')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['month', 'channel']);
        });

        Schema::create('monthly_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->date('month'); // first day of the month
            $table->string('status')->index();
            $table->text('why_worked')->nullable();
            $table->text('why_not')->nullable();
            $table->text('next_month_plan')->nullable();
            $table->json('top_contents')->nullable();
            $table->unsignedInteger('leads_count')->nullable();
            $table->text('leads_notes')->nullable();
            $table->unsignedBigInteger('revenue')->nullable(); // rupiah
            $table->text('revenue_notes')->nullable();
            $table->json('figures')->nullable(); // frozen when submitted
            $table->text('revision_note')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['department_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_reports');
        Schema::dropIfExists('platform_metrics');
    }
};
