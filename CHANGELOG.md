# Changelog

All notable changes to `cronradar/laravel` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed
- A scheduled task with no command, description or closure got a random `task-` key on every call, so each run started, completed and synced under different keys and created a new monitor. Invokable and `[Class, 'method']` callbacks are now keyed by class and method, and any remaining task by a stable hash of its event class and cron expression.
- README: `->monitor('key')` takes the key as its only argument (`->monitor(key: ...)` and `->monitorAs(...)` do not exist), the published config holds only `api_key`, and the key derivation, sync timing and failure reporting now match the service provider.
