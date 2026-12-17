<?php

namespace App\Support\GoogleCalendar;

use App\Models\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Reads the ministry's Google Calendar (read only) as a service account the calendar is shared with. Its JSON key stays on
 * the private disk (GOOGLE_CALENDAR_CREDENTIALS in .env, see docs/Features - Import Next Week's calendar events.md).
 */
class GoogleCalendarClient
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const SCOPE = 'https://www.googleapis.com/auth/calendar.events.readonly';

    private const TIMEOUT = 10; // Seconds, for each of the two requests

    private const CACHE_MINUTES = 10; // Adding several events in a row asks Google once

    /**
     * Google's entries of the week starting on $start (a Sunday), repeating ones as one entry per date.
     *
     * @param  bool  $refresh  Ask Google again instead of using the answer kept from the last minutes
     * @return list<array<string, mixed>>
     *
     * @throws GoogleCalendarException
     */
    public function week(Carbon $start, bool $refresh = false): array
    {
        $calendarId = config('services.google_calendar.id');
        $key = $this->key();

        if (!$calendarId || !$key) {
            throw new GoogleCalendarException('GOOGLE_CALENDAR_ID or the service account key is missing.', notConfigured: true);
        }

        $cacheKey = 'google-calendar:' . md5($calendarId) . ':' . $start->toDateString();

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addMinutes(self::CACHE_MINUTES), fn () => $this->fetch($calendarId, $key, $start));
    }

    private function fetch(string $calendarId, array $key, Carbon $start): array
    {
        // Midnight to midnight, Montreal time
        $from = Carbon::parse($start->toDateString(), Event::LOCAL_TIMEZONE);

        try {
            $items = Http::withToken($this->accessToken($key))->acceptJson()->timeout(self::TIMEOUT)
                ->get('https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode($calendarId) . '/events', [
                    'timeMin' => $from->toRfc3339String(),
                    'timeMax' => $from->copy()->addWeek()->toRfc3339String(),
                    'singleEvents' => 'true', // Repeating entries: one per date
                    'orderBy' => 'startTime',
                    'timeZone' => Event::LOCAL_TIMEZONE,
                    'maxResults' => 250,
                ])->throw()->json('items') ?? [];
        } catch (Throwable $e) {
            throw new GoogleCalendarException('Google Calendar could not be read: ' . $e->getMessage(), previous: $e);
        }

        return array_values(array_filter($items, fn (array $item) => isset($item['id'], $item['start'], $item['end'])
            && ($item['status'] ?? null) !== 'cancelled'));
    }

    /**
     * Signs in as the service account: a short-lived statement signed with its private key, exchanged for an access token
     * (https://developers.google.com/identity/protocols/oauth2/service-account#httprest).
     */
    private function accessToken(array $key): string
    {
        $encode = fn (string $text) => rtrim(strtr(base64_encode($text), '+/', '-_'), '=');

        $statement = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $encode(json_encode([
            'iss' => $key['client_email'],
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => time(),
            'exp' => time() + 300,
        ]));

        $signature = '';
        if (!openssl_sign($statement, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new GoogleCalendarException('The private key of the service account cannot be used.');
        }

        return (string) Http::asForm()->acceptJson()->timeout(self::TIMEOUT)->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $statement . '.' . $encode($signature),
        ])->throw()->json('access_token');
    }

    /**
     * The service account's JSON key, null when the file is missing or isn't one.
     */
    private function key(): ?array
    {
        $path = config('services.google_calendar.credentials');
        $key = $path && Storage::disk('local')->exists($path) ? json_decode(Storage::disk('local')->get($path), true) : null;

        return isset($key['client_email'], $key['private_key']) ? $key : null;
    }
}
