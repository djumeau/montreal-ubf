<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Locale;

/**
 * An approximate place found from a visitor's IP address (country, region, city). No IP address is kept.
 */
class AnalyticsLocation extends Model
{
    protected $table = 'analytics_locations';

    protected $fillable = [
        'country_code',
        'region_code',
        'region_name',
        'city_name',
    ];

    /**
     * Page views from this place.
     */
    public function pageViews(): HasMany
    {
        return $this->hasMany(AnalyticsPageView::class, 'location_id');
    }

    /**
     * Document downloads from this place.
     */
    public function documentEvents(): HasMany
    {
        return $this->hasMany(AnalyticsDocumentEvent::class, 'location_id');
    }

    /**
     * Country name in the page's language, e.g. "CA" -> "Canada"; "DE" -> "Germany" / "Allemagne".
     * Falls back to the code where the intl extension is missing.
     */
    public static function countryName(string $code, ?string $locale = null): string
    {
        if (!class_exists(Locale::class)) {
            return $code;
        }

        $name = Locale::getDisplayRegion('-' . $code, $locale ?? app()->getLocale());

        return $name !== '' && $name !== $code ? $name : $code;
    }

    /**
     * City, region and country, leaving out the parts that aren't known: "Sherbrooke, Quebec, Canada" / "Paris, Île-de-France, France".
     * The country is in the page's (or the email's) language.
     * Usage: $location->place_label
     */
    public function getPlaceLabelAttribute(): string
    {
        return implode(', ', array_filter([$this->city_name, $this->region_name, $this->country_name]));
    }

    /**
     * Usage: $location->country_name
     */
    public function getCountryNameAttribute(): string
    {
        return static::countryName($this->country_code);
    }
}
