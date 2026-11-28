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
        // A finished month's breakdowns, one row per dimension and item, e.g. ("page", "about", total 412)
        // or ("country", "CA", total 380). Labels are copied so the summaries stay readable after files or studies are deleted
        Schema::create('analytics_monthly_stats', function (Blueprint $table) {
            $table->id();

            $table->foreignId('analytics_month_id')
                  ->constrained('analytics_months')
                  ->cascadeOnDelete();

            $table->string('dimension', 20); // day, page, referrer, country, region, city, browser, os, device, document, study, locale...
            $table->string('item', 191);     // e.g. "2026-11-03", "about", "CA", or an attachment id
            $table->string('label')->nullable();

            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('visitors')->default(0); // Visitor-days, where it applies (days, pages)

            $table->unique(['analytics_month_id', 'dimension', 'item']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analytics_monthly_stats');
    }
};
