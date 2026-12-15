<?php

namespace Datalogix\GuardianDevices;

use Datalogix\Guardian\Events\LoggedIn;
use Datalogix\Guardian\Events\ServingGuardian;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Plugins\RegistersPluginFiles;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Datalogix\GuardianDevices\Support\KnownDevices;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class DevicesServiceProvider extends ServiceProvider
{
    use RegistersPluginFiles;

    /**
     * The fortress whose route the request is on, set by `Guardian::serving()`.
     */
    protected const SERVING_FORTRESS_ATTRIBUTE = 'guardian.devices.serving-fortress';

    /**
     * Of laravel-guardian-invitations, by its name: neither package requires the other.
     */
    protected const INVITATION_ACCEPTED_EVENT = 'Datalogix\GuardianInvitations\Events\InvitationAccepted';

    public function register(): void
    {
        $this->registerPluginFiles('guardian-devices', dirname(__DIR__));

        Guardian::registerAccountEvents(DeviceAccountEvent::class);
    }

    public function boot(): void
    {
        $this->app->booted(function (): void {
            if (DevicesPlugin::enabledAnywhere()) {
                $this->trackDevices();
            }
        });
    }

    protected function trackDevices(): void
    {
        // Right after the login is recorded, before the `afterLogin()` callbacks: one throwing must not lose it.
        Event::listen(LoggedIn::class, function (LoggedIn $event): void {
            if (($event->login->context['new_device'] ?? false) === true && $event->user instanceof Model && DevicesPlugin::enabledFor($event->fortress)) {
                $event->fortress->recordAccountEvent($event->user, DeviceAccountEvent::LoggedInFromNewDevice);
            }
        });

        Guardian::serving(fn (ServingGuardian $event) => request()->attributes->set(static::SERVING_FORTRESS_ATTRIBUTE, $event->fortress));

        Event::listen(Registered::class, function (Registered $event): void {
            if ($event->user instanceof Model) {
                foreach ($this->fortressesRegistering($event->user) as $fortress) {
                    app(KnownDevices::class)->recordRegistration($fortress, $event->user);
                }
            }
        });

        // Like registering: the browser that chose the password is not a new device to log in from.
        Event::listen(static::INVITATION_ACCEPTED_EVENT, fn (object $event) => app(KnownDevices::class)->recordRegistration($event->fortress, $event->user));
    }

    /**
     * The fortress of the route registering the user, when it serves that user. Elsewhere, like an admin panel of
     * the application, the console or a job, the current fortress is only the default: every fortress with the
     * plugin serving the user, so the one the user logs in on knows the browser that created the account.
     *
     * @return array<int, Fortress>
     */
    protected function fortressesRegistering(Model $user): array
    {
        $serving = request()->attributes->get(static::SERVING_FORTRESS_ATTRIBUTE);

        if ($serving instanceof Fortress && $serving->hasUser($user)) {
            return [$serving];
        }

        return array_values(array_filter(
            Guardian::getFortresses(),
            fn (Fortress $fortress): bool => DevicesPlugin::enabledFor($fortress) && $fortress->hasUser($user),
        ));
    }
}
