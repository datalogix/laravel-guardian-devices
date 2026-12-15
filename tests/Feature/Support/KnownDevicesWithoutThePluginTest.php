<?php

namespace Datalogix\GuardianDevices\Tests\Feature\Support;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianDevices\Support\KnownDevices;
use Datalogix\GuardianDevices\Tests\Concerns\LogsInOnKnownDevices;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

// A fortress without the plugin, which tracks no device.

uses(LogsInOnKnownDevices::class);

beforeEach(function () {
    Event::fake([AccountEventRecorded::class]);
});

test('an untracked login records nothing new and keeps no cookie', function () {
    $this->login($this->createUser(['password' => Hash::make('secret123')]));

    $this->assertNewDeviceEvents(0);
    expect($this->devicesCookie())->toBeNull();
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event): bool => $event->type === AccountEvent::LoggedIn
        && ! array_key_exists('new_device', $event->details));
});

test('an untracked registration keeps nothing in the session', function () {
    app(KnownDevices::class)->recordRegistration(Guardian::getDefaultFortress(), $this->createUser());

    expect(session(Guardian::getDefaultFortress()->sessionKey('registered-devices'), []))->toBe([]);
});
