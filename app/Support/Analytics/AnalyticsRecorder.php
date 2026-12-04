<?php

namespace App\Support\Analytics;

use App\Models\AnalyticsDocumentEvent;
use App\Models\AnalyticsPageView;
use App\Models\BibleStudy;
use App\Models\StudyAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Writes the analytics rows. Never throws: a failure is reported to the log and the visitor sees nothing of it.
 */
class AnalyticsRecorder
{
    public function __construct(
        private readonly TrackingEligibility $eligibility,
        private readonly VisitorKey $visitorKey,
        private readonly LocationResolver $locations,
    ) {
    }

    /**
     * A page view, step 1, when a public page is sent: if the request and page count (see TrackingEligibility), the
     * token the page sends back once it has been seen (TrackPageView adds the script that does it). Nothing is written yet.
     * The token is encrypted with the app key, so it can't be read or made up, and holds the page, where the visitor came
     * from (the signal's own referrer would be the page itself), the day's visitor key and when the page was sent.
     */
    public function pendingView(Request $request, Response $response): ?string
    {
        try {
            if (!$this->eligibility->visitor($request) || !$page = $this->eligibility->page($request, $response)) {
                return null;
            }

            return Crypt::encryptString(json_encode([
                'page_key' => $page['key'],
                'route_name' => $page['route'],
                'path' => self::path($request),
                'subject_id' => $page['subject_id'],
                'locale' => app()->getLocale(),
                'referrer_domain' => self::referrerDomain($request),
                'visitor_key' => $this->visitorKey->for($request),
                'sent_at' => now()->getTimestamp(),
            ]));
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * A page view, step 2, when the page's signal arrives: counted if the token is genuine, comes from the visitor the
     * page was sent to, at least config('analytics.confirm_seconds') and at most config('analytics.confirm_within_minutes')
     * after the page was sent, hasn't been used yet, and the signal itself passes TrackingEligibility::person().
     */
    public function confirmView(Request $request, string $token): bool
    {
        try {
            $view = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return false; // Not a token from this site: ignored without a log entry
        }

        try {
            $age = now()->getTimestamp() - (int) ($view['sent_at'] ?? 0);

            if ($age < config('analytics.confirm_seconds')
                || $age > config('analytics.confirm_within_minutes') * 60
                || !$this->eligibility->person($request)
                || !hash_equals((string) ($view['visitor_key'] ?? ''), $this->visitorKey->for($request))
                || !Cache::add('analytics:view:' . hash('sha256', $token), true, now()->addMinutes(config('analytics.confirm_within_minutes') + 5))) {
                return false;
            }

            AnalyticsPageView::create([
                'page_key' => $view['page_key'],
                'route_name' => $view['route_name'],
                'path' => $view['path'],
                'subject_id' => $view['subject_id'],
                'locale' => $view['locale'],
                'referrer_domain' => $view['referrer_domain'],
            ] + $this->visitorDetails($request));

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /**
     * Count a Bible study document download (a PDF opened in a tab or a DOCX saved) once its access check passed and
     * its file was found. Returns whether it counts, for the attachment's "views" counter.
     *
     * Not counted: Admin / Elder, bots, scripts without a browser's headers, data centres, prefetches, HEAD requests,
     * partial requests that don't start at the beginning of the file (PDF viewers fetching the rest), visitors without
     * a counted page view that day (config('analytics.downloads_need_page_view')), and the same visitor getting the same
     * file again within config('analytics.dedup_minutes') (refreshes, retries). The analytics row is also left out when
     * analytics is off or the browser sends Global Privacy Control; the "views" counter, which holds no personal data,
     * still counts (without the page view check: there are no page views to look at).
     */
    public function documentDownload(Request $request, StudyAttachment $attachment): bool
    {
        try {
            if (!$request->isMethod('GET')
                || $this->eligibility->isPrefetch($request)
                || $this->eligibility->isBot($request->userAgent())
                || $this->eligibility->lacksBrowserHeaders($request)
                || $this->eligibility->fromHosting($request)
                || $this->eligibility->isStaff($request->user())
                || !self::startsAtBeginning($request)) {
                return false;
            }

            $recorded = config('analytics.enabled') && !$this->eligibility->optedOut($request);

            // Checked before isRepeat, so a file fetched before any page was seen doesn't hold back the next try
            if (($recorded && config('analytics.downloads_need_page_view') && !$this->hasSeenAPage($request))
                || $this->isRepeat($request, $attachment)) {
                return false;
            }

            if ($recorded) {
                $study = $attachment->bibleStudy;

                AnalyticsDocumentEvent::create([
                    'event_type' => AnalyticsDocumentEvent::DOWNLOAD,
                    'study_attachment_id' => $attachment->id,
                    'bible_study_id' => $study?->id,
                    'document_name' => mb_substr($attachment->name_with_extension, 0, 191),
                    'document_locale' => $attachment->locale,
                    'document_type' => $attachment->type,
                    'document_format' => $attachment->extension,
                    'study_label' => $study ? self::studyLabel($study) : null,
                    'viewer_role' => $request->user()?->role?->value,
                ] + $this->visitorDetails($request));
            }

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return true; // The download went ahead: the "views" counter counts it as before
        }
    }

    /**
     * Whether this visitor had a counted (confirmed) page view today. The visitor key changes every day, so the key
     * alone means "today"; the date is there for the table's occurred_on index.
     */
    private function hasSeenAPage(Request $request): bool
    {
        $now = now()->setTimezone(config('analytics.timezone'));

        return AnalyticsPageView::where('occurred_on', $now->toDateString())
            ->where('visitor_key', $this->visitorKey->for($request))
            ->exists();
    }

    /**
     * Whether this visitor already got this file within the last config('analytics.dedup_minutes') minutes;
     * if not, remembers that they just did. Keyed by a hash of the day's visitor key, not by the visitor.
     */
    private function isRepeat(Request $request, StudyAttachment $attachment): bool
    {
        $key = 'analytics:download:' . hash('sha256', $this->visitorKey->for($request) . '|' . $attachment->id);

        return !Cache::store(config('analytics.cache_store'))
            ->add($key, true, now()->addMinutes(config('analytics.dedup_minutes')));
    }

    /**
     * No Range header, or one asking from the first byte ("bytes=0-"): the start of a download, not a later piece of it.
     */
    private static function startsAtBeginning(Request $request): bool
    {
        $range = $request->headers->get('Range');

        return $range === null || preg_match('/^bytes=0-/i', trim($range)) === 1;
    }

    /**
     * Short label kept with the download in case the study is deleted later, e.g. "Jn 1:1-18" (English abbreviation).
     */
    public static function studyLabel(BibleStudy $study): ?string
    {
        $label = trim(($study->book?->abbreviation_en ?? '') . ' ' . ($study->bible_passage ?? ''));

        return $label !== '' ? mb_substr($label, 0, 191) : null;
    }

    /**
     * What every analytics row says about the visit: when (Montreal date), who (the day's visitor key, signed in or not),
     * from where (other site, approximate place) and with what (browser, system, device). No IP address.
     */
    public function visitorDetails(Request $request): array
    {
        $now = now();

        return [
            'occurred_at' => $now,
            'occurred_on' => $now->copy()->setTimezone(config('analytics.timezone'))->toDateString(),
            'visitor_key' => $this->visitorKey->for($request),
            'referrer_domain' => self::referrerDomain($request),
            'is_authenticated' => $request->user() !== null,
            'location_id' => $this->locations->idFor(ClientIp::of($request)),
        ] + UserAgentParser::parse($request->userAgent());
    }

    /**
     * Path without its query string, so search terms, campaign tags or anything personal in a link isn't kept:
     * "/etudes-bibliques/12?utm_source=x" -> "/etudes-bibliques/12".
     */
    public static function path(Request $request): string
    {
        return mb_substr('/' . ltrim($request->path(), '/'), 0, 255);
    }

    /**
     * Only the domain of the page the visitor came from, and only when it is another site: "https://www.google.com/search?q=..."
     * -> "www.google.com". Links within the site, and visits without a referrer (typed, bookmarked), give null.
     */
    public static function referrerDomain(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            return null;
        }

        $host = strtolower($host);

        return $host === strtolower($request->getHost()) ? null : mb_substr($host, 0, 191);
    }
}
