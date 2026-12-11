<?php

namespace Laragear\TwoFactor\Http\Controllers;

use Closure;
use Illuminate\Contracts\Config\Repository as ConfigContract;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Laragear\TwoFactor\Http\Middleware\ThrottleWithTwoFactor;

use function now;
use function trans;

class ThrottlesTwoFactorCodeController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(protected ConfigContract $config)
    {
        $this->middleware('auth');
        $this->middleware('throttle:60,1')->only('confirm');
        $this->middleware(function (Request $request, Closure $next) {
            if ($request->session()->has($this->getThrottleValuePath())) {
                return $next($request);
            }

            // If the user is not being throttled, we will throw an "HTTP 404 Not found" response.
            throw new HttpResponseException(new Response('', 404));
        });
    }

    /**
     * Return the value used to check if the user should or not be throttled.
     */
    protected function getThrottleValuePath(): string
    {
        return $this->config->get('two-factor.throttle.session_key').'.'.ThrottleWithTwoFactor::THROTTLED_KEY;
    }

    /**
     * Display the TOTP code confirmation view.
     */
    public function form(ResponseFactory $factory): Response
    {
        return $factory->view('two-factor::confirm');
    }

    /**
     * Confirm the given user's TOTP code.
     */
    public function confirm(
        Request $request,
        ResponseFactory $factory,
        ThrottleWithTwoFactor $throttle
    ): RedirectResponse|JsonResponse {
        $request->validate(['2fa_code' => 'required|totp']);

        $sessionKey = $this->config->get('two-factor.throttle.session_key');

        // Stop throttling the user for the lifetime, and start counting from zero.
        $request->session()->forget($this->getThrottleValuePath());
        $request->session()->put(
            $sessionKey.'.'.ThrottleWithTwoFactor::EXPIRES_AT_KEY,
            now()->addMinutes($this->config->get('two-factor.throttle.lifetime'))->getTimestamp()
        );

        $throttle->clearAttempts($request);

        return $request->wantsJson()
            ? $factory->json(['message' => trans('two-factor::messages.success')])
            : $factory->redirectToIntended();
    }
}
