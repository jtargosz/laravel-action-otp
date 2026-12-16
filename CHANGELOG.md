# Changelog

## 2.6.0 - 2026-12-16

Added:
- `verifyWith($action, $code, $check)` confirms an action with a code that something else checks, such as an authenticator app or an SMS service with its own codes. Nothing is sent: the action runs once when `$check($code)` returns `true`. Wrong codes count towards the same lockout as sent codes of the identifier, and a locked identifier never reaches the check. `CodeVerified`, `CodeFailed` and `ActionOtp::fake()` work as with sent codes
- `AuthenticatorApp::fortify($user)` returns the check for the authenticator app of Fortify's two-factor login, or null when the user has no confirmed app. Fortify rejects a code that was already used, also one used to log in
- The method is in the new `Contracts\VerifiesExternalCodes` interface, which the manager implements and the container resolves. `ManagesCodes` is unchanged, so own implementations of it keep working
- The confirm with a code recipe lets a user with two-factor login type the code from the app instead of asking for an email. Checked in the Livewire starter kit on Laravel 13.47 with Fortify 1.45

## 2.5.1 - 2026-12-15

Fixes in `action-otp:doctor`:
- A failover cache store is probed at its first store. Before, a first store that was down fell back to the next store during the probe, so the doctor said OK while codes read as `empty`. A fallback to an array or null store is a WARN
- `--send-to` checks the channels of the notification and sends on the mail channel only. A notification without mail, such as an SMS one, is a WARN instead of a false OK
- The array cache store fails outside the `testing` environment, and a log or array mailer fails in production. Before, both were only warnings there
- An undefined mailer and a queue connection that cannot be built (for example `deferred` on Laravel 11) fail. The `null` session driver warns like the array driver
- `throttle_seconds` set to 0, also from an empty or non-numeric `ACTION_OTP_THROTTLE`, warns that wrong codes never lock

Docs:
- The register example of the Boost guidelines has the `unique:users,email` rule and the throttle middleware of the README
- The README no longer calls the email change recipe step-up authentication and links the confirm with a code recipe for that
- Starter kit recipe: confirming a new email needs a recent password confirmation. Before, someone holding only a logged-in session could move the account to their own mailbox and then pass the confirm with a code recipe. Deleting the account logs out with `logoutCurrentDevice()`, which does not save the deleted user again. Both recipes say that they assume the magic link is off

## 2.5.0 - 2026-12-14

Added:

- `php artisan action-otp:doctor` checks `APP_KEY`, the cache store (persistent, with locks, the database tables), the session driver, the mailer, the queue of the queued code mail, the notification class, the magic link routes and the config values. It exits with 1 on any problem. `--send-to=address` sends a test code right away
- Laravel Boost guidelines in `resources/boost/guidelines/core.blade.php`, loaded by `php artisan boost:install`
- Recipe for the React, Vue and Livewire starter kits in `docs/recipes/starter-kits.md`: the new email address is saved only after the code sent to it, and the account is deleted with a code instead of the password
- Recipe `docs/recipes/confirm-with-a-code.md`: the confirm password page of the starter kits gets an "email me a code" option. The code marks the password as confirmed, so the two-factor and passkey routes of Fortify accept it too, also for users without a password
- The README, `llms.txt` and the Boost guidelines explain that `Livewire::test()` runs component calls without a session, so a component keeps `$result->challenge` and passes it to `withChallenge()`. The Boost guidelines link the recipes

## 2.4.1 - 2026-12-12

Security fixes:

- Wrong tries, the lockout, the send cooldown and a used code now survive a rollback when the default cache store is a failover store that lists the database store first, as `failover` in the Laravel config does. Before, only the database store itself was protected
- A failed delivery inside a database transaction that rolls back no longer leaves the send cooldown behind. Before, the rollback restored the cooldown although no code went out, so the user could not ask for a new code for `send_cooldown` seconds

Changed:

