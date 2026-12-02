<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsMonth;
use App\Support\Analytics\AnalyticsFilters;
use App\Support\Analytics\AnalyticsReport;
use App\Support\Analytics\SummaryReport;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    // @desc Show the Analytics dashboard: overview, pages, documents, locations, devices & browsers, monthly and yearly summaries
    // @route GET /analytics (fr_CA: /analytique) ?section=&range=&from=&to=&page=&country=&study=&document=&month=&year=
    public function index(Request $request): View
    {
        // Double layer check at the controller endpoint (the route also needs the "view-analytics" ability)
        abort_unless($request->user()->can('view-analytics'), 403, __('home/index.unauthorized'));

        $user = $request->user();
        $filters = AnalyticsFilters::fromRequest($request);
        $report = new AnalyticsReport($filters);

        return view('pages.dashboards.analytics', compact('user', 'filters', 'report') + $this->summary($filters));
    }

    // @desc Download the figures of the section shown as a CSV file (totals only: no visitor keys, no IP addresses)
    // @route GET /analytics/export (fr_CA: /analytique/exporter), same query string as the page
    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('view-analytics'), 403, __('home/index.unauthorized'));

        $filters = AnalyticsFilters::fromRequest($request);
        $report = new AnalyticsReport($filters);
        $summary = $this->summary($filters);
        $text = fn (string $key) => __('dashboard/analytics/index.' . $key);

        [$name, $header, $rows] = match ($filters->section) {
            // Per week or per month like the charts. The first column is the period's first day ("2026-11-29", a Sunday)
            // or its month ("2026-11"), which spreadsheets sort and read as dates, unlike "Week of Nov 29"
            'overview' => [$filters->by === 'week' ? 'weekly' : 'monthly', [$text('groupings.' . $filters->by), $text('page_views'), $text('visitors'), $text('downloads')], (function () use ($report, $filters) {
                $series = $report->series();

                return collect($series['periods'])->map(fn ($start, $index) => [
                    $filters->by === 'week' ? $start : substr($start, 0, 7),
                    $series['page_views'][$index],
                    $series['visitors'][$index],
                    $series['downloads'][$index],
                ]);
            })()],
            'pages' => ['pages', [$text('page'), $text('page_views'), $text('visitors')],
                $report->topPages(1000)->map(fn ($row) => [$row['label'], $row['total'], $row['visitors']])],
            'documents' => ['documents', [$text('column_document'), $text('column_study'), $text('column_type'), $text('column_language'), $text('column_format'), $text('column_downloads'), $text('column_visitors')],
                $report->topDocuments(1000)->map(fn ($row) => [$row['label'], $row['study'], $row['type'], $row['locale'], $row['format'], $row['total'], $row['visitors']])],
            'locations' => ['locations', [$text('level'), $text('place'), $text('page_views')], collect(['country', 'region', 'city'])->flatMap(
                fn ($level) => $report->locations($level)['rows']->map(fn ($row) => [$text('levels.' . $level), $row['label'], $row['total']])
            )],
            'technology' => ['devices', [$text('kind'), $text('value'), $text('page_views')], collect(['device_type' => 'devices_title', 'browser' => 'browsers', 'os' => 'systems'])->flatMap(
                fn ($title, $column) => $report->technology($column)->map(fn ($row) => [$text($title), $row['label'], $row['total']])
            )],
            'monthly' => ['month-' . $summary['summaryMonth'], [$text('category'), $text('value'), $text('total'), $text('visitors')], $this->summaryRows($summary['summary'])],
            'yearly' => ['year-' . $summary['summaryYear'], [$text('month'), $text('page_views'), $text('visitors'), $text('downloads')], (function () use ($summary) {
                $monthly = $summary['summary']->monthly($summary['summaryYear']);

                return collect($monthly['months'])->map(fn ($month, $index) => [$month, $monthly['page_views'][$index], $monthly['visitor_days'][$index], $monthly['downloads'][$index]]);
            })()],
        };

        $period = $filters->isSummary() ? '' : '_' . $filters->from->toDateString() . '_' . $filters->to->toDateString();
        $filename = "analytics_{$name}{$period}.csv";

        // Who exported what, for the record (exports are limited to Admin / Elder like the page)
        Log::info('Analytics: CSV export', ['user_id' => $request->user()->id, 'file' => $filename, 'filters' => $filters->query()]);

        // French spreadsheets on Windows expect ";" between columns; a BOM lets Excel read the accents
        $separator = app()->getLocale() === 'fr_CA' ? ';' : ',';

        return response()->streamDownload(function () use ($header, $rows, $separator) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, $separator, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, $row, $separator, escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The Monthly / Yearly Summary shown: the month or year asked for, else the latest closed one;
     * with the months and years that have a summary, for the selects.
     */
    private function summary(AnalyticsFilters $filters): array
    {
        $closedMonths = AnalyticsMonth::orderByDesc('month')->pluck('month')->map(fn ($month) => $month->format('Y-m'));
        $years = $closedMonths->map(fn ($month) => (int) substr($month, 0, 4))->unique()->values();

        $summaryMonth = $filters->month ?? $closedMonths->first();
        $summaryYear = $filters->year ?? $years->first() ?? (int) now(config('analytics.timezone'))->year;

        $summary = match ($filters->section) {
            'monthly' => SummaryReport::forMonth($summaryMonth),
            'yearly' => SummaryReport::forYear($summaryYear),
            default => null,
        };

        return compact('summary', 'summaryMonth', 'summaryYear', 'closedMonths', 'years');
    }

    /**
     * Every breakdown of a summary, one line each: category, value, total, visitors.
     */
    private function summaryRows(SummaryReport $summary): Collection
    {
        if ($summary->isEmpty()) {
            return collect();
        }

        return collect(self::SUMMARY_DIMENSIONS)->flatMap(fn ($title, $dimension) => $summary->rows($dimension)->map(
            fn ($row) => [__('dashboard/analytics/index.' . $title), $row['label'], $row['total'], $row['visitors'] ?: '']
        ));
    }

    // Summary breakdowns in the order they are shown and exported => their heading
    public const SUMMARY_DIMENSIONS = [
        'page' => 'top_pages',
        'referrer' => 'referrers',
        'locale' => 'languages_title',
        'country' => 'by_country',
        'region' => 'by_region',
        'city' => 'by_city',
        'device' => 'devices_title',
        'browser' => 'browsers',
        'os' => 'systems',
        'document' => 'top_documents',
        'study' => 'top_studies',
        'download_country' => 'downloads_by_country',
        'download_format' => 'by_format',
        'download_type' => 'by_type',
        'download_locale' => 'by_language',
        'download_audience' => 'by_audience',
    ];
}
