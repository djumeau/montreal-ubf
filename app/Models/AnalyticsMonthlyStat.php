<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a finished month's breakdown, e.g. dimension "page", item "about", total 412.
 */
class AnalyticsMonthlyStat extends Model
{
    protected $table = 'analytics_monthly_stats';

    public $timestamps = false;

    protected $fillable = [
        'analytics_month_id',
        'dimension',
        'item',
        'label',
        'total',
        'visitors',
    ];

    /**
     * The month this line belongs to.
     */
    public function month(): BelongsTo
    {
        return $this->belongsTo(AnalyticsMonth::class, 'analytics_month_id');
    }
}
