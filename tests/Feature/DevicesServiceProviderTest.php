<?php

namespace Datalogix\GuardianDevices\Tests\Feature;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Events\LoggedIn;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Support\Registries\EventTypes;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    // Any fortress: not only the first one.
    $this->withFortresses(fn (): array => [Fortress::make()->basic(), Fortress::make()->admin()->plugin(DevicesPlugin::make())]);
});

test('the new device event is registered', function () {
    expect(app(EventTypes::class)->accountEventFrom('logged_in_from_new_device'))->toBe(DeviceAccountEvent::LoggedInFromNewDevice);
});

test('logins and new users are listened to while a fortress tracks devices', function () {
    expect(Event::hasListeners(LoggedIn::class))->toBeTrue();
    expect(Event::hasListeners(Registered::class))->toBeTrue();
});

test('a login on a fortress without the plugin records no new device', function () {
    Event::fake([AccountEventRecorded::class]);
    $user = $this->createUser();

    app(PostAuthenticationFlow::class)->handle(new LoginAttempt($user, context: ['new_device' => true]));

    $this->assertAccountEventRecorded(AccountEvent::LoggedIn, $user);
    $this->assertAccountEventNotRecorded(DeviceAccountEvent::LoggedInFromNewDevice);
});
