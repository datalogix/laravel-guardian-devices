<?php

namespace Datalogix\GuardianDevices\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\GuardianDevices\DevicesPlugin;
use Illuminate\Auth\GenericUser;

test('a fortress tracks the devices with the plugin only', function () {
    expect(DevicesPlugin::enabledFor(Fortress::make()->id('app')))->toBeFalse();
    expect(DevicesPlugin::enabledFor(Fortress::make()->id('app')->plugin(DevicesPlugin::make())))->toBeTrue();
});

test('the plugin is named devices', function () {
    expect(DevicesPlugin::make()->getId())->toBe('devices');
});

test('the new device detail taken out by the application stays out', function () {
    $fortress = Fortress::make()->id('app')->plugin(DevicesPlugin::make())->withoutLoginDetails('new_device');

    expect($fortress->getLoginDetails())->not->toHaveKey('new_device');
    expect($fortress->getLoginContext())->toHaveKey('new_device');
});

test('a login without the device in its context tells nothing of it', function () {
    $fortress = Fortress::make()->id('app')->plugin(DevicesPlugin::make());

    expect($fortress->getLoginDetails()['new_device'](new LoginAttempt($this->createUser()), $fortress))->toBe([]);
});

test('nothing is known of the browser of a user that is not a model', function () {
    $fortress = Fortress::make()->id('app')->plugin(DevicesPlugin::make());

    expect($fortress->getLoginContext()['new_device'](new LoginAttempt(new GenericUser(['id' => 1])), $fortress))->toBe([]);
});
