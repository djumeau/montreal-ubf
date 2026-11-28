<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A calendar date stored as "Y-m-d" on every database.
 * Laravel's "date" cast stores "Y-m-d 00:00:00" on SQLite, which breaks comparisons such as
 * whereBetween('occurred_on', ['2026-11-01', '2026-11-30']) on the last day.
 */
class DateOnly implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse(substr((string) $value, 0, 10));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : CarbonImmutable::parse($value)->toDateString();
    }
}
