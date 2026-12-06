<?php

namespace CronRadar\Laravel;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Log;

/**
 * Decides whether schedule:run must reconcile the schedule with CronRadar, so an
 * unchanged schedule is sent at most once per interval instead of every minute.
 * Without a working cache store every run reconciles, as before.
 */
class ScheduleSyncThrottle
{
    // Far inside the server's 6-hour drift window, so a still-scheduled task is never treated as gone.
    public const INTERVAL_SECONDS = 15 * 60;

    private const CACHE_KEY = 'cronradar:laravel:schedule-sync';

    /**
     * @param array<int, array{key: string, schedule: string}> $monitors
     */
    public function shouldSync(array $monitors): bool
    {
        try {
            return $this->store()->get(self::CACHE_KEY) !== self::fingerprint($monitors);
        } catch (\Throwable $e) {
            Log::debug('CronRadar: Schedule sync cache unavailable, reconciling on every run - ' . $e->getMessage());
            return true;
        }
    }

    /**
     * @param array<int, array{key: string, schedule: string}> $monitors
     */
    public function recordSync(array $monitors): void
    {
        try {
            $this->store()->put(self::CACHE_KEY, self::fingerprint($monitors), self::INTERVAL_SECONDS);
        } catch (\Throwable $e) {
            Log::debug('CronRadar: Could not record schedule sync - ' . $e->getMessage());
        }
    }

    // Resolved per call inside the callers' try, so an app without a cache store still reconciles.
    private function store(): Repository
    {
        return app('cache')->store();
    }

    /**
     * @param array<int, array{key: string, schedule: string}> $monitors
     */
    private static function fingerprint(array $monitors): string
    {
        // The API key is part of it, so pointing the app at another CronRadar application syncs at once.
        return hash('sha256', json_encode([getenv('CRONRADAR_API_KEY') ?: '', $monitors]));
    }
}
