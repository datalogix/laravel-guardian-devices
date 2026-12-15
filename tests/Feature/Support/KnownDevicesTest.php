<?php

namespace Datalogix\GuardianDevices\Tests\Feature\Support;

use Datalogix\Guardian\Actions\Register;
use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Testing\Fixtures\BareGuard;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Datalogix\GuardianDevices\Support\KnownDevices;
use Datalogix\GuardianDevices\Tests\Concerns\LogsInOnKnownDevices;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(LogsInOnKnownDevices::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->registration()->emailVerification()->plugin(DevicesPlugin::make())]);
});

beforeEach(function () {
    Event::fake([AccountEventRecorded::class]);
});

function rotateAppKey(): void
{
    config([
        'app.previous_keys' => [config('app.key')],
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
    ]);
}

test('taking the detail out still tracks the device', function () {
    Guardian::getDefaultFortress()->withoutLoginDetails('new_device');
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->login($user);

    $this->assertNewDeviceEvents(1, $user);
    expect($this->devicesCookie())->not->toBeNull();
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event): bool => $event->type === AccountEvent::LoggedIn
        && ! array_key_exists('new_device', $event->details));
});

test('a login after accepting an invitation is not from a new device', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    // As laravel-guardian-invitations dispatches it, before logging in: it is not installed here.
    event('Datalogix\GuardianInvitations\Events\InvitationAccepted', (object) ['fortress' => Guardian::getDefaultFortress(), 'user' => $user]);
    $this->login($user);

    $this->assertNewDeviceEvents(0);
});

test('a login from a new device is recorded after the login itself', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->login($user);

    expect(Event::dispatched(AccountEventRecorded::class)->map(fn (array $arguments) => $arguments[0]->type)->all())
        ->toBe([AccountEvent::LoggedIn, DeviceAccountEvent::LoggedInFromNewDevice]);
});

test('a tracked login tells whether it came from a new device', function () {
    app(PostAuthenticationFlow::class)->handle(new LoginAttempt($this->createUser(), false, 'password'));

    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event): bool => $event->type === AccountEvent::LoggedIn
        && ($event->details['new_device'] ?? false) === true);
    expect($this->devicesCookie())->not->toBeNull();
});

test('a login from a new browser records the event', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->login($user);

    $this->assertNewDeviceEvents(1, $user);
});

test('a login from a browser the user logged in from does not', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->login($user);
    $this->fromTheSameBrowser();
    $this->login($user);

    $this->assertNewDeviceEvents(1, $user);
});

test('the browser of another user is new to this one', function () {
    $first = $this->createUser(['password' => Hash::make('secret123')]);
    $second = $this->createUser(['password' => Hash::make('secret123')]);

    $this->login($first);
    $this->fromTheSameBrowser();
    $this->login($second);
    $this->fromTheSameBrowser();
    $this->login($first);

    $this->assertNewDeviceEvents(1, $first);
    $this->assertNewDeviceEvents(1, $second);
});

test('registering is not a login from a new device', function () {
    app(Register::class)([
        'name' => 'Jane',
        'identifier' => 'jane@example.com',
        'password' => 'Secret-password-123',
        'password_confirmation' => 'Secret-password-123',
    ]);

    $this->assertNewDeviceEvents(0);
});

test('the browser registering a user is known once that user logs in on it', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    event(new Registered($user));
    expect($this->devicesCookie())->toBeNull();

    $this->login($user);
    $this->fromTheSameBrowser();
    $this->login($user);

    $this->assertNewDeviceEvents(0, $user);
});

test('a user logged in when registered gets the browser at once', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);
    $this->app['auth']->guard()->login($user);

    event(new Registered($user));

    expect($this->devicesCookie())->not->toBeNull();
});

test('the browser of someone registering another user is not known to that user', function () {
    $admin = $this->createUser(['password' => Hash::make('secret123')]);
    $this->app['auth']->guard()->login($admin);

    event(new Registered($user = $this->createUser(['password' => Hash::make('secret123')])));

    expect($this->devicesCookie())->toBeNull();

    $this->app['auth']->guard()->logout();
    $this->app['session.store']->invalidate();
    $this->login($user);

    $this->assertNewDeviceEvents(1, $user);
});

test('a user the fortress does not serve is not registered', function () {
    app(KnownDevices::class)->recordRegistration(Guardian::getDefaultFortress(), new class extends Model {});

    expect($this->devicesCookie())->toBeNull();
    expect(session(Guardian::getDefaultFortress()->sessionKey('registered-devices'), []))->toBe([]);
});

test('a user of a guard without a user provider is not registered', function () {
    Auth::extend('bare', fn (): BareGuard => new BareGuard);
    config(['auth.guards.bare' => ['driver' => 'bare']]);
    $fortress = Fortress::make()->id('bare')->guard('bare')->plugin(DevicesPlugin::make());

    app(KnownDevices::class)->recordRegistration($fortress, $this->createUser());

    expect(session('guardian.bare.registered-devices', []))->toBe([]);
});

