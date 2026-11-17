<?php

namespace CronRadar\Laravel\Tests;

use CronRadar\Laravel\CronRadarServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Orchestra\Testbench\TestCase;

/**
 * Each run of a monitored task reports one start and one completion, however monitoring was attached.
 */
class MonitorReportingTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [CronRadarServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        // No API key: the base SDK returns before any HTTP request, and the macros still log each report.
        putenv('CRONRADAR_API_KEY');
    }

    public function testExplicitMonitorUnderMonitorAllReportsEachRunOnce(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $schedule->monitorAll();
        $event = $schedule->call(function () {
        })->everyMinute()->monitor('nightly-report');
        $schedule->applyMonitoringIfNeeded();

        Log::spy();
        $event->run($this->app);

        $this->assertTrue($event->isMonitored());
        Log::shouldHaveReceived('info')->with("CronRadar: Started job 'nightly-report'")->once();
        Log::shouldHaveReceived('info')->with("CronRadar: Completed job 'nightly-report'")->once();
    }

    public function testRepeatedMonitorCallsReportEachRunOnceUnderTheLastKey(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->call(function () {
        })->everyMinute()->monitor()->monitor('renamed-report');

        Log::spy();
        $event->run($this->app);

        Log::shouldHaveReceived('info')->with("CronRadar: Started job 'renamed-report'")->once();
        Log::shouldHaveReceived('info')->with("CronRadar: Completed job 'renamed-report'")->once();
    }

    public function testMonitorAllAloneReportsEachRunOnce(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->call(function () {
        })->everyMinute()->description('Cleanup');
        $schedule->applyMonitoringIfNeeded();

        Log::spy();
        $event->run($this->app);

        Log::shouldHaveReceived('info')->with("CronRadar: Started job 'cleanup'")->once();
        Log::shouldHaveReceived('info')->with("CronRadar: Completed job 'cleanup'")->once();
    }
}
