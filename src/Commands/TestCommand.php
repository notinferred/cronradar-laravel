<?php

namespace CronRadar\Laravel\Commands;

use CronRadar\CronRadar;
use Illuminate\Console\Command;

class TestCommand extends Command
{
    protected $signature = 'cronradar:test {monitor-key? : Optional existing monitor to send a real heartbeat to}';
    protected $description = 'Check the reporting connection without changing a monitor, or send one specified heartbeat';

    public function handle(): int
    {
        $key = $this->argument('monitor-key');
        if ($key === null) {
            if (!CronRadar::checkConnection()) {
                $this->error('Connection not verified. Check CRONRADAR_API_KEY and outbound HTTPS to cron.life.');
                return self::FAILURE;
            }
            $this->info('Connected. No heartbeat was sent. Run php artisan cronradar:list to review your schedule.');
            return self::SUCCESS;
        }

        if (!CronRadar::heartbeat($key)) {
            $this->error('Heartbeat not confirmed. Check the monitor key, connection and plan capacity.');
            return self::FAILURE;
        }
        $this->info('Heartbeat confirmed. Check the recorded time in your application.');
        return self::SUCCESS;
    }
}
