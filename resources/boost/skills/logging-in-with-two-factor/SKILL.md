---
name: logging-in-with-two-factor
description: "Logs users in with laragear/two-factor: the Auth2FA login helper, the 2FA code form, wrong-code rate limit, the Failed event, safe devices that skip the code, and the TwoFactor::hasCode callback for Auth::attemptWhen. Use when building or fixing a login controller that asks for a 2FA or TOTP code, adding a remember this device option, throttling login, or when a user cannot pass the 2FA code form."
---

# Logging in with two-factor authentication

Use `Auth2FA::attempt()` in place of `Auth::attempt()`. The helper checks the credentials. If the user has 2FA enabled and no valid code came with the request, it stops and shows the code form. The user sends the code to the same route, and the helper logs them in. Users without 2FA log in as usual.

## The login controller

The same route handles both requests. Validate the credentials only on the first one, because the second one carries just the code. The helper keeps the credentials from the first request, encrypted, in the session.

```php
use Illuminate\Http\Request;
use Laragear\TwoFactor\Facades\Auth2FA;

public function login(Request $request)
{
    if ($request->isNotFilled('2fa_code')) {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);
    }

    $attempt = Auth2FA::attempt($request->only('email', 'password'), $request->filled('remember'));

    if ($attempt) {
        return redirect()->home();
    }

    return back()->withErrors(['email' => 'There is no existing user for these credentials']);
}
```

Always put `throttle` middleware on the login route. It limits the first step (credentials), which the 2FA rate limit does not cover.

```php
Route::post('login', [LoginController::class, 'login'])->middleware('throttle:10,1');
```

## Rate limit

Codes are counted per user, not per IP. The limit is off by default: `two-factor.rate_limit.max_attempts` is `null`. Set a number, like `5`, and after that many codes every code is refused, even a correct one, until `decay_seconds` (60 by default) pass. A correct code clears the count. A safe device skips the limit. See the skill `setting-up-two-factor` for the config.

When a wrong code arrives, the helper fires `Illuminate\Auth\Events\Failed` with the guard name, the user and the credentials. Listen to it for audit logs or alerts. A request that has no code does not fire it.

```php
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Event;

Event::listen(Failed::class, fn (Failed $event) => logger()->warning('Failed login', ['user' => $event->user?->getAuthIdentifier()]));
```

## Customize the helper

Chain these before `attempt()`:

| Method | Effect |
| --- | --- |
| `guard($guard)` | The guard to use. Defaults to the default guard. It must be a session guard. |
| `view($view)` | The view that asks for the code. |
| `redirect($route)` | Redirect to a route instead of rendering a view. |
| `message($message)` | The error text for a wrong or missing code. |
| `input($input)` | The request input that holds the code. Defaults to `2fa_code`. |
| `sessionKey($key)` | The session key for the flashed credentials. Defaults to `_2fa_login`. |

```php
Auth2FA::message('You need 2FA set up to access this area')
    ->redirect('/auth/two-factor-needed')
    ->input('2fa-code')
    ->attempt($request->only('email', 'password'), $request->filled('remember'));
```

Scaffolds such as Breeze, Fortify, Jetstream, Livewire or Inertia have their own login flow. Change that flow to call the helper, and read their documentation first.

### Closures in credentials

Credentials may hold a closure, such as `fn ($query) => $query->where('active', true)`. A closure cannot be stored in the session, so the helper drops it before flashing. Pass the same credentials, closure included, on every `attempt()` call, including the one that carries the code.

## Without the helper

`Auth::attemptWhen()` with `TwoFactor::hasCode()` checks the code and returns `false` when it is missing or wrong. You must then show the form yourself.

```php
use Illuminate\Support\Facades\Auth;
use Laragear\TwoFactor\TwoFactor;

$attempt = Auth::attemptWhen([/* credentials */], TwoFactor::hasCode(), $request->filled('remember'));
```

`TwoFactor::hasCodeOrFails()` does the same but throws a validation exception that the framework turns into a redirect with errors. It takes the input name and a message. Both callbacks use the same rate limit as the helper.

## Safe devices

With `two-factor.safe_devices.enabled` set to `true`, a user who sends the input `safe_device` along with a valid code is remembered. A cookie (`two-factor.safe_devices.cookie`) holds a random token. The database holds only its SHA-256 hash. While the cookie is valid, that device skips the code. The default list keeps 3 devices for 14 days.

The default login view has no `safe_device` field. Publish the views (tag `views`) and add a checkbox named `safe_device`.

To know if the current request skipped the code, ask the user:

```php
if ($request->user()->wasTwoFactorBypassedBySafeDevice()) {
    // Ask for the code again before a sensitive action.
}
```

The flag is set only during the login request. For later requests use `2fa.confirm` (skill `protecting-routes-with-two-factor`).

## Security

The helper flashes the credentials, encrypted, in the session for the next request. If that is not acceptable, build your own flow. One option is to use `2fa.confirm` on the whole site and set `two-factor.confirm.time` to `INF`.

## Gotchas

- Do not call `Auth::attempt()` for users who may have 2FA. It never asks for the code.
- Do not validate `email` and `password` as required on the request that carries the code. The helper restores them from the session.
- With `two-factor.login.flash` set to `false` (Livewire, Inertia), the credentials stay in the session until the login ends.
- With the rate limit on, a correct code is still refused while the user is limited. The form shows the normal invalid-code message. Tell users to wait for the decay time.
- The rate limit uses the cache. Use a shared cache store when you run several servers.
- Limit the credentials step with route `throttle` middleware and the code step with `two-factor.rate_limit`. They are separate limits.
- Do not use a cookie value as proof of 2FA in your own code. Use `isSafeDevice($request)`.
