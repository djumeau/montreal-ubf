<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A counted Bible study document download (a PDF opened in a tab or a DOCX saved). Rows of the current month only.
 */
class AnalyticsDocumentEvent extends Model
{
    protected $table = 'analytics_document_events';

    public $timestamps = false; // occurred_at is the time of the download

    public const DOWNLOAD = 'download';

    protected $fillable = [
        'occurred_at',
        'occurred_on',
        'event_type',
        'study_attachment_id',
        'bible_study_id',
        'document_name',
        'document_locale',
        'document_type',
        'document_format',
        'study_label',
        'visitor_key',
        'viewer_role',
        'is_authenticated',
        'referrer_domain',
        'browser',
        'os',
        'device_type',
        'location_id',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'occurred_on' => DateOnly::class,
            'is_authenticated' => 'boolean',
        ];
    }

    /**
     * The file downloaded; null once it has been deleted (document_name keeps its name).
     */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(StudyAttachment::class, 'study_attachment_id');
    }

    /**
     * The file's Bible study; null once it has been deleted (study_label keeps its passage).
     */
    public function bibleStudy(): BelongsTo
    {
        return $this->belongsTo(BibleStudy::class, 'bible_study_id');
    }

    /**
     * Approximate place of the visitor, if found.
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(AnalyticsLocation::class, 'location_id');
    }
}
