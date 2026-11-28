<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A counted public page view (config/analytics.php "pages"). Rows of the current month only.
 */
class AnalyticsPageView extends Model
{
    protected $table = 'analytics_page_views';

    public $timestamps = false; // occurred_at is the time of the view

    protected $fillable = [
        'occurred_at',
        'occurred_on',
        'page_key',
        'route_name',
        'path',
        'subject_id',
        'locale',
        'visitor_key',
        'referrer_domain',
        'browser',
        'os',
        'device_type',
        'is_authenticated',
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
     * Approximate place of the visitor, if found.
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(AnalyticsLocation::class, 'location_id');
    }
}
