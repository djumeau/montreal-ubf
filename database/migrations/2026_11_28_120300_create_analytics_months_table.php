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
        // One row per finished month, written once by analytics:close-month: the month's totals.
        // A year's summary adds up its months
        Schema::create('analytics_months', function (Blueprint $table) {
            $table->id();

            $table->date('month')->unique(); // First day of the month, e.g. 2026-11-01

            $table->unsignedInteger('page_views')->default(0);
            $table->unsignedInteger('visitor_days')->default(0); // Each day's unique visitors, added up
            $table->unsignedInteger('document_downloads')->default(0);
            $table->unsignedInteger('countries')->default(0);

            $table->timestamp('closed_at'); // When the month was tabulated

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analytics_months');
    }
};