- GitHub Actions are pinned to commit SHAs, and Dependabot waits 7 days before proposing a new version

## 2.4.0 - 2026-12-11

Added:

- Laravel 11 support (11.57 or later, PHP 8.3 and 8.4). Laravel 11 gets no security fixes since March 12, 2026, so upgrade when you can
- The AI tools need `laravel/ai`, which requires Laravel 12.62 or later, so they are not available on Laravel 11

Security fixes:

- With the database cache store, a wrong try made in a nested transaction that committed (for example `DB::transaction()` inside another transaction) now counts when the outer transaction rolls back. Laravel 12 and 13.0 to 13.20 dropped the rollback callback of the nested transaction when it committed, so the try was lost
- With the database cache store, a rollback no longer runs the after-commit callbacks of the rolled back transaction. When a wrong try was written again after the rollback, its own cache transaction made Laravel run them, so for example a job dispatched with `afterCommit()` before the code check ran although its transaction rolled back

Changed:

- Rollbacks are followed through the transaction events of the database connection (`TransactionRolledBack`, `TransactionCommitting` and `TransactionCommitted`) on every Laravel version, instead of rollback callbacks
- With the database cache store, checking a code inside a transaction on a connection without an event dispatcher throws a `LogicException`

## 2.3.0 - 2026-12-09

Security fixes:

- Wrong tries, the lockout and the send cooldown survive a database rollback. With the database cache store on the app connection, a transaction that rolled back (for example a Filament action with `databaseTransaction()` whose code field failed validation) undid every wrong try, so `max_attempts` never locked
- A used code stays used when the caller's transaction rolls back after `verify()`. Before, an action that threw inside a transaction brought its code back
- Records in the cache are encrypted with `APP_KEY`. The code, the action and the notifiable are no longer readable in the cache, and a record written to the cache by anyone else fails closed

Fixed:

- Codes work with `cache.serializable_classes` set to `false`, as in the Laravel 13 skeleton. Before, every code read as `empty` on the file, database and redis stores

Changed:

- Laravel 12 apps need 12.32 or later, which can run callbacks after a rollback
- `illuminate/encryption` is a direct dependency
- Pending codes from 2.2 are not read after the upgrade, see [UPGRADE.md](UPGRADE.md)

## 2.2.0 - 2026-11-30

Added:

- Laravel 12 support (tested on 12.71 and later, PHP 8.3 to 8.5)
- `<x-action-otp::code-input>`: one-time-code field with `maxlength`, `inputmode` and `pattern` from the action's attributes or the config, and the validation error
- `<x-action-otp::resend>`: resend form whose button counts down the send cooldown, with a `nonce` prop for CSP
- Default pages for the magic link and `otp.confirm`, translated in all 8 languages (`ui.*` keys)
- `ActionPolicy::forClass()` reads the code settings of an action class

Changed:

- A missing `linkView()` or `confirmView()` no longer throws, the default page is used
- `make:otp-action` declares `--force` as an `InputOption`

## 2.1.0 - 2026-10-24

Added:

- `ActionOtp::identifyUsing()` picks the identifier for the `verify` and `resend` routes on the server. The request field is then ignored, and a resolver returning `null` answers `empty` without counting an attempt

Fixed:

- `ValidOtpCode` with a blank purpose fails validation instead of throwing
- `otp.confirm` marks the session on the request inside the package controllers (code, magic link, verify route) instead of the global `request()` in `ConfirmSession::handle()`. Verifying a `ConfirmSession` outside the package routes no longer needs a session. Code that verified `ConfirmSession` manually must now set `ConfirmSession::SESSION_KEY` itself

Changed:

- Reworded pl and de translations
- `ActionOtpFake` no longer takes an unused `Recorder` constructor argument

## 2.0.0 - 2026-10-02

Breaking changes, see [UPGRADE.md](UPGRADE.md):

