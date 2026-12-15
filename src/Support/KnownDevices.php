<?php

namespace Datalogix\GuardianDevices\Support;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\Security\KeyedHash;
use Datalogix\GuardianDevices\DevicesPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Session;

/**
 * The browsers each user logged in from, kept in a cookie of the browser itself, for the fortresses with the plugin.
 */
class KnownDevices
{
    /**
     * The users one browser remembers: the cookie stays small.
     */
    public const MAX_USERS = 10;

    /**
     * The longest most browsers keep a cookie (Chrome caps it at 400 days).
     */
    public const LIFETIME_DAYS = 400;

    /**
     * Remembers the browser, on a fortress with the plugin: whether it was new to the user. The caller records
     * `DeviceAccountEvent::LoggedInFromNewDevice`, once the login itself is.
     */
    public function recordLogin(Fortress $fortress, Model $user): bool
    {
        $fingerprints = $this->fingerprints($fortress, $user);
        // Pulled even from a browser already known, so it is not left in the session for a later login.
        $wasRegistered = $this->pullRegistered($fortress, $fingerprints);
        $isNew = array_intersect($fingerprints, $this->known($fortress)) === [] && ! $wasRegistered;

        $this->remember($fortress, $fingerprints);

        return $isNew;
    }

    /**
     * Called on Laravel's `Registered` event: the browser that created the account is not a new device, even when
     * logging in ends in a later request, like after an authentication step.
     *
     * Until the user is logged in on it, the browser is only known in its session: one that creates
     * the account of someone else, like an admin, is not theirs, and that user never logs in on it.
     */
    public function recordRegistration(Fortress $fortress, Model $user): void
    {
        if (! DevicesPlugin::enabledFor($fortress) || ! $fortress->hasUser($user)) {
            return;
        }

        $authenticated = $fortress->user();

        if ($authenticated instanceof Model && $authenticated->is($user)) {
            $this->remember($fortress, $this->fingerprints($fortress, $user));

            return;
        }

        $fingerprint = $this->fingerprints($fortress, $user)[0];
        $registered = Session::get($this->registeredSessionKey($fortress), []);

        Session::put($this->registeredSessionKey($fortress), array_slice([$fingerprint, ...array_diff($registered, [$fingerprint])], 0, static::MAX_USERS));
    }

    /**
     * With every key: the account may have been created before the key was rotated.
     *
     * @param  non-empty-array<int, string>  $fingerprints
     */
    protected function pullRegistered(Fortress $fortress, array $fingerprints): bool
    {
        $registered = Session::get($this->registeredSessionKey($fortress), []);

        if (array_intersect($fingerprints, $registered) === []) {
            return false;
        }

        Session::put($this->registeredSessionKey($fortress), array_values(array_diff($registered, $fingerprints)));

        return true;
    }

    /**
     * @param  non-empty-array<int, string>  $fingerprints
     */
    protected function remember(Fortress $fortress, array $fingerprints): void
    {
        // Stored again with the current key, so the browser is still known once the previous keys are dropped.
        $known = array_slice([$fingerprints[0], ...array_diff($this->known($fortress), $fingerprints)], 0, static::MAX_USERS);

        Cookie::queue(Cookie::make(
            $this->cookieName($fortress),
            implode('.', $known),
            static::LIFETIME_DAYS * 1440,
            secure: config('session.secure') ?? request()->isSecure(),
        ));
    }

    /**
     * With the cookie queued in this request: the browser has not sent it back yet.
     *
     * @return array<int, string>
     */
    protected function known(Fortress $fortress): array
    {
        $cookie = Cookie::queued($this->cookieName($fortress))?->getValue() ?? request()->cookie($this->cookieName($fortress));

        return is_string($cookie) && $cookie !== '' ? explode('.', $cookie) : [];
    }

    /**
     * Keyed, so the cookie does not say who logged in. The first with the current key, then with each of
     * `app.previous_keys`: rotating the key does not make every browser new.
     *
     * @return non-empty-array<int, string>
     */
    protected function fingerprints(Fortress $fortress, Model $user): array
    {
        $key = implode('|', [$fortress->getGuard(), $user->getMorphClass(), UserAttributes::keyOf($user)]);

        return array_values(array_unique(array_map(fn (string $hash): string => substr($hash, 0, 20), KeyedHash::makeAll($key))));
    }

    protected function cookieName(Fortress $fortress): string
    {
        return "guardian_{$fortress->getId()}_devices";
    }

    protected function registeredSessionKey(Fortress $fortress): string
    {
        return $fortress->sessionKey('registered-devices');
    }
}
