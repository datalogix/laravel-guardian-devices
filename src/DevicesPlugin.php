<?php

namespace Datalogix\GuardianDevices;

use Datalogix\Guardian\AbstractPlugin;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\GuardianDevices\Support\KnownDevices;
use Illuminate\Database\Eloquent\Model;

/**
 * The browsers the users of a fortress logged in from: a login from a browser new to the user gets `new_device` in
 * its context and details, and records the `DeviceAccountEvent::LoggedInFromNewDevice` security event. One instance
 * each, made with `DevicesPlugin::make()`.
 */
class DevicesPlugin extends AbstractPlugin
{
    public function getId(): string
    {
        return 'devices';
    }

    protected function setUp(Fortress $fortress): void
    {
        $fortress
            ->loginContext('new_device', fn (LoginAttempt $login, Fortress $fortress): array => $login->user instanceof Model
                ? ['new_device' => app(KnownDevices::class)->recordLogin($fortress, $login->user)]
                : [])
            // Taking it out keeps the device from the details only: it is still tracked.
            ->loginDetails('new_device', fn (LoginAttempt $login): array => array_key_exists('new_device', $login->context)
                ? ['new_device' => $login->context['new_device']]
                : []);
    }
}
