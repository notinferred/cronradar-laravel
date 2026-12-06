<?php

namespace CronRadar\Laravel\Tests;

use CronRadar\Laravel\CronRadarServiceProvider;
use CronRadar\Laravel\ScheduleSyncThrottle;
use Orchestra\Testbench\TestCase;

class ScheduleSyncThrottleTest extends TestCase
{
    private const MONITORS = [['key' => 'send-report', 'schedule' => '0 9 * * *']];

    protected function getPackageProviders($app)
    {
        return [CronRadarServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
    }

    protected function setUp(): void
    {
        parent::setUp();
        putenv('CRONRADAR_API_KEY=test-api-key-123');
    }

    protected function tearDown(): void
    {
        putenv('CRONRADAR_API_KEY');
        parent::tearDown();
    }

    public function testFirstRunSyncs(): void
    {
        $this->assertTrue((new ScheduleSyncThrottle())->shouldSync(self::MONITORS));
    }

    public function testUnchangedScheduleIsNotSyncedAgainWithinTheInterval(): void
    {
        $throttle = new ScheduleSyncThrottle();
        $throttle->recordSync(self::MONITORS);

        $this->assertFalse($throttle->shouldSync(self::MONITORS));
    }

    public function testUnchangedScheduleIsSyncedAgainAfterTheInterval(): void
    {
        $throttle = new ScheduleSyncThrottle();
        $throttle->recordSync(self::MONITORS);

        $this->travel(ScheduleSyncThrottle::INTERVAL_SECONDS + 1)->seconds();

        $this->assertTrue($throttle->shouldSync(self::MONITORS));
    }

    public function testChangedScheduleSyncsAtOnce(): void
    {
        $throttle = new ScheduleSyncThrottle();
        $throttle->recordSync(self::MONITORS);

        $this->assertTrue($throttle->shouldSync([['key' => 'send-report', 'schedule' => '0 8 * * *']]));
        $this->assertTrue($throttle->shouldSync([]));
    }

    public function testChangedApiKeySyncsAtOnce(): void
    {
        $throttle = new ScheduleSyncThrottle();
        $throttle->recordSync(self::MONITORS);

        putenv('CRONRADAR_API_KEY=other-application-key');

        $this->assertTrue($throttle->shouldSync(self::MONITORS));
    }

    public function testMissingCacheStoreFallsBackToSyncingEveryRun(): void
    {
        $this->app['config']->set('cache.default', 'missing-store');
        $throttle = new ScheduleSyncThrottle();
        $throttle->recordSync(self::MONITORS);

        $this->assertTrue($throttle->shouldSync(self::MONITORS));
    }
}
