# Known devices

> Known devices for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): the browsers each user logged in from, and the logins from a new one.

## Installation

```bash
composer require datalogix/laravel-guardian-devices
```

```php
use Datalogix\GuardianDevices\DevicesPlugin;

Fortress::make()->product()->default()->plugin(DevicesPlugin::make());
```

It has no options, page or migration. Only the fortresses with the plugin track devices.

## Known devices

Each login tells whether it came from a browser the user never logged in from:

- `new_device` (`true` or `false`) goes in the context of the login (`LoggedIn` event, `afterLogin()`) and in the details of its [account event](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events). `$fortress->withoutLoginDetails('new_device')` keeps it out of the details.
- A new browser also records the `logged_in_from_new_device` [account event](#account-events).

The browser that registers, or accepts an [invitation](https://github.com/datalogix/laravel-guardian-invitations/blob/main/docs/invitations.md), is not a new device for that user.

## The cookie

The browsers are kept in a cookie, `guardian_{id}_devices` (the id of the fortress):

- It lasts 400 days and remembers the last 10 users of that browser. Clearing it makes the browser new again.
- It is HTTP only and encrypted, and keeps only keyed hashes, never who logged in.
- When you rotate `APP_KEY`, keep the old one in `APP_PREVIOUS_KEYS`, so the browsers are still known.

## Accounts created by your code

Dispatching Laravel's `Registered` event is enough. Without it, tell the plugin which user the browser registered:

```php
use Datalogix\GuardianDevices\Support\KnownDevices;

app(KnownDevices::class)->recordRegistration($fortress, $user);
```

Until that user logs in on it, the browser is only known in its session: one that creates the account of someone else, like an admin, doesn't become theirs.

## Account events

| Value                       | Case                                        | Security event | Details |
| --------------------------- | ------------------------------------------- | -------------- | ------- |
| `logged_in_from_new_device` | `DeviceAccountEvent::LoggedInFromNewDevice` | Yes            |         |

It is recorded right after `LoggedIn`, and is neither [kept by default](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events) nor [sent by default](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#security-events), as every user would get one on the first login after the plugin is added. Ask for it where you want it, like `ActivityPlugin::make(only: ['logged_in', 'logged_in_from_new_device'])` or `NotificationsPlugin::make(also: ['logged_in_from_new_device'])`. The [notifications plugin](https://github.com/datalogix/laravel-guardian-notifications/blob/main/docs/notifications.md) sends them to the user.

## Publishing

It publishes with [the tags of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing), plus `guardian-devices-lang`: it has no config.
