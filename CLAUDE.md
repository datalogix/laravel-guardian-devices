# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
composer test                                  # vendor/bin/pest; always writes clover.xml, so it needs Xdebug (coverage mode) or PCOV: `composer test -- --no-coverage` without one
XDEBUG_MODE=coverage vendor/bin/pest --coverage --min=100   # the 100% coverage CI requires
vendor/bin/pest --filter 'new browser'
vendor/bin/pest tests/Feature/Support/KnownDevicesTest.php
composer lint                                  # Pint (--test --blade), PHPStan and Rector (--dry-run); composer format applies Rector and Pint. Pint --blade needs `npm install` first
npm run lint                                   # Prettier (checking package.json, README.md and docs); npm run format fixes
```

- The core comes from `../laravel-guardian` through a symlinked path repository; without that folder, as in CI, from Packagist. A change the plugin needs from the core is made in `../laravel-guardian`, never worked around here.
- CI: `.github/workflows/datalogix.yml` calls the shared `datalogix/workflows` package pipeline, with `variants` (the tests without Livewire); `.github/workflows/tests.yml` calls the core's `plugin.yml` with both inputs off.
- The npm scripts need Node ^22.22.2, ^24.15.0 or 26+ (`engines.node`).

## Tests

- `tests/TestCase.php` extends the core's `Datalogix\Guardian\Testing\TestCase`, adding the devices provider; `tests/Pest.php` binds all of `tests/Feature` to it.
- A test needing other options goes in a file of its own, `<Name><Variant>Test.php` (like `KnownDevicesWithAdminTest.php`), choosing them in `defineEnvironment()`; helpers shared by files are traits in `tests/Concerns` (`LogsInOnKnownDevices`: log in and send the devices cookie back with `fromTheSameBrowser()`).
- `tests/Unit` must not boot Laravel.

## Architecture

The plugin tracks the browsers each user of a Guardian fortress logged in from and tells the logins from a new one, using only the core's extension points. It has no options, pages, config or migrations.

- **`DevicesPlugin`**: one instance per fortress (`DevicesPlugin::make()`). Its `setUp()` adds `new_device` to the login context (from `KnownDevices::recordLogin()`) and to the login details.
- **`DevicesServiceProvider`**: `registerPluginFiles('guardian-devices', ...)` and the account events (`DeviceAccountEvent::LoggedInFromNewDevice`, a security event neither kept nor notified by default). Once the app boots, only with the plugin on somewhere: records that event on `LoggedIn`, keeps the fortress of the request (`Guardian::serving()`), and on Laravel's `Registered` and laravel-guardian-invitations' `InvitationAccepted` (by its class name: neither package requires the other) calls `KnownDevices::recordRegistration()`.
- **`src/Support/KnownDevices.php`**: the browsers are kept in the browser's own `guardian_{id}_devices` cookie (up to `MAX_USERS`, for `LIFETIME_DAYS`) as keyed fingerprints of the user, checked with every key of `app.previous_keys`; a browser registering someone else's account only knows it in the session until that user logs in on it.
- `resources/boost/guidelines/core.blade.php` is the Laravel Boost guideline: it follows `docs/devices.md`.

## Conventions

Shared by every plugin and copied from the core's `CLAUDE.md` and `docs/writing-plugins.md#conventions`: a change to one of them goes to all of them.

- Vocabulary: always `login`, `register` and `logout` (never sign in/up/out), in names, events, URLs, texts and prose; the state of a logged-in user is `authenticated*` in names; the value a user types to log in is `identifier`. The UI says "Log in", "Log out", "Register"; pt-BR "Entrar", "Sair", "Criar conta".
- Separators in names: `.` for config, session keys, route names and request attributes; `:` for commands, cache and throttle keys; `-` for publish tags, page keys, slugs, registered names and the parts of session keys; `_` for columns, config keys, account event values, their detail keys and cookies.
- Options of a page in `configure()` start with its key in camelCase, even for a single page (`deleteAccount` toggles it; `deleteAccountRouteAction`, `…RouteSlug`, `…RouteName`, `…Response`, `…MaxAttempts`, `…Layout`, `…Aliases` go to `configureFeature()`, `Response`/`MaxAttempts` only where it posts); an option about what only one page does carries its prefix too, the others are plain; durations end with their unit (`linkExpireMinutes`, `expire_hours`).
- Config in `config/guardian-{plugin}.php` keeps `tables.*` and `columns.*`, each key the default name without `guardian_` and the plugin's prefix. Migrations are dated `2026_01_01` in the plugin's range (`0000xx` the core, then alphabetically `0001xx` account, `0002xx` activity, `0003xx` br, `0004xx` devices, `0005xx` email-login, `0006xx` invitations, `0007xx` notifications, `0008xx` oauth, `0009xx` password-policy, `0010xx` privacy, `0011xx` sessions, `0012xx` two-factor, then `0013xx` passkeys).
- No `@internal`: what isn't API is `protected`/`private`; every public member is API.
- Before 1.0, breaking changes are done directly (commits like `refactor!:`, released as the next minor), with no `@deprecated` shims or fallbacks.
- English texts are the translation keys; new strings also go in `resources/lang/pt_BR.json`. `tests/Unit/TranslationsTest.php` checks them.
- Docs: `docs/<plugin>.md` and its `docs/README.md` menu, in the order of `docs/writing-plugins.md#conventions`; links to the core or another plugin are their GitHub URLs. The README only links to them and tells how to test.
- Issues and pull requests: English
- Commits: Conventional Commits
