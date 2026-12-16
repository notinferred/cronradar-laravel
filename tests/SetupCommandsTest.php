<?php

namespace CronRadar\Laravel\Tests;

use CronRadar\CronRadar;
use CronRadar\Laravel\CronRadarServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Orchestra\Testbench\TestCase;

class SetupCommandsTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [CronRadarServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        CronRadar::configure('');
    }

    protected function tearDown(): void
    {
        CronRadar::configure(null);
        parent::tearDown();
    }

    public function testMissingKeyDoesNotClaimSuccess(): void
    {
        $this->artisan('cronradar:test')
            ->expectsOutputToContain('Connection not verified')
            ->assertExitCode(1);
        $this->artisan('cronradar:test invoices')
            ->expectsOutputToContain('Heartbeat not confirmed')
            ->assertExitCode(1);
        $this->artisan('cronradar:sync')
            ->expectsOutputToContain('Sync not confirmed')
            ->assertExitCode(1);
    }

    public function testPreviewAndListingKeepCommandArgumentsPrivate(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $schedule->command('app:backup --argument=private-value')->daily()->monitor('backup');
        $schedule->command('app:manual')->hourly()->skipMonitor();
        $this->artisan('cronradar:list')
            ->expectsOutputToContain('Discovery is automatic')
            ->doesntExpectOutputToContain('private-value')
            ->assertExitCode(0);
        $this->artisan('cronradar:sync --dry-run')
            ->expectsOutputToContain('Preview only.')
            ->expectsOutputToContain('Skipped 1')
            ->doesntExpectOutputToContain('private-value')
            ->assertExitCode(0);
    }

    public function testDuplicateKeysPreventPartialRegistryReconciliation(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $schedule->command('app:first')->daily()->monitor('duplicate');
        $schedule->command('app:second')->hourly()->monitor('duplicate');
        $this->artisan('cronradar:sync')->expectsOutputToContain('duplicate key')->assertExitCode(1);
        Log::spy();
        $schedule->applyMonitoringIfNeeded();
        Log::shouldHaveReceived('warning')->once();
        Log::shouldNotHaveReceived('info');
    }
}
