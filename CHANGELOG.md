# Changelog

All notable changes to `laravel-suspicious-login` will be documented in this file.

## 1.2.0 - 2026-12-16

### Added

- Add `SuspiciousLogin::assessLogin()` to score a login before completing authentication, with the same fingerprint, location and custom properties as `recordSuccessfulLogin()`. It returns an unsaved attempt without dispatching the package's events or running preset actions.

```php
use Spatie\SuspiciousLogin\Facades\SuspiciousLogin;

$attempt = SuspiciousLogin::assessLogin($user);

if ($attempt->isSuspicious()) {
    // Require additional verification before completing the login.
}
```

Assessment can still queue a device cookie and look up the location. Existing recording methods are unchanged, and no migration or configuration changes are required.

The documentation also explains how to keep a local MaxMind database current with `geoipupdate`.

Thanks to @wfeller for [#5](https://github.com/spatie/laravel-suspicious-login/pull/5).

**Full Changelog**: https://github.com/spatie/laravel-suspicious-login/compare/1.1.0...1.2.0

## 1.1.0 - 2026-12-15

### Added

- Add `SuspiciousLogin::skipRecordingUsing()` to skip automatic recording of selected successful logins, such as user impersonation. The callback receives Laravel's `Login` event. Return `true` to skip recording, assessment, and actions for that login.

Register the callback in a service provider's `boot` method:

```php
use Illuminate\Auth\Events\Login;
use Spatie\SuspiciousLogin\Facades\SuspiciousLogin;

SuspiciousLogin::skipRecordingUsing(fn (Login $event): bool => session()->has('impersonator_id'));
```
Replace `impersonator_id` with your app's session key, and set it before calling `Auth::login()`. Unlike `NonePreset`, this callback can prevent the impersonator's device and IP address from entering the user's login history. Failed attempts and explicit calls to `recordSuccessfulLogin()` are unaffected.

No migration or configuration changes are required. Recording behavior stays the same until you register a callback.

The follow-up simplifies the callback check, adds a regression test for explicit recording, and clarifies the documentation and Laravel Boost skill.

Thanks to @wfeller for [#4](https://github.com/spatie/laravel-suspicious-login/pull/4).

**Full Changelog**: https://github.com/spatie/laravel-suspicious-login/compare/1.0.1...1.1.0

## 1.0.1 - 2026-12-15

### Fixed

- Keep overlong identifiers and malformed UTF-8 in identifiers or user agents from causing login-attempt persistence failures.
- Handle oversized user agents within the default MySQL/MariaDB `TEXT` column limit, and replace NUL bytes to avoid PostgreSQL PDO silently discarding the remainder of a value.
- Prepare both fields explicitly as UTF-8, regardless of the application's internal multibyte encoding.

### Storage limits and audit data

New attempts recorded through the package limit `identifier` to **255 bytes** and `user_agent` to **65,535 bytes**, without splitting a UTF-8 character. Invalid byte sequences use PHP's configured multibyte replacement character; NUL bytes become `?`.

These are conservative byte limits across databases. A valid multibyte identifier can be truncated even when it contains fewer than 255 characters. Stored values are lossy: replaced bytes and discarded suffixes cannot be recovered. Applications that need original bytes for an audit should capture them separately with an appropriate encoding, size limit and retention policy. Never store passwords.

No migration is required, and existing records are unchanged. Authentication and device fingerprinting continue to use the original request. Direct model writes bypass this preparation.

Thanks to @wfeller for [#3](https://github.com/spatie/laravel-suspicious-login/pull/3).

**Full Changelog**: https://github.com/spatie/laravel-suspicious-login/compare/1.0.0...1.0.1

## Unreleased

- Use `CookieFingerprinter` by default for encrypted, cookie-based browser recognition. Login routes need Laravel's web cookie middleware. Select `UserAgentFingerprinter` explicitly for stateless apps. Existing published configs keep their selected fingerprinter; switching drivers can flag known browsers as new devices on their next login.
- Replace the built-in notification with a queued `SuspiciousLoginMail`. Configure custom mailables with `mailable` instead of `notification`; use a custom action to keep using Laravel notifications. The user model no longer needs `Notifiable` for the default email action.
- Choose a preset per successful login with `SuspiciousLogin::determinePresetUsing()`.
- Add `NonePreset` to record logins without location lookups, scoring or actions.
- Keep three built-in presets: `DefaultPreset` (formerly `BalancedPreset`), `MonitorOnlyPreset` and `NonePreset`. Remove `LenientPreset` and `StrictPreset`; use a custom preset for stricter or more lenient behavior. Update published config files, imports and custom presets when upgrading.

## 0.0.1 - 2026-11-18

**Full Changelog**: https://github.com/spatie/laravel-suspicious-login/commits/0.0.1
