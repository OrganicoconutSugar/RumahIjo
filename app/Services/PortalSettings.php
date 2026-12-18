<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PortalSettings
{
    public const REMINDER_CONFIG_KEY = 'billing_reminders';

    public const HEARTBEAT_KEY = 'scheduler_last_seen_at';

    public const TASK_RUNS_KEY = 'scheduler_task_runs';

    /**
     * @return array{
     *     reminder_enabled: bool,
     *     owner_digest_enabled: bool,
     *     reminder_time: string,
     *     reminder_days_before: list<int>,
     *     overdue_reminder_days: list<int>
     * }
     */
    public static function reminderConfig(): array
    {
        $defaults = [
            'reminder_enabled' => true,
            'owner_digest_enabled' => true,
            'reminder_time' => '08:00',
            'reminder_days_before' => self::normalizeDays((array) config('portal.reminder_days_before', [5, 3, 1, 0]), 0, 30, true),
            'overdue_reminder_days' => self::normalizeDays((array) config('portal.overdue_reminder_days', [1, 3, 7]), 1, 60, false),
        ];

        $stored = self::getJson(self::REMINDER_CONFIG_KEY);
        if (! is_array($stored)) {
            return $defaults;
        }

        $time = is_string($stored['reminder_time'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $stored['reminder_time'])
            ? $stored['reminder_time']
            : $defaults['reminder_time'];

        return [
            'reminder_enabled' => array_key_exists('reminder_enabled', $stored) ? (bool) $stored['reminder_enabled'] : $defaults['reminder_enabled'],
            'owner_digest_enabled' => array_key_exists('owner_digest_enabled', $stored) ? (bool) $stored['owner_digest_enabled'] : $defaults['owner_digest_enabled'],
            'reminder_time' => $time,
            'reminder_days_before' => array_key_exists('reminder_days_before', $stored) && is_array($stored['reminder_days_before'])
                ? self::normalizeDays($stored['reminder_days_before'], 0, 30, true)
                : $defaults['reminder_days_before'],
            'overdue_reminder_days' => array_key_exists('overdue_reminder_days', $stored) && is_array($stored['overdue_reminder_days'])
                ? self::normalizeDays($stored['overdue_reminder_days'], 1, 60, false)
                : $defaults['overdue_reminder_days'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *     reminder_enabled: bool,
     *     owner_digest_enabled: bool,
     *     reminder_time: string,
     *     reminder_days_before: list<int>,
     *     overdue_reminder_days: list<int>
     * }
     */
    public static function saveReminderConfig(array $input): array
    {
        $current = self::reminderConfig();
        $time = is_string($input['reminder_time'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $input['reminder_time'])
            ? $input['reminder_time']
            : $current['reminder_time'];

        $normalized = [
            'reminder_enabled' => array_key_exists('reminder_enabled', $input) ? (bool) $input['reminder_enabled'] : $current['reminder_enabled'],
            'owner_digest_enabled' => array_key_exists('owner_digest_enabled', $input) ? (bool) $input['owner_digest_enabled'] : $current['owner_digest_enabled'],
            'reminder_time' => $time,
            'reminder_days_before' => array_key_exists('reminder_days_before', $input) && is_array($input['reminder_days_before'])
                ? self::normalizeDays($input['reminder_days_before'], 0, 30, true)
                : $current['reminder_days_before'],
            'overdue_reminder_days' => array_key_exists('overdue_reminder_days', $input) && is_array($input['overdue_reminder_days'])
                ? self::normalizeDays($input['overdue_reminder_days'], 1, 60, false)
                : $current['overdue_reminder_days'],
        ];

        self::putJson(self::REMINDER_CONFIG_KEY, $normalized);

        return $normalized;
    }

    public static function ownerDigestTime(?string $reminderTime = null): string
    {
        $base = $reminderTime ?? self::reminderConfig()['reminder_time'];
        [$hour, $minute] = array_map('intval', explode(':', $base));
        $totalMinutes = min(23 * 60 + 59, ($hour * 60) + $minute + 5);

        return sprintf('%02d:%02d', intdiv($totalMinutes, 60), $totalMinutes % 60);
    }

    public static function recordHeartbeat(): void
    {
        self::putScalar(self::HEARTBEAT_KEY, now()->toIso8601String());
    }

    public static function recordTaskRun(string $task, string $summary): void
    {
        $runs = self::getJson(self::TASK_RUNS_KEY);
        if (! is_array($runs)) {
            $runs = [];
        }

        $runs[$task] = [
            'ran_at' => now()->toIso8601String(),
            'summary' => $summary,
        ];

        self::putJson(self::TASK_RUNS_KEY, $runs);
    }

    /**
     * @return array{
     *     active: bool,
     *     last_seen_at: ?string,
     *     runs: array<string, array{ran_at: string, summary: string}>,
     *     schedule_times: array{mark_overdue: string, generate: string, remind: string, owner_digest: string}
     * }
     */
    public static function schedulerStatus(): array
    {
        $config = self::reminderConfig();
        $lastSeen = self::getScalar(self::HEARTBEAT_KEY);
        $active = false;

        if ($lastSeen !== null) {
            try {
                $active = Carbon::parse($lastSeen)->greaterThanOrEqualTo(now()->subMinutes(5));
            } catch (Throwable) {
                $active = false;
            }
        }

        $runs = self::getJson(self::TASK_RUNS_KEY);

        return [
            'active' => $active,
            'last_seen_at' => $lastSeen,
            'runs' => is_array($runs) ? $runs : [],
            'schedule_times' => [
                'mark_overdue' => '00:10',
                'generate' => '06:00',
                'remind' => $config['reminder_time'],
                'owner_digest' => self::ownerDigestTime($config['reminder_time']),
            ],
        ];
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<int>
     */
    private static function normalizeDays(array $values, int $min, int $max, bool $descending): array
    {
        $days = array_values(array_unique(array_filter(
            array_map('intval', $values),
            fn (int $day): bool => $day >= $min && $day <= $max
        )));

        if ($descending) {
            rsort($days);
        } else {
            sort($days);
        }

        return $days;
    }

    private static function tableReady(): bool
    {
        try {
            return Schema::hasTable('portal_settings');
        } catch (Throwable) {
            return false;
        }
    }

    private static function getScalar(string $key): ?string
    {
        if (! self::tableReady()) {
            return null;
        }

        try {
            $value = DB::table('portal_settings')->where('key', $key)->value('value');

            return is_string($value) && $value !== '' ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function getJson(string $key): mixed
    {
        $raw = self::getScalar($key);
        if ($raw === null) {
            return null;
        }

        return json_decode($raw, true);
    }

    private static function putScalar(string $key, string $value): void
    {
        if (! self::tableReady()) {
            return;
        }

        DB::table('portal_settings')->upsert(
            [['key' => $key, 'value' => $value, 'updated_at' => now()]],
            ['key'],
            ['value', 'updated_at']
        );
    }

    /** @param array<mixed> $value */
    private static function putJson(string $key, array $value): void
    {
        self::putScalar($key, json_encode($value, JSON_UNESCAPED_UNICODE) ?: '{}');
    }
}
