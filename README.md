# CronRadar for Laravel

Auto-discovery for the Laravel scheduler. Every task added to your `app/Console/Kernel.php` (or `routes/console.php` in Laravel 11+) is monitored automatically. Opt out per task with `->skipMonitor()`.

Built on top of the [`cronradar/php`](https://packagist.org/packages/cronradar/php) base SDK.

## Install

```bash
composer require "cronradar/laravel:^0.1.4"
```

Laravel 10 through 13 are supported. Use the PHP version required by your Laravel release. The package installs `cronradar/php` 0.1.4 or later in the 0.1 series. Laravel package discovery registers the provider.

## Setup

Add the API key to your `.env`:

```dotenv
CRONRADAR_API_KEY=ck_app_xxxxxxxxxxxxxxxxxxxx
```

Get the API key from the CronRadar dashboard at [app.cronradar.com](https://app.cronradar.com) under your application's settings. API keys have the form `ck_app_<random>`.

Create a separate CronRadar application and API key for production, staging, and development. Keep production secrets in the deployment platform rather than a committed `.env` file, and never reuse a production key outside production.

(Optional) publish the config file if you want to override defaults:

```bash
php artisan vendor:publish --tag=cronradar-config
```

The provider reads `cronradar.api_key` from application configuration. Rebuild cached configuration after changing the key. An uncached application can use the process environment directly.

The package's service provider auto-registers a Schedule listener — no further bootstrap is needed.

## Quickstart

Verify your connection and preview the tasks already in your application. Neither command triggers a scheduled task or reports a successful execution.

```bash
php artisan cronradar:test
php artisan cronradar:list
```

Your existing schedule is monitored automatically. For example, a Laravel 11 or later application might have these tasks in `routes/console.php`.

```php
// routes/console.php (Laravel 11+)
use Illuminate\Support\Facades\Schedule;

Schedule::command('emails:send')
    ->hourly();

Schedule::command('reports:generate')
    ->dailyAt('02:00');

Schedule::call(fn () => MyService::nightlyJob())
    ->dailyAt('03:00');
```

That's it. The package:

- Hooks every `Schedule::command(...)`, `Schedule::call(...)`, `Schedule::job(...)`, `Schedule::exec(...)`
- Reconciles the complete schedule with CronRadar when `schedule:run`, `schedule:work`, `schedule:list` or `schedule:test` starts, so tasks appear before their first run
- Sends each task's cron expression (`$event->expression`, which Laravel builds from `->hourly()`, `->dailyAt('02:00')`, etc.)
- Records `start` before every execution, then `complete` when it exits with code 0 or `fail` with the exit code otherwise, via the task's `before` and `after` hooks

## Annotations

### Opt out per task

Chain `->skipMonitor()` on any scheduled task:

```php
Schedule::command('internal:cleanup')
    ->daily()
    ->skipMonitor();   // not monitored
```

### Override the monitor key

By default the key is derived from the command name (`emails:send` → `emails-send`) or the closure file/line for `Schedule::call(...)` (see [What gets monitored](#what-gets-monitored)). Override explicitly by passing the key as the only argument:

```php
Schedule::command('reports:generate')
    ->daily()
    ->monitor('critical-daily-report');
```

Grace period is configured per-monitor on CronRadar (default 60 seconds; set via the dashboard) — it is not a per-task argument on the Laravel side.

## Reference

### Schedule macros

The package adds these methods to Laravel's `Illuminate\Console\Scheduling\Event`:

| Method | Purpose |
|---|---|
| `->skipMonitor()` | Exclude this task from monitoring. Returns `$this` for chaining. |
| `->monitor(?string $customKey = null)` | Use `$customKey` as this task's monitor key and attach start/complete/fail reporting. Reporting is attached once per task; a repeat call only changes the key. Returns `$this` for chaining. |
| `->shouldSkipMonitor()` | Returns true if `->skipMonitor()` was applied. |
| `->isMonitored()` | Returns true once `->monitor()` has attached reporting, either from your code or from discovery. |
| `->detectMonitorKey()` | Returns the key the package uses for this task. |

It also adds `Schedule::monitorAll()` to `Illuminate\Console\Scheduling\Schedule`. It is kept for older setups and changes nothing: every task is monitored unless it calls `->skipMonitor()`.

### What gets monitored

Every entry in your schedule list is auto-discovered, including:

- `Schedule::command(...)` — Artisan commands
- `Schedule::call(Closure)` — inline closures
- `Schedule::job(...)` — queued jobs
- `Schedule::exec(...)` — shell commands

The monitor key is the first of these that applies, lowercased with every run of other characters replaced by a hyphen:

| Source | Example | Key |
|---|---|---|
| `->monitor('key')` | `->monitor('nightly-work')` | `nightly-work`, used as written |
| The command, for `command(...)` and `exec(...)` | `command('foo:bar')` | `foo-bar`: the name after `artisan`; otherwise the command if it has no spaces or slashes; otherwise its first part that is not a `php` binary or `artisan` |
| The description, including the class name `job(...)` sets | `job(SomeJob::class)` | `app-jobs-somejob` |
| A closure's file and line, for `call(Closure)` | closure on line 12 of `routes/console.php` | `console-line-12` |
| Another callable's class and method, for `call(...)` | `call([Reports::class, 'send'])` | `app-reports-send` |
| None of the above | | `task-` and 8 hex characters of an MD5 of the event class and cron expression |

The last key stays the same from run to run, but unnamed tasks on the same schedule share it; give such tasks a key with `->monitor('...')` or a description.

A derived key longer than 100 characters keeps its first 91 characters and ends with a hyphen and 8 hex characters of its SHA-256, so it stays stable and distinct. A key you set yourself is used as written; one longer than 100 characters is skipped and logged with `error_log`.

Override any of these with `->monitor('...')`.

### Service provider behaviors

At boot, the package's `ServiceProvider` registers the macros above and the `cronradar:list`, `cronradar:sync` and `cronradar:test` commands. Schedules in `routes/console.php` load after that, so the rest happens when `schedule:run`, `schedule:work`, `schedule:list` or `schedule:test` starts, once per process:

1. Reads every event from the `Illuminate\Console\Scheduling\Schedule` instance, skipping those with `->skipMonitor()`.
2. Calls `->monitor()` on each, which, unless the task already called it, adds a `before(...)` hook that calls `startJob` and an `after(...)` hook that calls `completeJob` when the exit code is 0 and `failJob` with `Exit code: N` otherwise.
3. Sends every task's key and `$event->expression` in one reconcile request, `CronRadar::syncMonitors($monitors, 'laravel', '0.1.4')`. A duplicate monitor key or an incomplete schedule blocks reconciliation so a partial set cannot pause existing jobs.

Because the request is the complete schedule and `schedule:run` starts every minute, a deployed schedule change reaches CronRadar within a minute: new tasks are registered, and tasks removed from the schedule are paused, with one `Vanished` alert.

## Configuration

| Environment variable | Required | Default | Purpose |
|---|---|---|---|
| `CRONRADAR_API_KEY` | yes | — | API key. Format `ck_app_xxxxx`. |

The published `config/cronradar.php` holds only `api_key`, set from `CRONRADAR_API_KEY`. The ingestion endpoint (`https://cron.life`) and the 5-second request timeout are fixed in the base SDK. Grace periods are set per monitor in the dashboard.

## Error handling

The package upholds the same hard guarantees as the base SDK:

1. **Never throws to user code.** Network errors, timeouts, 4xx/5xx responses — all caught and logged with `error_log` by the base SDK, or with Laravel's `Log` by the package. A failing CronRadar API must not break a Laravel scheduled task.
2. **Never alters task execution.** The package uses Laravel's standard `before` / `after` hooks; it never modifies task state, exit codes, or queueing behavior.

What this looks like at runtime:

| Situation | SDK behavior | Laravel behavior |
|---|---|---|
| CronRadar API unreachable | Logs once; returns | Task runs and is logged normally |
| Preparing one task for sync fails | Logs; continues | Other tasks sync; `php artisan schedule:run` works |
| Per-task ping fails | Logs; returns | Task state unchanged |
| Task exits with a non-zero code | Records `failJob` with `Exit code: N` | Laravel handles the failure as usual |
| CronRadar rejects a task's schedule | The server skips that task and reports it in the sync response | Laravel runs it normally on its schedule |

## Troubleshooting

### Tasks aren't showing up in the CronRadar dashboard

1. **Confirm `CRONRADAR_API_KEY` is set in `.env`** and that you've cleared config cache (`php artisan config:clear`).
2. **Confirm `php artisan schedule:list`** shows your tasks. If they're not in the schedule, the package can't see them.
3. **Preview the schedule** with `php artisan cronradar:sync --dry-run`, then check the next normal execution and the Laravel log.
4. **Verify outbound HTTPS to `https://cron.life`** isn't blocked by your hosting provider.

### `->skipMonitor()` is undefined

Macro registration didn't run. Causes:

- Service provider registration failed (check `php artisan package:discover`).
- You're calling `->skipMonitor()` on something other than `Illuminate\Console\Scheduling\Event` (e.g., a closure result).
- The package version is mismatched against your Laravel version. Confirm Laravel 10/11/12/13 and `cronradar/laravel` ^0.1.

### New tasks appear only after the next `schedule:run`

The schedule is reconciled when a schedule command starts, so a deployed change reaches CronRadar on the next `schedule:run`, normally within a minute; `schedule:work` starts `schedule:run` every minute too. For immediate coverage, add `php artisan cronradar:sync` to your deploy step.

### Closure-based tasks get auto-keys like `console-line-42`

That's the default key derivation for closures (file basename + line), and it changes when the closure moves to another line. For closures you care about, set an explicit key:

```php
Schedule::call(fn () => doNightlyWork())
    ->dailyAt('03:00')
    ->monitor('nightly-work');
```

### How do I disable monitoring during tests?

Set `CRONRADAR_API_KEY` to an empty value in `phpunit.xml`:

```xml
<env name="CRONRADAR_API_KEY" value="" force="true"/>
```

Without a key the base SDK logs a warning with `error_log` and sends nothing; your scheduled-task assertions and `Bus::fake()` setups behave exactly as without the package.

## Verification

Check the connection and preview the schedule before applying changes.

```bash
php artisan cronradar:test
php artisan cronradar:sync --dry-run
```

Use `php artisan cronradar:sync` to reconcile the schedule immediately. The next normal scheduler invocation also reconciles it. A nonzero exit means the command could not confirm acceptance. Running `php artisan cronradar:test KEY` sends a real heartbeat for an existing key. Reserve it for a test job.

Then confirm the intended CronRadar application shows the scheduled task and a terminal execution result. Use the guided reliability drill for notification delivery; do not make a production schedule fail for testing.

## Migration

When replacing manual `CronRadar::monitor()` calls, keep each existing monitor key with `->monitor('existing-key')`, deploy, and confirm discovery plus one terminal run. Remove the old heartbeat only after the framework lifecycle is visible so history remains continuous and duplicate terminal events are avoided.

## Links

- **Documentation:** [docs.cronradar.com/integrations/laravel](https://docs.cronradar.com/integrations/laravel)
- **Monitoring overview:** [cronradar.com/laravel](https://cronradar.com/laravel)
- **Agent-friendly index:** [docs.cronradar.com/llms.txt](https://docs.cronradar.com/llms.txt)
- **OpenAPI spec:** [docs.cronradar.com/openapi.json](https://docs.cronradar.com/openapi.json)
- **Packagist:** [packagist.org/packages/cronradar/laravel](https://packagist.org/packages/cronradar/laravel)
- **GitHub:** [github.com/cronradar/cronradar-laravel](https://github.com/cronradar/cronradar-laravel)
- **Base SDK:** [packagist.org/packages/cronradar/php](https://packagist.org/packages/cronradar/php)
- **Support:** support@cronradar.com

## License

© 2026 [CronRadar](https://cronradar.com) · MIT — see [LICENSE](./LICENSE).
