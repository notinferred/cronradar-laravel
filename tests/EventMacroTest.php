<?php

namespace CronRadar\Laravel\Tests;

use CronRadar\Laravel\CronRadarServiceProvider;
use Orchestra\Testbench\TestCase;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Tests for Event macros
 */
class EventMacroTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [CronRadarServiceProvider::class];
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

    /**
     * Test skipMonitor macro sets property
     */
    public function testSkipMonitorMacroSetsProperty(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $event->skipMonitor();

        $this->assertTrue($event->shouldSkipMonitor());
    }

    /**
     * Test shouldSkipMonitor returns false by default
     */
    public function testShouldSkipMonitorReturnsFalseByDefault(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $this->assertFalse($event->shouldSkipMonitor());
    }

    /**
     * Test isMonitored returns false by default
     */
    public function testIsMonitoredReturnsFalseByDefault(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $this->assertFalse($event->isMonitored());
    }

    /**
     * Test normalizeKey converts to lowercase
     */
    public function testNormalizeKeyConvertsToLowercase(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $result = $event->normalizeKey('MyTask');

        $this->assertEquals('mytask', $result);
    }

    /**
     * Test normalizeKey replaces special chars with hyphens
     */
    public function testNormalizeKeyReplacesSpecialChars(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $result = $event->normalizeKey('my_task@name');

        $this->assertEquals('my-task-name', $result);
    }

    /**
     * Test normalizeKey removes leading/trailing hyphens
     */
    public function testNormalizeKeyRemovesLeadingTrailingHyphens(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $result = $event->normalizeKey('--my-task--');

        $this->assertEquals('my-task', $result);
    }

    /**
     * normalizeKey shortens a key over 100 characters exactly as docs/SDK_SPECIFICATION.md "Monitor Keys" specifies.
     */
    public function testNormalizeKeyMatchesSharedShorteningVector(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $result = $event->normalizeKey(str_repeat('abcdef-', 15) . 'end');

        $this->assertSame(str_repeat('abcdef-', 12) . 'abcdef-4f91bd6e', $result);
        $this->assertSame(99, strlen($result));
    }

    /**
     * normalizeKey keeps the first 91 characters and a hash suffix, and leaves a 100-character key unchanged.
     */
    public function testNormalizeKeyShortensOnlyOverTheLimit(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $this->assertSame(
            'nightly-' . str_repeat('x', 83) . '-89d49067',
            $event->normalizeKey('Nightly ' . str_repeat('x', 95))
        );
        $this->assertSame(str_repeat('k', 100), $event->normalizeKey(str_repeat('k', 100)));
    }

    /**
     * Test extractCommandName extracts from artisan command
     */
    public function testExtractCommandNameFromArtisanCommand(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $result = $event->extractCommandName('php artisan queue:work --daemon');

        $this->assertEquals('queue-work', $result);
    }

    /**
     * Test extractCommandName handles quoted paths
     */
    public function testExtractCommandNameHandlesQuotedPaths(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $result = $event->extractCommandName('"C:\\php\\php.exe" "artisan" reports:generate');

        $this->assertEquals('reports-generate', $result);
    }

    /**
     * Test extractCommandName converts colons to hyphens
     */
    public function testExtractCommandNameConvertsColonsToHyphens(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $result = $event->extractCommandName('php artisan cache:clear');

        $this->assertEquals('cache-clear', $result);
    }

    /**
     * Test monitor macro stores custom key
     */
    public function testMonitorMacroStoresCustomKey(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $event->monitor('my-custom-key');

        $this->assertTrue(property_exists($event, '_cronRadarCustomKey'));
        $this->assertEquals('my-custom-key', $event->_cronRadarCustomKey);
    }

    /**
     * Test detectMonitorKey uses custom key when set
     */
    public function testDetectMonitorKeyUsesCustomKey(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:command')->daily();

        $event->_cronRadarCustomKey = 'my-custom-key';

        $key = $event->detectMonitorKey();

        $this->assertEquals('my-custom-key', $key);
    }

    /**
     * Test detectMonitorKey extracts from description
     */
    public function testDetectMonitorKeyExtractsFromDescription(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->call(function () {})->daily()->description('backup database');

        $key = $event->detectMonitorKey();

        $this->assertEquals('backup-database', $key);
    }

    public static function scheduledTask(): void
    {
    }

    /**
     * Test detectMonitorKey names an unnamed callable task by its class and method
     */
    public function testDetectMonitorKeyUsesCallableClassAndMethod(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->call([self::class, 'scheduledTask'])->daily();

        $this->assertEquals('cronradar-laravel-tests-eventmacrotest-scheduledtask', $event->detectMonitorKey());
    }

    /**
     * Test detectMonitorKey returns the same fallback key on every call
     */
    public function testDetectMonitorKeyFallbackIsStable(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->exec('')->daily();

        $key = $event->detectMonitorKey();

        $this->assertMatchesRegularExpression('/^task-[0-9a-f]{8}$/', $key);
        $this->assertEquals($key, $event->detectMonitorKey());
    }
}
