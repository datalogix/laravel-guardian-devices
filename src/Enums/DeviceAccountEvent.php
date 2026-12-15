<?php

namespace Datalogix\GuardianDevices\Enums;

use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Enums\Concerns\HasSecurityEventDefaults;

enum DeviceAccountEvent: string implements SecurityEventType
{
    use HasSecurityEventDefaults;

    case LoggedInFromNewDevice = 'logged_in_from_new_device';

    /**
     * The login already says it, with `new_device` in its details.
     */
    public function isKeptByDefault(): bool
    {
        return false;
    }

    public function isSecurityEvent(): bool
    {
        return true;
    }

    public function describe(array $details = []): string
    {
        return __('Logged in from a new device');
    }

    public function label(): string
    {
        return __('New login to your account');
    }

    public function lines(array $details = []): array
    {
        return [__('Your account was just logged in to from a device it was never logged in from.')];
    }

    /**
     * Known only by a cookie of the browser: every user would get one on the first login once devices are tracked,
     * and again from each browser that lost it.
     */
    public function isNotifiedByDefault(): bool
    {
        return false;
    }

    public function isRecoverableByPasswordReset(): bool
    {
        return true;
    }
}