- Each code is bound to the browser session or the challenge token returned by `send()`. A send from another browser can no longer replace a pending action
- `verify()` and `peek()` accept only string codes, `send()` needs an object notifiable
- Notifications receive an `OtpMessage` instead of the record array. Events carry no code and no action
- New `StoresCodes` contract (`put`, `get`, `forget` by identifier and challenge hash)
- AI tools `SendOtpTool` and `VerifyOtpTool` replaced by `ResendOtpTool` and `CheckOtpTool`, which take the identifier from the constructor
- Pending codes from 1.x are not read after the upgrade

Added:

- Purposes with `for()`: several pending actions per identifier
- `withChallenge()` for API clients, `OtpResult::$challenge`
- Per action attributes `#[Ttl]`, `#[CodeFormat]`, `#[CodeLength]`, `#[SendWith]` and `#[AnyDevice]`
- `ActionOtp::fake()` with `assertSent`, `assertSentTimes`, `assertNotSent`, `assertNothingSent`, `assertVerified`, `assertNotVerified`, `codeFor`, `challengeFor`, `messageFor`
- Translated markdown mail (publish tag `action-otp-views`), `OtpMessage::smsText()` with the `@host #code` autofill line
- Optional routes with `ActionOtp::routes()`: verify, resend, scanner-safe magic link, `otp.confirm` middleware with confirm pages. Replaceable `VerifyResponse`
- Status `device_mismatch`
- Config keys `sms_host`, `link.enabled`, `rate_limit`, `confirm_timeout`, `redirects.verified`

Fixed:

- A parallel send can no longer skip the send cooldown
- Letter codes are case-insensitive and all codes are trimmed
- `ValidOtpCode` fails array and number input and a missing identifier without an exception and without counting an attempt

## 1.2.0 - 2026-09-30

Security fixes:

- `CodeMail` keeps only `code` and `expires_at` and implements `ShouldBeEncrypted`, so the pending action (and anything in it) no longer lands in the queue payload or `failed_jobs`. Subclasses reading `$this->record['action']` or `['notifiable']` need to change
- `send()` and `resend()` no longer reset the wrong-attempt counter or lift the lockout, and return `throttled` while the identifier is locked. Previously anyone able to trigger a send could clear the lockout
- `peek()` now runs under the per-identifier lock and the attempt counter is incremented atomically, so parallel requests cannot bypass `max_attempts`
- `clear()` and expired or malformed records delete only the record. Attempt counters, lockout and send cooldown stay until a successful `verify()`, so a public cancel endpoint can no longer lift the limits. Custom `StoresCodes::flush()` implementations should delete only the record
- README and `llms.txt` examples hash passwords before building the action

Fixes:

- Package translations now load. Messages used keys outside the `action-otp::` namespace and came back as raw keys such as `action-otp.sent`

## 1.1.0 - 2026-09-29

- Added `expired_grace_minutes` config (`ACTION_OTP_GRACE`, default 5): expired codes stay readable as `expired` instead of `empty`
- Fixed cache TTL computation to keep records through the grace period (min 60s)
- Unified identifier trimming in `CacheCodeVault::scope()`
- Documented action serializability (`SerializesModels` for Eloquent models) and added `SECURITY.md`
- Widened PHPUnit to `^11.0|^12.0|^13.0`, added PHPStan array shapes, CI checkout v5, Dependabot for composer and actions

## 1.0.0 - 2026-09-25

- First release for Laravel 13 and PHP 8.3
- Action based codes with CodeManager, CacheCodeVault and SecureCodeGenerator
- Mail notification with custom notification support, SMS example in docs
- Throttle on wrong attempts, send cooldown, code expiry, events
- Atomic verify, sends and clear serialized per identifier, codes compared with hash_equals
- Malformed cache records fail closed
- Artisan command make:otp-action
- Validation rule ValidOtpCode
- Translations: en, pl, it, es, de, fr, pt, nl
- Optional AI tools for laravel/ai
