<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The site's features (config/site-features.php) and whether the Privacy Policy has caught up with them: a live feature
 * that handles personal data and went live after the policy's date needs the policy updated, unless it was reviewed since.
 * Shown on the Maintenance page and in its Word download (MaintenanceController).
 */
class SiteFeatures
{
    public const COVERED = 'covered';           // Live on or before the policy's date: the policy describes it
    public const UPDATE_NEEDED = 'update_needed';
    public const REVIEWED = 'reviewed';         // Checked after going live: nothing in the policy had to change
    public const NOT_NEEDED = 'not_needed';     // No personal data
    public const NOT_LIVE = 'not_live';         // Planned or in progress: checked when it goes live

    /**
     * Date of the current Privacy Policy, also shown at the top of the policy page.
     */
    public static function privacyPolicyUpdated(): Carbon
    {
        return Carbon::parse(config('site-features.privacy_policy_updated'))->startOfDay();
    }

    /**
     * Every feature, oldest first (planned ones last), with its text in the current language and its privacy status.
     *
     * @return Collection<int, array{key: string, name: string, description: string, area: string, status: string,
     *     live_since: ?Carbon, personal_data: bool, privacy: string}>
     */
    public static function all(): Collection
    {
        $policyDate = self::privacyPolicyUpdated();

        return collect(config('site-features.features', []))
            ->map(function (array $feature, string $key) use ($policyDate) {
                $liveSince = isset($feature['live_since']) ? Carbon::parse($feature['live_since'])->startOfDay() : null;
                $reviewed = isset($feature['privacy_reviewed']) ? Carbon::parse($feature['privacy_reviewed'])->startOfDay() : null;
                $personalData = (bool) ($feature['personal_data'] ?? false);

                $privacy = match (true) {
                    ! $personalData => self::NOT_NEEDED,
                    ($feature['status'] ?? 'live') !== 'live' || $liveSince === null => self::NOT_LIVE,
                    $liveSince->lte($policyDate) => self::COVERED,
                    $reviewed !== null && $reviewed->gte($liveSince) => self::REVIEWED,
                    default => self::UPDATE_NEEDED,
                };

                return [
                    'key' => $key,
                    'name' => __("dashboard/maintenance/features.{$key}.name"),
                    'description' => __("dashboard/maintenance/features.{$key}.description"),
                    'area' => $feature['area'] ?? 'public',
                    'status' => $feature['status'] ?? 'live',
                    'live_since' => $liveSince,
                    'personal_data' => $personalData,
                    'privacy' => $privacy,
                ];
            })
            ->sortBy(fn (array $feature) => $feature['live_since']?->format('Y-m-d') ?? '9999-99-99')
            ->values();
    }

    /**
     * The live features the Privacy Policy doesn't describe yet.
     */
    public static function needingPrivacyUpdate(): Collection
    {
        return self::all()->where('privacy', self::UPDATE_NEEDED)->values();
    }
}
