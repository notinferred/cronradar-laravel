# Changelog

All notable changes to `cronradar/laravel` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.4] - 2026-12-16

### Added
- Run `php artisan cronradar:test` for a read-only connection check and `php artisan cronradar:sync --dry-run` for a local schedule preview.
- Cached Laravel configuration supplies the reporting key. Listing shows discovery status without printing command arguments.
- Sync and explicit test commands exit with a failure when acceptance cannot be confirmed. A partial or duplicate-key schedule is not reconciled.

### Fixed
- A task scheduled with `->monitor('key')` reported every run twice, one start and one complete from its own call and another pair when discovery called `->monitor()` on every task. `->monitor()` now attaches reporting once per task, and a repeat call only changes the key; `->isMonitored()` returns true once reporting is attached.
- A scheduled task with no command, description or closure got a random `task-` key on every call, so each run started, completed and synced under different keys and created a new monitor. Invokable and `[Class, 'method']` callbacks are now keyed by class and method, and any remaining task by a stable hash of its event class and cron expression.
- README: `->monitor('key')` takes the key as its only argument (`->monitor(key: ...)` and `->monitorAs(...)` do not exist), the published config holds only `api_key`, and the key derivation, sync timing and failure reporting now match the service provider.
