<?php

namespace CronRadar\Laravel\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use CronRadar\CronRadar;
use CronRadar\Laravel\ScheduleSyncThrottle;

class SyncCommand extends Command
{
    protected $signature = 'cronradar:sync';
    protected $description = 'Reconcile scheduled tasks with CronRadar (run on deploy for immediate coverage; schedule:run also reconciles when the schedule changes and every 15 minutes)';

    public function handle(): int
    {
        $schedule = $this->laravel->make(Schedule::class);
        $events = $schedule->events();

        $monitors = [];
        $skippedCount = 0;
        $dropped = 0;

        $this->info('Reconciling scheduled tasks with CronRadar...');
        $this->newLine();

        foreach ($events as $event) {
            // Skip if explicitly marked to skip
            if ($event->shouldSkipMonitor()) {
                $skippedCount++;
                continue;
            }

            $monitorKey = $event->detectMonitorKey();
            $scheduleExpression = $event->expression;

            if (empty($monitorKey) || empty($scheduleExpression)) {
                $dropped++;
                continue;
            }

            $monitors[] = [
                'key' => $monitorKey,
                'schedule' => $scheduleExpression,
            ];
            $this->line("  • {$monitorKey} ({$scheduleExpression})");
        }

        if ($dropped > 0) {
            // A reconcile pauses every task it does not name, so an incomplete set would pause the dropped tasks.
            $this->error("Reconciliation skipped: {$dropped} scheduled task(s) have no monitor key or cron expression. Fix them or mark them ->skipMonitor(); no existing monitors were paused.");
            return 0;
        }

        // Reconcile the complete set in a single request
        CronRadar::syncMonitors($monitors, 'laravel');
        $this->laravel->make(ScheduleSyncThrottle::class)->recordSync($monitors);

        $this->newLine();
        $this->info("Reconciled " . count($monitors) . " monitors");

        if ($skippedCount > 0) {
            $this->line("Skipped {$skippedCount} tasks with ->skipMonitor()");
        }

        return 0;
    }
}
