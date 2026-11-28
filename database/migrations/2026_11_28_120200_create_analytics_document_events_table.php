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
        // One row per counted Bible study document delivered through /documents/{attachment} (a PDF opened in a tab
        // or a DOCX saved both count as a download). Rows of the current month only, like analytics_page_views
        Schema::create('analytics_document_events', function (Blueprint $table) {
            $table->id();

            $table->timestamp('occurred_at');
            $table->date('occurred_on'); // Montreal date

            $table->string('event_type', 16)->default('download'); // Only "download" for now; room for other events later

            // Kept as null when the attachment or its study is deleted; the copied names below keep the history readable
            $table->foreignId('study_attachment_id')
                  ->nullable()
                  ->constrained('study_attachments')
                  ->nullOnDelete();

            $table->foreignId('bible_study_id')
                  ->nullable()
                  ->constrained('bible_studies')
                  ->nullOnDelete();

            $table->string('document_name');               // e.g. "jn_01.01-18.q.fr.pdf"
            $table->string('document_locale', 5);          // "en_CA" or "fr_CA"
            $table->string('document_type', 32);           // "question_sheet", "lecture" or "other"
            $table->string('document_format', 8);          // "pdf" or "docx"
            $table->string('study_label')->nullable();     // e.g. "Jn 1:1-18"

            $table->char('visitor_key', 16);
            $table->string('viewer_role', 16)->nullable(); // Role of a signed-in visitor, e.g. "member"; null for visitors
            $table->boolean('is_authenticated')->default(false);
            $table->string('referrer_domain')->nullable();

            $table->string('browser', 32);
            $table->string('os', 32);
            $table->string('device_type', 16);

            $table->foreignId('location_id')
                  ->nullable()
                  ->constrained('analytics_locations')
                  ->nullOnDelete();

            $table->index('occurred_on');
            $table->index(['study_attachment_id', 'occurred_on']);
            $table->index(['bible_study_id', 'occurred_on']);
            $table->index(['event_type', 'occurred_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analytics_document_events');
    }
};
