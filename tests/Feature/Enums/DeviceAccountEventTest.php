<?php

namespace Datalogix\GuardianDevices\Tests\Feature\Enums;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;

test('the new device event is a security event neither kept nor sent by default', function () {
    $event = DeviceAccountEvent::LoggedInFromNewDevice;

    expect($event->isSecurityEvent())->toBeTrue();
    expect($event->isKeptByDefault())->toBeFalse();
    expect($event->isNotifiedByDefault())->toBeFalse();
    expect($event->isFailure())->toBeFalse();
    expect($event->isCausedByApplication())->toBeFalse();
    expect($event->isRecoverableByPasswordReset())->toBeTrue();
});

test('the new device event is described and told without an action', function () {
    $event = DeviceAccountEvent::LoggedInFromNewDevice;

    expect($event->describe())->toBe('Logged in from a new device');
    expect($event->lines([]))->toBe(['Your account was just logged in to from a device it was never logged in from.']);
    expect($event->action([], Guardian::getDefaultFortress()))->toBeNull();
});

test('the new device event is translated', function () {
    app()->setLocale('pt_BR');

    expect(DeviceAccountEvent::LoggedInFromNewDevice->label())->toBe('Novo login na sua conta');
});
