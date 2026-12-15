# Laravel Guardian Devices

> Known devices for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): the browsers each user logged in from, and the logins from a new one.

```bash
composer require datalogix/laravel-guardian-devices
```

Installation, options and pages: **[docs](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins/devices.md)**

## Testing

```bash
composer test     # Pest
XDEBUG_MODE=coverage vendor/bin/pest --coverage --min=100   # the coverage CI requires
composer lint     # Pint (--test --blade, which needs npm install first), PHPStan and Rector (--dry-run)
composer format   # applies Rector and Pint
npm run lint      # Prettier (checking); npm run format fixes
```

During development, the core is installed from `../laravel-guardian` through a path repository; without that directory, as in CI, it comes from Packagist.
