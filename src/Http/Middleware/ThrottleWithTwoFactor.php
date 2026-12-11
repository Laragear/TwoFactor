<?php

namespace Laragear\TwoFactor\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\DateFactory;
use Laragear\TwoFactor\Contracts\TwoFactorAuthenticatable as TwoFactor;

use function array_map;
use function array_pad;
use function explode;
use function is_string;
use function trans;
use function url;

class ThrottleWithTwoFactor
{
    /**
     * The default key to flag the user has being actively throttled.
     *
     * @const string
     */
    public const THROTTLED_KEY = 'throttled';

    /**
     * The default key to check when the rate limiter should be bypassed after confirming.
     *
     * @const string
     */
    public const EXPIRES_AT_KEY = 'expires_at';

    /**
     * The callback used to generate the rate limiter key.
     *
     * @var \Closure(\Illuminate\Http\Request): string
     */
    public static Closure $key;

    /**
     * A callback that should be used to determine if the request should be throttled or not.
     *
     * @var \Closure(\Illuminate\Http\Request, \Laragear\TwoFactor\Http\Middleware\ThrottleWithTwoFactor): bool
     */
    public static Closure $shouldThrottle;

    /**
     * Create a new middleware instance.
     */
    public function __construct(
        protected Repository $config,
        protected ResponseFactory $factory,
        protected RateLimiter $limiter,
        protected DateFactory $date,
    ) {
        // ...
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();

        $sessionKey = $this->config->get('two-factor.throttle.session_key');

        if ($user instanceof TwoFactor && $user->hasTwoFactorEnabled() && $this->isThrottling($request, $sessionKey)) {
            // Once throttled, the user must confirm the code before continuing.
            if ($request->session()->has($sessionKey.'.'.self::THROTTLED_KEY)) {
                return $this->throttleUser($request, $sessionKey);
            }

            $key = $this->getRateLimiterKey($request);

            [$tries, $decay] = $this->parseConfiguredAttempts();

            if ($this->limiter->tooManyAttempts($key, $tries)) {
                return $this->throttleUser($request, $sessionKey);
            }

            $this->limiter->hit($key, $decay);
        }

        return $next($request);
    }

    /**
     * Checks if the request should be throttled, is not the confirmation itself, and has no bypass.
     */
    protected function isThrottling(Request $request, string $sessionKey): bool
    {
        if (! (static::$shouldThrottle)($request, $this)) {
            return false;
        }

        // The confirmation route must be always reachable, or the user could never confirm.
        if ($request->url() === url()->route($this->config->get('two-factor.throttle.route'))) {
            return false;
        }

        // The user confirmed the code and the bypass timestamp has not expired yet.
        return $request->session()->get($sessionKey.'.'.self::EXPIRES_AT_KEY, 0) < $this->date->now()->getTimestamp();
    }

    /**
     * Parses the attempts configuration.
     *
     * @return array{0: int, 1: int}
     */
    protected function parseConfiguredAttempts(): array
    {
        $values = $this->config->get('two-factor.throttle.enabled');

        $values = is_string($values)
            ? explode(',', $values, 2)
            : $this->config->get('two-factor.throttle.tries');

        return array_map('intval', array_pad($values, 2, 60));
    }

    /**
     * Throttles the user, setting a flag in the session and redirecting him to an especial route.
     */
    protected function throttleUser(Request $request, string $sessionKey): RedirectResponse|JsonResponse
    {
        $request->session()->put($sessionKey.'.'.static::THROTTLED_KEY, true);

        return $request->expectsJson()
            ? $this->factory->json(['message' => trans('two-factor::messages.required')], 403)
            : $this->factory->redirectGuest(url()->route($this->config->get('two-factor.throttle.route')));
    }

    /**
     * Clear the attempts for the given user.
     */
    public function clearAttempts(Request $request): void
    {
        $this->limiter->clear($this->getRateLimiterKey($request));
    }

    /**
     * Returns the key to use with the Rate Limiter.
     */
    protected function getRateLimiterKey(Request $request): string
    {
        return $this->config->get('two-factor.throttle.prefix', 'totp.throttle').(static::$key)($request);
    }
}
