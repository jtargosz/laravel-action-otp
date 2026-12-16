## Laravel Action OTP (jtargosz/laravel-action-otp)

Runs an action class once, only after the user types the one-time code sent by mail or SMS. Codes live in the cache (no tables), bound to the browser session or to a challenge token for API clients. Facade: `Jtargosz\ActionOtp\Facades\ActionOtp`.

### Rules

- Describe the work in a class that implements `Jtargosz\ActionOtp\Contracts\VerifiableAction` (`php artisan make:otp-action Name`). Nothing is created or changed before `verify()` runs `handle()`.
- The action waits in the cache: hash passwords with `Hash::make()` before building it, keep it serializable (no closures), use `SerializesModels` for models.
- Normalize identifiers before `to()`, for example `strtolower()` emails. They are compared exactly.
- Browser flows: call `send()` and `verify()` from routes with the `web` middleware, the session carries the challenge. API clients return `$result->challenge` from `send()` and pass it to `withChallenge()`. The challenge is a bearer secret.
- Livewire components: `Livewire::test()` runs calls without middleware, so the request has no session. Keep `$result->challenge` from `send()` with `Session::put()` and pass it to `withChallenge()` when verifying, so the component works in tests and in the browser.
- Use `for('purpose')` so different flows of one user do not replace each other.
- `peek()` and the `ValidOtpCode` rule count a wrong code as an attempt. `verify()` consumes the code before `handle()` runs.
- Never put `#[AnyDevice]` on login, password reset, email change or anything that grants access.
- Use a persistent cache store with locks (file, database, redis, memcached), not array or null. Run `php artisan action-otp:doctor` to check the setup.
- Statuses: sent, matched, verified, empty, mismatch, throttled, expired, device_mismatch. `$result->ok()` is true only for verified.
- For users with an authenticator app, `verifyWith($action, $code, $check)` sends nothing and runs the action when `$check($code)` returns true. With Fortify, `AuthenticatorApp::fortify($user)` gives the check (null without a confirmed app). Do not write your own TOTP check without rejecting used codes.

### Examples

@verbatim
<code-snippet name="An action class" lang="php">
use App\Models\User;
use Jtargosz\ActionOtp\Contracts\VerifiableAction;

class RegisterUserAction implements VerifiableAction
{
    public function __construct(public string $name, public string $email, public string $passwordHash) {}

    public function handle(): mixed
    {
        return User::create(['name' => $this->name, 'email' => $this->email, 'password' => $this->passwordHash]);
    }
}
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Send and verify in web routes" lang="php">
// POST /register, route with ->middleware('throttle:5,1')
$data = $request->validate(['name' => ['required', 'string'], 'email' => ['required', 'email', 'unique:users,email'], 'password' => ['required', 'min:8']]);
$email = strtolower($data['email']);

ActionOtp::to($email)->for('register')->send(
    new RegisterUserAction($data['name'], $email, Hash::make($data['password'])),
    Notification::route('mail', $email),
);

// POST /register/verify, route with ->middleware('throttle:10,1')
// Keep a unique index on users.email: the rule above races under parallel sign-ups.
$result = ActionOtp::to(strtolower((string) $request->input('email')))->for('register')->verify((string) $request->input('code'));

if (! $result->ok()) {
    return back()->withErrors(['code' => $result->message]);
}

$user = $result->payload;
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="API clients pass the challenge" lang="php">
$challenge = ActionOtp::to($email)->for('login')->send(new ConfirmLoginAction($user->id), $user)->challenge;

$result = ActionOtp::to($email)->for('login')->withChallenge($request->input('challenge'))->verify($request->input('code'));
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Confirm a sensitive route with a code (like password.confirm)" lang="php">
// routes/web.php
ActionOtp::routes();

Route::delete('/account', DeleteAccountController::class)->middleware(['auth', 'otp.confirm']);
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Code from the authenticator app (Fortify two-factor)" lang="php">
use Jtargosz\ActionOtp\Support\AuthenticatorApp;

$otp = ActionOtp::to($user->id)->for('delete-account');
$check = AuthenticatorApp::fortify($user);

$result = $check === null
    ? $otp->verify($code) // no app: the code that send() mailed before
    : $otp->verifyWith(new DeleteAccountAction($user), $code, $check);
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Validate the code as a form field" lang="php">
use Jtargosz\ActionOtp\Validation\ValidOtpCode;

$request->validate([
    'code' => ['required', 'string', new ValidOtpCode($email, 'register')],
]);
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Code field and resend button" lang="blade">
<form method="POST" action="/register/verify">
    @csrf
    <input type="hidden" name="email" value="{{ $email }}">
    <x-action-otp::code-input :action="App\OtpActions\RegisterUserAction::class" />
    <button type="submit">Verify</button>
</form>

<x-action-otp::resend action="/otp/resend" :identifier="$email" purpose="register" />
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Testing with the fake" lang="php">
ActionOtp::fake('123456');

$this->post('/register', ['name' => 'Ann', 'email' => 'ann@example.com', 'password' => 'secret123']);

ActionOtp::assertSent(RegisterUserAction::class);

$this->post('/register/verify', ['email' => 'ann@example.com', 'code' => ActionOtp::codeFor('ann@example.com', 'register')]);

ActionOtp::assertVerified(RegisterUserAction::class);
</code-snippet>
@endverbatim

Recipes for the Laravel starter kits (React, Vue, Livewire), with the controllers, pages and tests:

- Change the email only after the code sent to the new address, delete the account with a code: https://github.com/jtargosz/laravel-action-otp/blob/main/docs/recipes/starter-kits.md
- Confirm with an emailed code instead of the password, for users without a password: https://github.com/jtargosz/laravel-action-otp/blob/main/docs/recipes/confirm-with-a-code.md

For Filament panels use `jtargosz/filament-action-otp`: `DeleteAction::make()->requiresOtp()` asks for a code before the action runs.
