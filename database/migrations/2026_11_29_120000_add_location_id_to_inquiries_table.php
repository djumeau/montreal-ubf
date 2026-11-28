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
        // Approximate place a contact form message was sent from (estimated from the IP address, which isn't kept).
        // Null for older messages, private networks and unknown addresses
        Schema::table('inquiries', function (Blueprint $table) {
            $table->foreignId('location_id')
                  ->nullable()
                  ->after('message')
                  ->constrained('analytics_locations')
                  ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_id');
        });
    }
};
