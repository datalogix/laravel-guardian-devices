## Laravel Guardian Devices

`datalogix/laravel-guardian-devices` tracks the browsers each user of a Guardian fortress logged in from, and tells the logins from a new one.

- Add it per fortress with `->plugin(DevicesPlugin::make())`; it has no options and no migration (the browsers are kept in the `guardian_{id}_devices` cookie).
- It is required on a fortress for the new-device events: `ActivityPlugin` keeping `logged_in_from_new_device` and `NotificationsPlugin` sending it (`also: ['logged_in_from_new_device']`) throw a configuration exception without it.
- A login gets `new_device` in its context and in the details of the `LoggedIn` account event; a new browser records `DeviceAccountEvent::LoggedInFromNewDevice`.
- A plugin creating accounts its own way calls `app(KnownDevices::class)->recordRegistration($fortress, $user)` (`Datalogix\GuardianDevices\Support\KnownDevices`).

@verbatim
```php
use Datalogix\GuardianActivity\ActivityPlugin;
use Datalogix\GuardianDevices\DevicesPlugin;

Fortress::make()->product()->default()->plugins([DevicesPlugin::make(), ActivityPlugin::make()]);
```
@endverbatim
