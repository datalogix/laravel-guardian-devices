# Known devices

Known devices for Laravel Guardian: the browsers each user logged in from, and the logins from a new one.

## Installation

```bash
composer require datalogix/laravel-guardian-devices
```

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianDevices\DevicesPlugin;

Guardian::registerFortress(Fortress::make()->product()->default()->plugin(DevicesPlugin::make()));
```

It has no options, page or migration. Only the fortresses with the plugin track devices.

## Known devices

Each login tells whether it came from a browser the user never logged in from:

- `new_device` (`true` or `false`) goes in the context of the login (`LoggedIn` event, `afterLogin()`) and in the details of its [account event](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events). `$fortress->withoutLoginDetails('new_device')` keeps it out of the details.
- A new browser also records the `logged_in_from_new_device` [security event](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#security-events) (`DeviceAccountEvent::LoggedInFromNewDevice`).

The browser that registers, or accepts an [invitation](https://github.com/datalogix/laravel-guardian-invitations/blob/main/docs/invitations.md), is not a new device for that user.

By default the event is neither kept nor sent, as every user would get one on the first login after the plugin is added. Ask for it where you want it:

```php
ActivityPlugin::make(only: ['logged_in', 'logged_in_from_new_device'])
NotificationsPlugin::make(also: ['logged_in_from_new_device'])
```

Both need `DevicesPlugin` on the same fortress, or validating the fortresses throws.

## The cookie

The browsers are kept in a cookie, `guardian_{id}_devices` (the id of the fortress):

- It lasts 400 days and remembers the last 10 users of that browser. Clearing it makes the browser new again.
- It is HTTP only and encrypted, and keeps only keyed hashes, never who logged in.
- When you rotate `APP_KEY`, keep the old one in `APP_PREVIOUS_KEYS`, so the browsers are still known.

## Accounts created by your code

Laravel's `Registered` event is enough. Without it, tell the plugin which user the browser registered:

```php
use Datalogix\GuardianDevices\Support\KnownDevices;

app(KnownDevices::class)->recordRegistration($fortress, $user);
```

## Documentation

- [Using a plugin](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#using-a-plugin)
- [Publishing](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing): `guardian-devices-lang`
