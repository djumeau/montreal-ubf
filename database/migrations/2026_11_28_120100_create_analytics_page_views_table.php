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
        // One row per counted public page view (config/analytics.php "pages"). Rows of the current month only:
        // finished months are tabulated into analytics_months / analytics_monthly_stats, then deleted
        Schema::create('analytics_page_views', function (Blueprint $table) {
            $table->id();

            $table->timestamp('occurred_at');
            $table->date('occurred_on'); // Montreal date, for grouping by day the same way on MySQL, PostgreSQL and SQLite

            $table->string('page_key', 40);                        // e.g. "about" for both /about and /apropos
            $table->string('route_name', 100);                     // e.g. "apropos"
            $table->string('path');                                // Without the query string, e.g. "/etudes-bibliques/12"
            $table->unsignedBigInteger('subject_id')->nullable();  // Study or event shown on a details page
            $table->string('locale', 5);                           // Language the page was shown in

            $table->char('visitor_key', 16);                       // Same visitor on the same day; changes every day
            $table->string('referrer_domain')->nullable();         // Other sites only, e.g. "www.google.com"

            $table->string('browser', 32);                         // Families only, e.g. "Firefox"
            $table->string('os', 32);                              // e.g. "Android"
            $table->string('device_type', 16);                     // "desktop", "tablet" or "mobile"
            $table->boolean('is_authenticated')->default(false);

            $table->foreignId('location_id')
                  ->nullable() // Unknown, private or failed lookups
                  ->constrained('analytics_locations')
                  ->nullOnDelete();

            $table->index('occurred_on');
            $table->index(['page_key', 'occurred_on']);
            $table->index(['location_id', 'occurred_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analytics_page_views');
    }
};
