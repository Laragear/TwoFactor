---
name: enrolling-two-factor-users
description: "Enrolls users in two-factor authentication with laragear/two-factor: creating the shared secret, showing the QR code, confirming the first TOTP code, recovery codes, disabling 2FA and listening to its events. Use when building a 2FA settings page, enabling or disabling 2FA for a user, showing an authenticator app QR code, generating or regenerating recovery codes, or reacting to TwoFactorEnabled and TwoFactorRecoveryCodesDepleted."
---

# Enrolling users in two-factor authentication

Enrollment has two calls: `createTwoFactorAuth()` makes a shared secret, and `confirmTwoFactorAuth($code)` enables 2FA once the user proves the authenticator app holds that secret. The model must already use the contract and trait (skill `setting-up-two-factor`).

Protect the routes that run these calls with `2fa.confirm` (skill `protecting-routes-with-two-factor`). Otherwise anyone with a hijacked session can replace or remove the second factor.

## Enable

1. Create the secret and show it. `toQr()` returns an SVG string, `toUri()` the `otpauth://` URI, `toString()` the secret as text.

```php
use Illuminate\Http\Request;

public function prepareTwoFactor(Request $request)
{
    $secret = $request->user()->createTwoFactorAuth();

    return view('user.2fa', [
        'qr_code' => $secret->toQr(),
        'uri'     => $secret->toUri(),
        'string'  => $secret->toString(),
    ]);
}
```

2. Ask for a code from the authenticator app and confirm it. The method enables 2FA, makes recovery codes and returns `true` when the code is right. It returns `false` otherwise.

```php
public function confirmTwoFactor(Request $request)
{
    $request->validate(['code' => 'required|numeric']);

    if ($request->user()->confirmTwoFactorAuth($request->code)) {
        return $request->user()->getRecoveryCodes();
    }

    return back()->withErrors(['code' => 'Check the time of your device, or start again.']);
}
```

If the code fails, tell the user to check the device time zone, or call `createTwoFactorAuth()` again for a new secret.

`hasTwoFactorEnabled()` tells if a user is enrolled. For a user who is already enrolled, `confirmTwoFactorAuth()` only checks the code: it returns `true` for a valid code and `false` otherwise, and changes nothing.

## Recovery codes

Enabling 2FA generates the codes when `two-factor.recovery.enabled` is `true`. The default is ten codes of eight uppercase characters. Each works once, and the package spends one when the user sends it in place of a TOTP code.

Show them at least once after enrolling, and ask the user to store them offline.

```php
$codes = $request->user()->getRecoveryCodes();      // Collection of ['code', 'used_at']
$fresh = $request->user()->generateRecoveryCodes(); // Replaces the old batch
```

If a user spends every code without disabling 2FA, or recovery is off, a lost authenticator app locks them out. Provide another way back, such as an emailed signed URL.

### Custom recovery codes

Only do this with a reason. Register a generator once, in a service provider. It runs for each code and returns one string or integer; the package casts it to a string.

```php
use Illuminate\Support\Str;
use Laragear\TwoFactor\Models\TwoFactorAuthentication;

TwoFactorAuthentication::generateRecoveryCodesUsing(
    fn (int $length, int $iteration, int $amount) => Str::upper(Str::random($length))
);
```

Pass `null` to go back to the default.

## Disable

```php
public function disableTwoFactorAuth(Request $request)
{
    $request->user()->disableTwoFactorAuth();

    return 'Two-Factor Authentication has been disabled!';
}
```

This deletes the 2FA record, including the secret, recovery codes and safe devices. The user then logs in with credentials only.

## Events

Each event has a public `$user` property.

| Event | Fires when |
| --- | --- |
| `TwoFactorEnabled` | A user enabled 2FA. |
| `TwoFactorRecoveryCodesGenerated` | A user got a new batch of recovery codes. |
| `TwoFactorRecoveryCodesDepleted` | A user spent the last recovery code. Use it to mail a new batch or warn the user. |
| `TwoFactorDisabled` | A user disabled 2FA. |

They live in `Laragear\TwoFactor\Events`. They come in addition to the Laravel auth events. A wrong code at login also fires `Illuminate\Auth\Events\Failed` (skill `logging-in-with-two-factor`).

## Gotchas

- Call `createTwoFactorAuth()` before `confirmTwoFactorAuth()`. Without a created secret there is nothing to confirm against.
- Calling `createTwoFactorAuth()` on an enrolled user turns 2FA off and replaces the secret, recovery codes and safe devices. The old data is gone for good, so guard it with `2fa.confirm`.
- Recovery codes are case-sensitive and compared as strings. The default codes are uppercase.
- Do not log or flash the recovery codes outside the one page that shows them.
- `confirmTwoFactorAuth()` takes a string. Cast numeric input with `(string)` or pass the request value.
- Put `disableTwoFactorAuth()` behind `2fa.confirm`, so a stolen session cannot remove the second factor.
