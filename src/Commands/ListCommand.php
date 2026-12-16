<?php

namespace CronRadar\Laravel\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;

class ListCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cronradar:list';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'List all scheduled tasks that can be monitored';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $schedule = $this->laravel->make(Schedule::class);
        $events = $schedule->events();

        if (empty($events)) {
            $this->warn('No scheduled tasks found.');
            return 0;
        }

        $this->info("Found " . count($events) . " scheduled tasks:\n");

        $rows = [];
        foreach ($events as $event) {
            // Use the same detectMonitorKey() logic from the macro
            $monitorKey = $event->detectMonitorKey();

            $expression = $event->expression;

            $rows[] = [
                $monitorKey,
                $event->shouldSkipMonitor() ? 'Skipped' : 'Included',
                $expression,
            ];
        }

        $this->table(['Monitor key', 'Discovery', 'Schedule'], $rows);

        $this->newLine();
        $this->line('Discovery is automatic. Use ->skipMonitor() to exclude a task.');
        $this->line('Run php artisan cronradar:test to verify the reporting connection.');

        return 0;
    }
}
