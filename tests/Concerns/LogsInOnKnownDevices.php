<?php

namespace Datalogix\GuardianDevices\Tests\Concerns;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * For tests of the known devices: logs in with the password `secret123` and reads the cookie of the devices.
 * Needs `Event::fake([AccountEventRecorded::class])` before logging in.
 */
trait LogsInOnKnownDevices
{
    protected function login(User $user): void
    {
        app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);
        Guardian::auth()->logout();
    }

    protected function devicesCookie(): ?Cookie
    {
        return collect(app('cookie')->getQueuedCookies())->first(fn (Cookie $cookie): bool => str_ends_with($cookie->getName(), '_devices'));
    }

    /**
     * Sends back the cookie queued by the last login, like the browser would.
     */
    protected function fromTheSameBrowser(): void
    {
        $cookie = $this->devicesCookie();
        $this->assertNotNull($cookie, 'No devices cookie was queued.');

        $this->app['request']->cookies->set($cookie->getName(), $cookie->getValue());
    }

    protected function assertNewDeviceEvents(int $times, ?User $user = null): void
    {
        $this->assertCount($times, Event::dispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event): bool => (! $user instanceof User || $event->user->is($user))
            && $event->type === DeviceAccountEvent::LoggedInFromNewDevice));
    }
}
