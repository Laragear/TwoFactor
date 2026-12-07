---
name: setting-up-two-factor
description: "Installs and configures laragear/two-factor, TOTP two-factor authentication (2FA) for Laravel with authenticator apps. Use when adding 2FA to a Laravel app, installing the package, adding the TwoFactorAuthenticatable contract to a User model, running the two-factor migration, changing config/two-factor.php, the TOTP label or issuer, the table name or morph key type, translations, or checking Octane support."
---

# Setting up laragear/two-factor

The package adds a contract that marks a model as using 2FA, a model that stores the TOTP data, a login helper with a form, two route middleware and a `totp` validation rule. It needs no new guard and no global middleware.

Requirements: PHP 8.3 or later, Laravel 12 or later.

## Steps

1. Require the package and publish its files. `two-factor:install` publishes the migration, config, views and translations. Pass `--force` to overwrite published files.

```shell
composer require laragear/two-factor
php artisan two-factor:install
```

2. Edit the published migration before you run it if you need extra columns, a different morph key type or another table name. Read [references/migration.md](references/migration.md) for that. Then migrate.

```shell
php artisan migrate
```

3. Add the contract and the trait to every model that can use 2FA, usually `User`.

```php
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laragear\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Laragear\TwoFactor\TwoFactorAuthentication;

class User extends Authenticatable implements TwoFactorAuthenticatable
{
    use TwoFactorAuthentication;
}
```

The contract identifies the model. The trait implements the methods. The middleware and the login helper skip any user model without the contract.

4. Next steps: enroll users with the skill `enrolling-two-factor-users`, then log them in with `logging-in-with-two-factor`.

## Configuration

Publish `config/two-factor.php` only when you change a default:

```shell
php artisan vendor:publish --provider="Laragear\TwoFactor\TwoFactorServiceProvider" --tag="config"
```

Read [references/configuration.md](references/configuration.md) when you change a key. It lists every key, its default and its effect. The keys are `cache`, `recovery`, `safe_devices`, `rate_limit`, `confirm`, `login`, `secret_length`, `issuer`, `totp`, `qr_code`.

## Custom TOTP label

The authenticator app shows `issuer:identifier`. Override both on the model. Both must return a non-empty string, or `createTwoFactorAuth()` throws `InvalidArgumentException`.

```php
public function getTwoFactorIssuer(): string
{
    return request()->getHost();
}

public function getTwoFactorUserIdentifier(): string
{
    return request()->getHost() === 'admin.myapp.com'
        ? $this->getAttribute('name')
        : $this->getAttribute('email');
}
```

The defaults are the `two-factor.issuer` config (env `OTP_TOTP_ISSUER`, else `app.name`) and the model `email`.

## Translations

The package ships English lines under the `two-factor::` namespace (`messages`, `validation`). The `totp` rule and the login form use them. To translate, publish them to `lang/vendor/two-factor`:

```shell
php artisan vendor:publish --provider="Laragear\TwoFactor\TwoFactorServiceProvider" --tag="translations"
```

```php
session()->flash('message', trans('two-factor::messages.success'));
```

Views publish with the tag `views` to `resources/views/vendor/two-factor`.

## Laravel Octane

The package is safe with Octane: no singleton keeps a stale application, config or request instance, and nothing writes a static property during a request. The only statics are the recovery-code generator and the table customization. Set them in a service provider, never inside a request.

## Gotchas

- Run `php artisan two-factor:install` before `migrate`. The package migration is published, not auto-loaded.
- Edit the migration before the first `migrate`. After it ran, change the table with a new migration.
- Without the contract on the model, the package does nothing for that model, and no error shows.
- Keep one 2FA record per model row. The table has a unique index on `authenticatable_type` and `authenticatable_id`. Do not insert rows by hand. Tables created before the index existed do not have it.
- Changes to the `totp` and `secret_length` config apply only to secrets created afterward. Stored secrets keep their own digits, seconds, window and algorithm.
- Do not change `digits`, `seconds` or `algorithm` when users use public authenticator apps. Some apps ignore non-standard values.
- Do not use `Auth2FA` before the contract is on the model. The login would then skip the 2FA step.
