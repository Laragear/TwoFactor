# Configuration reference

Every key of `config/two-factor.php`. Publish the file with the tag `config`.

## Contents
- Cache store
- Recovery
- Safe devices
- Rate limit
- Confirmation middleware
- Login helper
- Secret length
- TOTP and issuer
- QR code

## Cache store

```php
'cache' => [
    'store' => null,
    'prefix' => '2fa.code',
],
```

RFC 6238 says a one-time password must not be usable twice, even inside its time window. The package marks each used code in the cache, so the same code is refused the second time. The mark is atomic: when two requests send the same code at once, only one passes.

- `store`: the cache store. `null` uses the default store. Use a store shared by all servers (Redis, database, Memcached), never `array` or `file` on several servers.
- `prefix`: the prefix of the cache keys. Change it only on a key collision.

## Recovery

```php
'recovery' => [
    'enabled' => true,
    'codes' => 10,
    'length' => 8,
],
```

- `enabled`: generate recovery codes when 2FA is enabled. If you set `false`, give users another way back in, such as an emailed signed URL that disables 2FA.
- `codes`: how many codes to generate.
- `length`: the length of each code. Ten codes of eight characters fit most apps.

## Safe devices

```php
'safe_devices' => [
    'enabled' => false,
    'cookie' => '_2fa_remember',
    'max_devices' => 3,
    'expiration_days' => 14,
],
```

When enabled, a device that passes a code can skip the code on later logins. The cookie `cookie` holds a random token. The database holds only its SHA-256 hash.

- `enabled`: off by default.
- `cookie`: the cookie name.
- `max_devices`: the most devices kept per user. A new device pushes out the oldest.
- `expiration_days`: how long a device stays safe.

More devices and longer expiry make 2FA weaker. Disabling 2FA always flushes the list. See the skill `logging-in-with-two-factor` for how a device is added.

## Rate limit

```php
'rate_limit' => [
    'max_attempts' => null,
    'decay_seconds' => 60,
],
```

The limit is off while `max_attempts` is `null`. Set a number to turn it on. Codes at login are counted per user. After `max_attempts` codes, every code is refused, even a correct one, until `decay_seconds` pass. A correct code clears the count. The limit uses the app rate limiter, with the key `two-factor|{user class}|{user id}`. A safe device skips the limit.

## Confirmation middleware

```php
'confirm' => [
    'key' => '_2fa',
    'time' => 60 * 3,
],
```

- `key`: the session key that holds the confirmation.
- `time`: minutes the confirmation lasts. Use `INF` to remember it for the whole session.

Used by the `2fa.confirm` middleware. See the skill `protecting-routes-with-two-factor`.

## Login helper

```php
'login' => [
    'view' => 'two-factor::login',
    'key' => '_2fa_login',
    'flash' => true,
],
```

- `view`: the Blade view that asks for the code.
- `key`: the session key that holds the login credentials between the two requests.
- `flash`: `true` keeps the credentials for the next request only. Set `false` for Livewire or Inertia, which may send another request before the code. With `false` the credentials stay in the session until the login ends, so keep the session short-lived.

## Secret length

```php
'secret_length' => 20,
```

The length in bytes of the shared secret. 20 bytes is 160 bits, as RFC 4226 recommends. Use 16 or 20. Other lengths may break some authenticator apps.

## TOTP and issuer

```php
'issuer' => env('OTP_TOTP_ISSUER'),
'totp' => [
    'digits' => 6,
    'seconds' => 30,
    'window' => 1,
    'algorithm' => 'sha1',
],
```

- `issuer`: the name in the authenticator app. Falls back to `app.name`.
- `digits`: digits in a code.
- `seconds`: how long a code lasts.
- `window`: extra periods accepted before and after the current one.
- `algorithm`: a hash algorithm the system supports.

The values go into the `otpauth://` URI, URL-encoded:

```
otpauth://totp/Laravel%30taylor%40laravel.com?secret=...&issuer=Laravel&label=...&algorithm=SHA1&digits=6&period=30
```

Each 2FA record stores its own copy. A config change affects only new secrets.

## QR code

```php
'qr_code' => [
    'size' => 400,
    'margin' => 4,
],
```

The size and margin of the SVG that `toQr()` returns.
