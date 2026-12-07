<?php

namespace Laragear\TwoFactor\Models\Concerns;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

trait HandlesSafeDevices
{
    /**
     * Returns the timestamp of the Safe Device.
     */
    public function getSafeDeviceTimestamp(#[\SensitiveParameter] ?string $token = null): ?Carbon
    {
        if (! $token) {
            return null;
        }

        $hash = hash('sha256', $token);

        // Devices saved before the tokens were hashed have no "hashed" flag, so we compare them as they are.
        // The flag stops a leaked hash from being used as the token of a legacy device.
        $device = $this->safe_devices?->first(
            static fn (array $device): bool => ($device['hashed'] ?? false)
                ? hash_equals($device['2fa_remember'], $hash)
                : hash_equals($device['2fa_remember'], $token)
        );

        return $device ? Carbon::createFromTimestamp($device['added_at']) : null;
    }

    /**
     * Generates a Device token to bypass Two-Factor Authentication.
     */
    public static function generateDefaultTwoFactorRemember(): string
    {
        return Str::random(100);
    }
}
