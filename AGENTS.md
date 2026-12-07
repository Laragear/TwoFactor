# AGENTS.md

## What this is

`laragear/two-factor`: a Laravel package for on-premises TOTP two-factor authentication (6-digit codes, no external APIs). PHP 8.3+, Laravel 12/13. Namespace `Laragear\TwoFactor`. Current major: 4.x.

## What it does

- Adds a `TwoFactorAuthentication` trait/contract to the user model, backed by a morph model (`src/Models/TwoFactorAuthentication`) and its migration.
- Enrolls users (shared secret, QR code, recovery codes), confirms codes, and handles recovery-code use and depletion.
- Logs in with 2FA through the `Auth2FA` facade (`TwoFactorLoginHelper`), including "remember this device".
- Protects routes with the `ConfirmTwoFactorCode` and `RequireTwoFactorEnabled` middleware, and validates codes with the `Totp` rule.
- Dispatches events (`TwoFactorEnabled`, `TwoFactorDisabled`, `TwoFactorRecoveryCodesGenerated`, `TwoFactorRecoveryCodesDepleted`).
- `php artisan two-factor:install` publishes config and migration.

## Layout

- `src/`: package code (`Models`, `Contracts`, `Events`, `Http`, `Rules`, `Facades`, `Console`, service provider).
- `config/two-factor.php`, `database/` (migration, factory), `lang/`: published/shipped resources.
- `resources/views/`: the confirmation view.
- `tests/`: PHPUnit via Orchestra Testbench.
- `README.md`, `DATABASE.md`: user-facing docs.

## Watch out for

- Security-sensitive code: TOTP verification, recovery codes, attempt counting, secret storage. Keep comparisons constant-time, never log secrets or codes, and do not weaken throttling or the "count the attempt before checking the code" order.
- Backward compatibility: this is a public package. Do not break public API within a major version.
- Keep Laravel 12/13 and PHP 8.3+ compatibility. Do not add dependencies for a few lines of code.
- Octane compatibility: no static or per-request state kept in singletons.
- Do not commit `vendor/`, `build/`, or `.phpunit.*` caches.

## Check your work

```bash
composer install
composer test        # PHPUnit with coverage clover (needs a coverage driver)
vendor/bin/phpunit   # without coverage
vendor/bin/phpstan   # static analysis (phpstan.neon), if installed
```

Add or update tests for every behavior change. The CI matrix runs several PHP and Laravel versions.

## How to contribute

- **Pull requests only.** Issues are disabled. Do not open or suggest issues.
- **Human-written PRs only.** A PR must be written and submitted by a human, who understands and answers for every line. Using an AI agent to write the code is fine; the PR description, the discussion, and the responsibility must be the human's own. Agents must not open PRs, post PR descriptions, or reply to reviews on their own.
- Target the latest stable major branch only.
- Title features `[X.x] The new feature` and fixes `[X.x] FIX: The bug name`. Follow `.github/PULL_REQUEST_TEMPLATE.md`.
- Describe what changes and why, show a small code sample for features, and keep backward compatibility.
- Security vulnerabilities: email the maintainer (see README), never a public PR.
