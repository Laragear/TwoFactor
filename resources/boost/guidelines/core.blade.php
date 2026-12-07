# Laragear Two-Factor

`laragear/two-factor` adds TOTP two-factor authentication (authenticator apps and recovery codes) to Eloquent models. A model uses the `TwoFactorAuthenticatable` contract and the `TwoFactorAuthentication` trait.

## Rules

- Log users in with `Laragear\TwoFactor\Facades\Auth2FA::attempt()`. Plain `Auth::attempt()` never asks for the code.
- Put `throttle` middleware on the login route. Set `two-factor.rate_limit.max_attempts` to also limit wrong codes per user. It is off by default.
- Put `2fa.confirm` on the routes that call `createTwoFactorAuth()` and `disableTwoFactorAuth()`.

## Skills

Activate the skill that matches the task:

- `setting-up-two-factor`: install, migration, config, label, translations.
- `enrolling-two-factor-users`: secret, QR code, confirm, recovery codes, disable, events.
- `logging-in-with-two-factor`: login helper, rate limit, safe devices.
- `protecting-routes-with-two-factor`: `2fa.enabled`, `2fa.confirm`, `totp` rule.
