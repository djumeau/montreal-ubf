<?php

namespace App\Support\Analytics;

use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;

/**
 * The Analytics dashboard's section and filters, read from the query string (?section=pages&range=7d&country=CA...).
 * Anything invalid falls back to its default instead of an error, so a hand-edited link still opens the page.
 */
final class AnalyticsFilters
{
    public const SECTIONS = ['overview', 'pages', 'documents', 'locations', 'technology', 'monthly', 'yearly'];
    public const SUMMARY_SECTIONS = ['monthly', 'yearly']; // From the closed months' summaries, not the detailed rows
    public const RANGES = ['month', 'today', '7d', '30d', '3m', '12m', 'custom']; // "month": this month so far (the default)
    public const GROUPINGS = ['week', 'month']; // Charts: one point per week (Sunday to Saturday, the default) or per month
    private const MAX_DAYS = 366;

    public function __construct(
        public readonly string $section,
        public readonly string $range,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?string $page = null,     // Page key, e.g. "about"
        public readonly ?string $country = null,  // e.g. "CA"
        public readonly ?int $study = null,       // Bible study id (downloads)
        public readonly ?int $document = null,    // Study attachment id (downloads)
        public readonly ?string $month = null,    // Monthly Summary: "2026-11" (null: the latest closed month)
        public readonly ?int $year = null,        // Yearly Summary: 2026 (null: this year)
        public readonly string $by = 'week',      // Charts grouped by "week" or "month"
    ) {
    }

    public function isSummary(): bool
    {
        return in_array($this->section, self::SUMMARY_SECTIONS, true);
    }

    public static function fromRequest(Request $request): self
    {
        $today = CarbonImmutable::now(config('analytics.timezone'))->startOfDay();

        $section = in_array($request->query('section'), self::SECTIONS, true) ? $request->query('section') : 'overview';
        $range = in_array($request->query('range'), self::RANGES, true) ? $request->query('range') : 'month';

        [$from, $to] = match ($range) {
            'today' => [$today, $today],
            '7d' => [$today->subDays(6), $today],
            '30d' => [$today->subDays(29), $today],
            '3m' => [$today->subMonthsNoOverflow(2)->startOfMonth(), $today],   // This month and the two before it
            '12m' => [$today->subMonthsNoOverflow(11)->startOfMonth(), $today], // This month and the eleven before it
            'custom' => self::customDates($request, $today),
            default => [$today->startOfMonth(), $today],
        };

        $page = $request->query('page');
        $country = strtoupper((string) $request->query('country'));

        return new self(
            section: $section,
            range: $range,
            from: $from,
            to: $to,
            page: is_string($page) && array_key_exists($page, config('analytics.pages')) ? $page : null,
            country: preg_match('/^[A-Z]{2}$/', $country) ? $country : null,
            study: self::positiveInt($request->query('study')),
            document: self::positiveInt($request->query('document')),
            month: is_string($month = $request->query('month')) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : null,
            year: is_string($year = $request->query('year')) && preg_match('/^\d{4}$/', $year) ? (int) $year : null,
            by: in_array($request->query('by'), self::GROUPINGS, true) ? $request->query('by') : 'week',
        );
    }

    /**
     * ?from=2026-11-01&to=2026-11-15: never in the future, "from" before "to", at most a year.
     */
    private static function customDates(Request $request, CarbonImmutable $today): array
    {
        $parse = function ($value, CarbonImmutable $default) use ($today) {
            if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || !strtotime($value)) {
                return $default;
            }

            return CarbonImmutable::parse($value, config('analytics.timezone'))->startOfDay()->min($today);
        };

        $to = $parse($request->query('to'), $today);
        $from = $parse($request->query('from'), $to->startOfMonth())->min($to);

        return [$from->max($to->subDays(self::MAX_DAYS - 1)), $to];
    }

    private static function positiveInt(mixed $value): ?int
    {
        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * Every day of the range, e.g. ['2026-11-01', '2026-11-02', ...].
     *
     * @return list<string>
     */
    public function days(): array
    {
        return array_map(fn ($day) => $day->toDateString(), CarbonPeriod::create($this->from, $this->to)->toArray());
    }

    public function dayCount(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    /**
     * Whether any filter other than the dates narrows the figures.
     */
    public function narrowed(): bool
    {
        return $this->page || $this->country || $this->study || $this->document;
    }

    /**
     * Query string for a link to the dashboard, keeping the current filters with some changed:
     * $filters->query(['section' => 'pages']).
     */
    public function query(array $changes = []): array
    {
        $query = array_merge([
            'section' => $this->section,
            'range' => $this->range,
            'from' => $this->range === 'custom' ? $this->from->toDateString() : null,
            'to' => $this->range === 'custom' ? $this->to->toDateString() : null,
            'page' => $this->page,
            'country' => $this->country,
            'study' => $this->study,
            'document' => $this->document,
            'month' => $this->month,
            'year' => $this->year,
            'by' => $this->by === 'week' ? null : $this->by, // The default is left out of links
        ], $changes);

        return array_filter($query, fn ($value) => $value !== null && $value !== '');
    }
}
