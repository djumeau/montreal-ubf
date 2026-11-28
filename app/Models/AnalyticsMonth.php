<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A finished month's totals, written once by analytics:close-month. A year's summary adds up its months.
 */
class AnalyticsMonth extends Model
{
    protected $table = 'analytics_months';

    protected $fillable = [
        'month',
        'page_views',
        'visitor_days',
        'document_downloads',
        'countries',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'month' => DateOnly::class, // "2026-11-01" on every database
            'closed_at' => 'datetime',
        ];
    }

    /**
     * The month's breakdowns (days, pages, countries, documents...).
     */
    public function stats(): HasMany
    {
        return $this->hasMany(AnalyticsMonthlyStat::class);
    }

    /**
     * Average unique visitors per day over the month.
     * Usage: $month->average_daily_visitors
     */
    public function getAverageDailyVisitorsAttribute(): float
    {
        return round($this->visitor_days / $this->month->daysInMonth, 1);
    }
}
