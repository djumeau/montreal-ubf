<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Google Calendar entry an event was imported from (Manage Schedule, Import Calendar Events); null for events made
     * by hand. Each date of a repeating entry has its own id, and "unique" keeps it from being imported twice.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('google_event_id')->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropUnique(['google_event_id']);
            $table->dropColumn('google_event_id');
        });
    }
};
