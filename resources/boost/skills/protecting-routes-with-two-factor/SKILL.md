---
name: protecting-routes-with-two-factor
description: "Protects routes with laragear/two-factor: the 2fa.enabled middleware that forces users to enroll, the 2fa.confirm middleware that asks for a fresh TOTP code before a sensitive action, the confirm controller and view, and the totp validation rule. Use when guarding settings, API tokens, billing or admin routes with 2FA, asking the user to re-enter an authenticator code, forcing 2FA enrollment, or validating a code in a form request."
---

# Protecting routes with two-factor authentication

The package registers two route middleware aliases, `2fa.enabled` and `2fa.confirm`, and a validation rule, `totp`.

Both middleware act only on a user whose model implements the `TwoFactorAuthenticatable` contract. For any other user they let the request pass.

| Alias | Question it answers | Fails with |
| --- | --- | --- |
| `2fa.enabled` | Did the user enroll in 2FA? | Redirect to route `2fa.notice`, or JSON 403 |
| `2fa.confirm` | Did the user enter a code recently? | Redirect to route `2fa.confirm`, or JSON 403 |

`2fa.confirm` lets a user without 2FA through. Put `2fa.enabled` before it to make 2FA mandatory.

## Require 2FA

Users with 2FA off go to the route named `2fa.notice`. Pass another route name as the first parameter.

```php
Route::get('system/settings', fn () => view('settings'))->middleware('2fa.enabled');

Route::get('admin', fn () => view('admin'))->middleware('2fa.enabled:my.notice.route');
```

Define the notice route. The packaged view takes an optional `url` that links to your enrollment page:

```php
Route::view('two-factor-needed', 'two-factor::notice', [
    'url' => url('settings/2fa'),
])->name('2fa.notice');
```

## Confirm 2FA

Like `password.confirm`, `2fa.confirm` sends the user to a form for a TOTP or recovery code. After a valid code the user is remembered for `two-factor.confirm.time` minutes (3 hours by default) in the session key `two-factor.confirm.key`.

```php
Route::get('api/token', fn () => view('token'))->middleware('2fa.enabled', '2fa.confirm');
Route::post('api/token/delete', fn () => back())->middleware('2fa.enabled', '2fa.confirm');
```

Define the two receiving routes with the packaged controller and view. The GET route must be named `2fa.confirm`, or the name you pass to the middleware. The POST route needs no name.

```php
use Laragear\TwoFactor\Http\Controllers\ConfirmTwoFactorCodeController;

Route::get('2fa-confirm', [ConfirmTwoFactorCodeController::class, 'form'])->name('2fa.confirm');
Route::post('2fa-confirm', [ConfirmTwoFactorCodeController::class, 'confirm']);
```

The controller requires the `auth` middleware, reads the input `2fa_code`, and allows 60 confirm attempts per minute before it answers HTTP 429. After success it redirects to the intended URL, or answers JSON when the request wants JSON. The view shows validation errors.

Set the confirmation time and key in `config/two-factor.php` (skill `setting-up-two-factor`, `references/configuration.md`).

### Force confirmation

To ask for a code every time, even right after a confirmation, pass `force` or `true` as the first or second parameter.

```php
Route::get('api/token', fn () => view('token'))->middleware('2fa.enabled', '2fa.confirm:force');

Route::get('api/important-token', fn () => view('token'))
    ->middleware('2fa.enabled', '2fa.confirm:my-redirect-route-name,true');
```

## Validation

The `totp` rule checks a code for the authenticated user. It passes only when the user is authenticated, uses 2FA, and the code is a valid TOTP code or an unused recovery code.

```php
public function checkTotp(Request $request)
{
    $request->validate([
        'code' => 'totp',
    ]);

    // ...
}
```

Use `totp:code` to refuse recovery codes. The error text is the translation `two-factor::validation.totp_code`.

## Gotchas

- Write `2fa.enabled`. No other alias exists to require 2FA.
- Name the GET confirm route `2fa.confirm` or pass its name to the middleware. A missing route name throws a `RouteNotFoundException`.
- `2fa.confirm` needs a session. Do not use it on stateless token routes. JSON requests get a 403 until the user confirms in a session.
- Use `2fa.confirm` before `createTwoFactorAuth()` and `disableTwoFactorAuth()` routes (skill `enrolling-two-factor-users`).
- `two-factor.confirm.time` is in minutes. `INF` remembers the confirmation for the whole session.
- A valid code is single-use. Sending the same code twice within its window fails the second time.
