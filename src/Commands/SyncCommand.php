<?php

namespace CronRadar\Laravel\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use CronRadar\CronRadar;

class SyncCommand extends Command
{
    protected $signature = 'cronradar:sync {--dry-run : Preview the registry without submitting it}';
    protected $description = 'Reconcile scheduled tasks with CronRadar (run on deploy for immediate coverage; schedule:run also reconciles every minute)';

    public function handle(): int
    {
        $schedule = $this->laravel->make(Schedule::class);
        $events = $schedule->events();

        $monitors = [];
        $skippedCount = 0;
        $seen = [];

        $this->info('Reviewing scheduled tasks...');
        $this->newLine();

        foreach ($events as $event) {
            // Skip if explicitly marked to skip
            if ($event->shouldSkipMonitor()) {
                $skippedCount++;
                continue;
            }

            $monitorKey = $event->detectMonitorKey();
            $scheduleExpression = $event->expression;

            if (trim($monitorKey) === '' || empty($scheduleExpression) ||
                !\CronRadar\Constants::isValidMonitorKey($monitorKey) || isset($seen[$monitorKey])) {
                $this->error('A scheduled task has a missing or duplicate key, an invalid key or no schedule. Set a unique ->monitor() key. No changes sent.');
                return self::FAILURE;
            }

            $seen[$monitorKey] = true;
            $monitors[] = [
                'key' => $monitorKey,
                'schedule' => $scheduleExpression,
            ];
            $this->line("  • {$monitorKey} ({$scheduleExpression})");
        }

        $this->newLine();
        if ($this->option('dry-run')) {
            $this->info('Preview only. No changes sent.');
        } elseif (!CronRadar::syncMonitors($monitors, 'laravel', '0.1.4')) {
            $this->error('Sync not confirmed. Run php artisan cronradar:test and review the schedule.');
            return self::FAILURE;
        } else {
            $this->info('Sync accepted for ' . count($monitors) . ' monitors. Verify coverage in the dashboard.');
        }

        if ($skippedCount > 0) {
            $this->line("Skipped {$skippedCount} tasks with ->skipMonitor()");
        }

        return 0;
    }
}
