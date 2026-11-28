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
        // Approximate places found from visitors' IP addresses (MaxMind GeoLite2), shared by the analytics rows.
        // Only the place is kept: no IP address, no hash of one, no coordinates
        Schema::create('analytics_locations', function (Blueprint $table) {
            $table->id();

            $table->char('country_code', 2);                 // ISO 3166-1, e.g. "CA" (names are shown in the page's language)
            $table->string('region_code', 10)->default('');  // ISO 3166-2 subdivision, e.g. "QC"; '' when unknown
            $table->string('region_name')->default('');      // e.g. "Quebec"
            $table->string('city_name')->default('');        // e.g. "Montreal"

            // '' rather than null for unknown parts, so the unique index also holds for "country only" places
            $table->unique(['country_code', 'region_code', 'city_name']);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analytics_locations');
    }
};
