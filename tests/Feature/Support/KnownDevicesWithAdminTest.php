<?php

namespace Datalogix\GuardianDevices\Tests\Feature\Support;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianDevices\DevicesPlugin;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);

    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->registration()->emailVerification()->plugin(DevicesPlugin::make()),
        Fortress::make()->id('admin')->path('admin')->guard('admin')->registration()->emailVerification()->plugin(DevicesPlugin::make())
            ->routes('register-a-user', fn () => Route::get('register-a-user', registerAUser(...))),
        Fortress::make()->id('support')->path('support')->guard('admin')->registration()->emailVerification(),
    ]);

    // A route of the application, like an admin panel of its own.
    $app['router']->middleware('web')->get('panel/register-a-user', registerAUser(...));
});

function registerAUser(): string
{
    event(new Registered(User::create(['name' => 'Jane', 'email' => Str::random(12).'@example.com', 'password' => 'secret'])));

    return 'registered';
}

beforeEach(function () {
    Event::fake([AccountEventRecorded::class]);
});

test('a user registered on a route of a fortress is kept for that fortress only', function () {
    $this->get('/admin/register-a-user')
        ->assertOk()
        ->assertSessionHas(Guardian::getFortress('admin')->sessionKey('registered-devices'), fn (array $registered): bool => count($registered) === 1)
        ->assertSessionMissing(Guardian::getDefaultFortress()->sessionKey('registered-devices'));
});

test('a user registered outside the routes of the fortresses is kept for every fortress tracking devices that serves the user', function () {
    $this->get('/panel/register-a-user')
        ->assertOk()
        ->assertSessionHas(Guardian::getFortress('admin')->sessionKey('registered-devices'), fn (array $registered): bool => count($registered) === 1)
        ->assertSessionHas(Guardian::getDefaultFortress()->sessionKey('registered-devices'), fn (array $registered): bool => count($registered) === 1)
        ->assertSessionMissing(Guardian::getFortress('support')->sessionKey('registered-devices'));
});

test('a user registered from the console is kept for every fortress tracking devices that serves the user', function () {
    Artisan::command('register-a-user', fn () => registerAUser());

    $this->artisan('register-a-user')->assertSuccessful();

    expect(session(Guardian::getFortress('admin')->sessionKey('registered-devices'), []))->toHaveCount(1);
    expect(session(Guardian::getDefaultFortress()->sessionKey('registered-devices'), []))->toHaveCount(1);
    expect(session(Guardian::getFortress('support')->sessionKey('registered-devices'), []))->toBe([]);
});
