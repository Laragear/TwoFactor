<?php

namespace Laragear\TwoFactor\Rules;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Arr;
use Laragear\TwoFactor\Contracts\TwoFactorAuthenticatable;

use function is_int;
use function is_string;

/**
 * @internal
 */
class Totp
{
    /**
     * Create a new "totp code" rule instance.
     */
    public function __construct(protected ?Authenticatable $user = null)
    {
        //
    }

    /**
     * Validate that an attribute is a valid Two-Factor Authentication TOTP code.
     */
    public function validate(string $attribute, mixed $value, array $parameters): bool
    {
        // JSON requests may send the code as an integer.
        return (is_string($value) || is_int($value))
            && $this->user instanceof TwoFactorAuthenticatable
            && $this->user->validateTwoFactorCode((string) $value, Arr::first($parameters) !== 'code');
    }
}