test('a browser stays known when the app key is rotated', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->login($user);
    $this->fromTheSameBrowser();
    $before = $this->devicesCookie()->getValue();
    rotateAppKey();
    $this->login($user);

    $this->assertNewDeviceEvents(1, $user);
    expect($this->devicesCookie()->getValue())->not->toBe($before, 'Stored again with the current key.');

    config(['app.previous_keys' => []]);
    $this->fromTheSameBrowser();
    $this->login($user);

    $this->assertNewDeviceEvents(1, $user);
});

test('a browser is new once the rotated key is dropped', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->login($user);
    $this->fromTheSameBrowser();
    rotateAppKey();
    config(['app.previous_keys' => []]);
    $this->login($user);

    $this->assertNewDeviceEvents(2, $user);
});

test('the cookie does not say who logged in', function () {
    $this->login($this->createUser(['password' => Hash::make('secret123')]));

    expect($this->devicesCookie()->getValue())->toMatch('/^[0-9a-f]{20}$/');
});

test('the cookie outlives the browser session', function () {
    $this->freezeSecond();

    $this->login($this->createUser(['password' => Hash::make('secret123')]));

    expect($this->devicesCookie()->getExpiresTime())->toBe(now()->addDays(KnownDevices::LIFETIME_DAYS)->getTimestamp());
});

test('the cookie is out of reach of scripts', function () {
    $this->login($this->createUser(['password' => Hash::make('secret123')]));

    expect($this->devicesCookie()->isHttpOnly())->toBeTrue();
});

test('the cookie is secure over https unless the session config says otherwise', function () {
    $this->app['request']->server->set('HTTPS', 'on');
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    config(['session.secure' => null]);
    $this->login($user);
    expect($this->devicesCookie()->isSecure())->toBeTrue();

    config(['session.secure' => false]);
    $this->login($user);
    expect($this->devicesCookie()->isSecure())->toBeFalse();
});

test('the browser keeps only the last users who logged in on it', function () {
    $first = $this->createUser(['password' => Hash::make('secret123')]);
    $this->login($first);

    foreach (range(1, KnownDevices::MAX_USERS) as $ignored) {
        $this->fromTheSameBrowser();
        $this->login($this->createUser(['password' => Hash::make('secret123')]));
    }

    expect(explode('.', $this->devicesCookie()->getValue()))->toHaveCount(KnownDevices::MAX_USERS);

    $this->fromTheSameBrowser();
    $this->login($first);

    $this->assertNewDeviceEvents(2, $first);
});

test('the browser registering a user stays known when the app key is rotated before the login', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    event(new Registered($user));
    rotateAppKey();
    $this->login($user);

    $this->assertNewDeviceEvents(0, $user);
    expect(session(Guardian::getDefaultFortress()->sessionKey('registered-devices')))->toBe([]);
});

test('a browser already known forgets that it registered the user', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);
    $this->login($user);
    $this->fromTheSameBrowser();

    event(new Registered($user));
    $this->login($user);

    // The browser lost its cookie: nothing left in the session makes it known.
    $cookieName = $this->devicesCookie()->getName();
    app('cookie')->unqueue($cookieName);
    $this->app['request']->cookies->remove($cookieName);
    $this->login($user);

    $this->assertNewDeviceEvents(2, $user);
});

test('a registered browser counts once', function () {
    $this->app['auth']->guard()->login($this->createUser());
    event(new Registered($user = $this->createUser(['password' => Hash::make('secret123')])));
    $this->app['auth']->guard()->logout();

    // Not a login from a new device: the session registered the user.
    $this->login($user);
    // The browser lost its cookie, but the session lives on.
    app('cookie')->unqueue($this->devicesCookie()->getName());

    $this->login($user);

    $this->assertNewDeviceEvents(1, $user);
});

test('a browser remembered earlier in the request is known before the cookie comes back', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);
    $this->app['auth']->guard()->login($user);
    event(new Registered($user));
    $this->app['auth']->guard()->logout();

    $this->login($user);

    $this->assertNewDeviceEvents(0, $user);
});

test('the cookie keeps a browser only under the current key', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->login($user);
    $this->fromTheSameBrowser();
    rotateAppKey();
    $this->login($user);

    expect($this->devicesCookie()->getValue())->toMatch('/^[0-9a-f]{20}$/');
});

test('an empty cookie is no device', function () {
    $this->app['request']->cookies->set('guardian_default_devices', '');

    $this->login($this->createUser(['password' => Hash::make('secret123')]));

    expect($this->devicesCookie()->getValue())->toMatch('/^[0-9a-f]{20}$/');
});

test('the session keeps only the last users registered from it', function () {
    $this->app['auth']->guard()->login($this->createUser());

    foreach (range(1, KnownDevices::MAX_USERS + 1) as $ignored) {
        event(new Registered($this->createUser()));
    }

    expect(session(Guardian::getDefaultFortress()->sessionKey('registered-devices')))->toHaveCount(KnownDevices::MAX_USERS);
});
