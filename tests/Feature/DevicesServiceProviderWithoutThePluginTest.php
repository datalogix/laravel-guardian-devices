<?php

namespace Datalogix\GuardianDevices\Tests\Feature;

use Datalogix\Guardian\Events\LoggedIn;
use Illuminate\Support\Facades\Event;

test('logins are not listened to while no fortress tracks devices', function () {
    expect(Event::hasListeners(LoggedIn::class))->toBeFalse();
});
