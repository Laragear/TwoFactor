<?php

namespace Laragear\TwoFactor\Models\Concerns;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

use function hash_equals;
use function is_int;
use function now;
use function strtoupper;

trait HandlesRecoveryCodes
{
    /**
     * The custom generator to make recovery codes.
     *
     * @var (callable(int, int, int): \Illuminate\Support\Collection<int, int|string>)|null
     */
    protected static $generator = null;

    /**
     * Returns if there are Recovery Codes available.
     */
    public function containsUnusedRecoveryCodes(): bool
    {
        return (bool) $this->recovery_codes?->contains('used_at', '==', null);
    }

    /**
     * Returns the key of the not-used Recovery Code.
     */
    protected function getUnusedRecoveryCodeIndex(string $code): int|null|bool
    {
        $found = false;

        // Every code is compared (no early exit) in constant time, ignoring case.
        foreach ($this->recovery_codes ?? [] as $index => $recovery) {
            if (hash_equals(strtoupper((string) $recovery['code']), strtoupper($code)) && $recovery['used_at'] === null) {
                $found = $found === false ? $index : $found;
            }
        }

        return $found;
    }

    /**
     * Sets a Recovery Code as used.
     */
    public function setRecoveryCodeAsUsed(string $code): bool
    {
        $index = $this->getUnusedRecoveryCodeIndex($code);

        if (! is_int($index)) {
            return false;
        }

        $this->recovery_codes = $this->recovery_codes->put($index, [
            'code' => $this->recovery_codes[$index]['code'],
            'used_at' => now(),
        ]);

        return true;
    }

    /**
     * Registers a callback to generate recovery codes.
     *
     * @param  (callable(int $length, int $iteration, int $amount): \Illuminate\Support\Collection<int, int|string>)|null  $callback
     */
    public static function generateRecoveryCodesUsing(?callable $callback = null): void
    {
        static::$generator = $callback;
    }

    /**
     * Generates a new batch of Recovery Codes.
     */
    public static function generateRecoveryCodes(int $amount, int $length): Collection
    {
        $generator = static::$generator ?? static function ($length): string {
            return strtoupper(Str::random($length));
        };

        return Collection::times($amount, static function (int $iteration) use ($generator, $amount, $length): array {
            return [
                'code' => (string) $generator($length, $iteration, $amount),
                'used_at' => null,
            ];
        });
    }
}
