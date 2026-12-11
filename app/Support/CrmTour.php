<?php

namespace App\Support;

use App\Models\User;

/**
 * First-login CRM tour flag in users.ui_preferences (not appearance fields).
 */
final class CrmTour
{
    public const VERSION = 1;

    public const PREF_VERSION = 'crm_tour_version';

    public const PREF_SEEN_AT = 'crm_tour_seen_at';

    /**
     * @return array{version: int, seen_at: ?string}
     */
    public static function forInertiaUser(?User $user): array
    {
        $preferences = is_array($user?->ui_preferences) ? $user->ui_preferences : [];

        $seenAt = $preferences[self::PREF_SEEN_AT] ?? null;

        return [
            'version' => (int) ($preferences[self::PREF_VERSION] ?? 0),
            'seen_at' => is_string($seenAt) && $seenAt !== '' ? $seenAt : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $preferences
     * @return array<string, mixed>
     */
    public static function markSeen(array $preferences, ?\DateTimeInterface $at = null): array
    {
        $preferences[self::PREF_VERSION] = self::VERSION;
        $preferences[self::PREF_SEEN_AT] = ($at ?? now())->toIso8601String();

        return $preferences;
    }

    /**
     * @param  array<string, mixed>  $preferences
     * @return array<string, mixed>
     */
    public static function reset(array $preferences): array
    {
        unset($preferences[self::PREF_SEEN_AT]);
        $preferences[self::PREF_VERSION] = self::VERSION;

        return $preferences;
    }
}
