# Starter kits: confirm with a code instead of the password

Before the security page, the Laravel starter kits ask the user to confirm with the password or a passkey. The two-factor and passkey routes of Fortify check the same confirmation, through the `password.confirm` middleware. A user who signs in with Socialite or SSO has no password, and without a passkey cannot open the security page.

This recipe adds a third option to the confirm password page of the React, Vue and Livewire kits: email me a code. After the right code the session counts as password confirmed, with the same `auth.password_confirmed_at` mark that Fortify sets after the password. So every route behind `password.confirm` accepts it, including the two-factor and passkey routes of Fortify. The password and passkey options stay as they are.

The code goes to the email address of the account, so whoever reads that mailbox and holds the session can confirm. The kits already trust that mailbox for password resets.

Checked in December 2026 with the starter kits on Laravel 13.46 (Fortify 1.45, Inertia 3.11 for React and Vue, Livewire 4.4 with Flux 2.22) and laravel-action-otp 2.4 and 2.5. With these changes each kit passes its own tests, Pint and Larastan. The React and Vue kits also pass the lint, the type check and the build. In all three kits the flow was tried in the browser, up to turning on two-factor authentication without the password.

> laravel-action-otp also has an `otp.confirm` middleware with its own confirm page. It keeps its own confirmation, so the `password.confirm` routes of Fortify would still ask for the password. In the kits, marking the password as confirmed is the shorter way.

## Before you start

```bash
composer require jtargosz/laravel-action-otp
php artisan action-otp:doctor
```

The code mail is queued, and the kits use `QUEUE_CONNECTION=database`. `composer run dev` already runs a queue worker, in production keep `php artisan queue:work` running. The kits write mail to the log, so during development the code is in `storage/logs/laravel.log`.

## 1. The action and the controller (all kits)

`app/OtpActions/ConfirmIdentityAction.php`:

```php
<?php

namespace App\OtpActions;

use Jtargosz\ActionOtp\Contracts\VerifiableAction;

class ConfirmIdentityAction implements VerifiableAction
{
    public function handle(): mixed
    {
        // Nothing to run: the controller marks the password as confirmed.
        return true;
    }
}
```

`app/Http/Controllers/Auth/ConfirmWithCodeController.php`:

```php
<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\OtpActions\ConfirmIdentityAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\OtpStatus;
use Laravel\Fortify\Fortify;

class ConfirmWithCodeController extends Controller
{
    /**
     * Email the code that confirms the user instead of the password.
     */
    public function sendCode(Request $request): RedirectResponse
    {
        $user = $request->user();

        $result = ActionOtp::to($user->id)->for('confirm-password')->send(new ConfirmIdentityAction, $user);

        if ($result->status !== OtpStatus::Sent) {
            return back()->withErrors(['code' => $result->message]);
        }

        return back()->with('status', __('We sent a code to :email.', ['email' => $user->email]));
    }

    /**
     * Confirm the password with the emailed code, as Fortify does after the password.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);

        $result = ActionOtp::to($request->user()->id)->for('confirm-password')->verify($request->string('code')->value());

        if (! $result->ok()) {
            return back()->withErrors(['code' => $result->message]);
        }

        $request->session()->passwordConfirmed();

        return redirect()->intended(Fortify::redirects('password-confirmation'));
    }
}
```

`passwordConfirmed()` sets `auth.password_confirmed_at`, and `redirect()->intended()` returns the user to the page that asked for the confirmation, like the password form of Fortify does. The confirmation lasts `auth.password_timeout` (three hours by default), the same as after the password.

In `routes/web.php`, add the two routes:

```php
use App\Http\Controllers\Auth\ConfirmWithCodeController;
use Illuminate\Support\Facades\Route;

// ...

Route::middleware('auth')->group(function () {
    Route::post('user/confirm-password/code', [ConfirmWithCodeController::class, 'sendCode'])
        ->middleware('throttle:6,1')
        ->name('password.confirm.code');
    Route::post('user/confirm-password/code/verify', [ConfirmWithCodeController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.confirm.verify');
});
```

The identifier is the user id. If you also use the [change email and delete account recipe](starter-kits.md), the flows share the send cooldown (30 seconds by default) and the count of wrong tries. The purpose `confirm-password` keeps the code apart.

## 2. React

In `app/Providers/FortifyServiceProvider.php`, pass the `status` flash to the page:

```php
        Fortify::confirmPasswordView(fn (Request $request) => Inertia::render('auth/confirm-password', [
            'status' => $request->session()->get('status'),
        ]));
```

`resources/js/pages/auth/confirm-password.tsx`: new imports, the `status` prop, the code state and the code forms after the password form.

```tsx
import { Form, Head } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useState } from 'react';
import ConfirmWithCodeController from '@/actions/App/Http/Controllers/Auth/ConfirmWithCodeController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import PasskeyVerify from '@/components/passkey-verify';

export default function ConfirmPassword({ status }: { status?: string }) {
    const [code, setCode] = useState('');

    // ...

            </Form>

            <div className="relative my-6">
                <div className="absolute inset-0 flex items-center">
                    <Separator className="w-full" />
                </div>
                <div className="relative flex justify-center text-xs uppercase">
                    <span className="bg-background px-2 text-muted-foreground">
                        Or confirm with a code
                    </span>
                </div>
            </div>

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}

            <div className="space-y-6">
                <Form
                    {...ConfirmWithCodeController.sendCode.form()}
                    className="grid gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <Button
                                type="submit"
                                variant="outline"
                                className="w-full"
                                disabled={processing}
                                data-test="send-code-button"
                            >
                                Email me a code
                            </Button>

                            <InputError message={errors.code} />
                        </>
                    )}
                </Form>

                <Form
                    {...ConfirmWithCodeController.store.form()}
                    onError={() => setCode('')}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="code">Code</Label>

                                <InputOTP
                                    id="code"
                                    name="code"
                                    maxLength={6}
                                    value={code}
                                    onChange={setCode}
                                    pattern={REGEXP_ONLY_DIGITS}
                                >
                                    <InputOTPGroup>
                                        {Array.from(
                                            { length: 6 },
                                            (_, index) => (
                                                <InputOTPSlot
                                                    key={index}
                                                    index={index}
                                                />
                                            ),
                                        )}
                                    </InputOTPGroup>
                                </InputOTP>

                                <InputError message={errors.code} />
                            </div>

                            <Button
                                className="w-full"
                                disabled={processing}
                                data-test="confirm-code-button"
                            >
                                {processing && <Spinner />}
                                Confirm with code
                            </Button>
                        </>
                    )}
                </Form>
            </div>
```

The page calls the new routes through Wayfinder. After adding the controller, run `npm run dev` or `npm run build`, or `php artisan wayfinder:generate --with-form`. Plain `php artisan wayfinder:generate` leaves out `.form()`, and `npm run types:check` then fails.

## 3. Vue

In `app/Providers/FortifyServiceProvider.php`:

```php
        Fortify::confirmPasswordView(fn (Request $request) => Inertia::render('auth/ConfirmPassword', [
            'status' => $request->session()->get('status'),
        ]));
```

`resources/js/pages/auth/ConfirmPassword.vue`: new imports, the `status` prop, the code ref and the code forms after the password form.

```vue
<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmWithCodeController from '@/actions/App/Http/Controllers/Auth/ConfirmWithCodeController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
// ...

defineProps<{
    status?: string;
}>();

const code = ref('');
</script>

<template>
    <!-- ... -->
    </Form>

    <div class="relative my-6">
        <div class="absolute inset-0 flex items-center">
            <Separator class="w-full" />
        </div>
        <div class="relative flex justify-center text-xs uppercase">
            <span class="bg-background px-2 text-muted-foreground">
                Or confirm with a code
            </span>
        </div>
    </div>

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ status }}
    </div>

    <div class="space-y-6">
        <Form
            v-bind="ConfirmWithCodeController.sendCode.form()"
            class="grid gap-2"
            v-slot="{ errors, processing }"
        >
            <Button
                type="submit"
                variant="outline"
                class="w-full"
                :disabled="processing"
                data-test="send-code-button"
            >
                Email me a code
            </Button>
            <InputError :message="errors.code" />
        </Form>

        <Form
            v-bind="ConfirmWithCodeController.store.form()"
            class="space-y-6"
            @error="code = ''"
            v-slot="{ errors, processing }"
        >
            <input type="hidden" name="code" :value="code" />

            <div class="grid gap-2">
                <Label for="code">Code</Label>
                <InputOTP id="code" v-model="code" :maxlength="6">
                    <InputOTPGroup>
                        <InputOTPSlot
                            v-for="index in 6"
                            :key="index"
                            :index="index - 1"
                        />
                    </InputOTPGroup>
                </InputOTP>
                <InputError :message="errors.code" />
            </div>

            <Button
                class="w-full"
                :disabled="processing"
                data-test="confirm-code-button"
            >
                <Spinner v-if="processing" />
                Confirm with code
            </Button>
        </Form>
    </div>
</template>
```

The OTP input of the Vue kit has no `name` here, so a hidden `code` input carries the value, as on the two-factor challenge page of the kit. The Wayfinder note of the React kit applies too.

## 4. Livewire

The confirm page of the Livewire kit is a plain Blade form that already shows the `status` flash, so only the view changes. In `resources/views/pages/auth/confirm-password.blade.php`, add the code forms after the password form:

```blade
{{-- ... --}}
            <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-password-button">
                {{ __('Confirm') }}
            </flux:button>
        </form>

        <flux:separator :text="__('Or confirm with a code')" />

        <form method="POST" action="{{ route('password.confirm.code') }}">
            @csrf

            <flux:button type="submit" class="w-full" data-test="send-code-button">
                {{ __('Email me a code') }}
            </flux:button>
        </form>

        <form method="POST" action="{{ route('password.confirm.verify') }}" class="flex flex-col gap-6">
            @csrf

            <flux:otp name="code" length="6" :label="__('Code')" />

            <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-code-button">
                {{ __('Confirm with code') }}
            </flux:button>
        </form>
{{-- ... --}}
```

`<flux:otp name="code">` sends the code in a hidden input, so the plain form works without Livewire. The kit also checks the password confirmation on Livewire requests of the security page (`Livewire::addPersistentMiddleware([RequirePassword::class])`). That check reads the same session mark, so it accepts the code too.

## 5. Tests (all kits)

The existing tests of the kits keep passing. `tests/Feature/Auth/ConfirmWithCodeTest.php` covers the new option:

```php
<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\OtpActions\ConfirmIdentityAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Laravel\Fortify\Features;
use Tests\TestCase;

class ConfirmWithCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_emailed_code_confirms_the_password(): void
    {
        ActionOtp::fake('123456');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('security.edit'))
            ->assertRedirect(route('password.confirm'));

        $this->from(route('password.confirm'))
            ->post(route('password.confirm.code'))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('password.confirm'));

        ActionOtp::assertSent(ConfirmIdentityAction::class);

        $this->from(route('password.confirm'))
            ->post(route('password.confirm.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code')
            ->assertRedirect(route('password.confirm'));

        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));

        $this->post(route('password.confirm.verify'), ['code' => '123456'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.edit'));

        $this->get(route('security.edit'))->assertOk();
    }

    public function test_the_code_also_unlocks_the_two_factor_routes(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        ActionOtp::fake('123456');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('two-factor.enable'))
            ->assertStatus(423);

        $this->post(route('password.confirm.code'));
        $this->post(route('password.confirm.verify'), ['code' => '123456']);

        $this->postJson(route('two-factor.enable'))->assertOk();

        $this->assertNotNull($user->refresh()->two_factor_secret);
    }
}
```

## Optional: confirm with the authenticator app

A user who turned on two-factor login can type the code from the authenticator app into the same field, without an email. Needs laravel-action-otp 2.6 or later. Only the controller changes, so the pages of all three kits stay as above. Checked with the tests below in the Livewire kit on Laravel 13.47 and Fortify 1.45. The React and Vue kits use the same controller.

In `ConfirmWithCodeController`, remember that the user asked for an email, and check the app code otherwise:

```php
use Jtargosz\ActionOtp\Support\AuthenticatorApp;

// ...

    public function sendCode(Request $request): RedirectResponse
    {
        // ... as above, then before the redirect:
        $request->session()->put('confirm-password.emailed', true);

        return back()->with('status', __('We sent a code to :email.', ['email' => $user->email]));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);

        $user = $request->user();
        $code = $request->string('code')->value();
        $otp = ActionOtp::to($user->id)->for('confirm-password');
        $check = AuthenticatorApp::fortify($user);

        // With two-factor login on, the field takes the code from the app, unless the user asked for an email.
        $result = $check !== null && ! $request->session()->has('confirm-password.emailed')
            ? $otp->verifyWith(new ConfirmIdentityAction, $code, $check)
            : $otp->verify($code);

        if (! $result->ok()) {
            return back()->withErrors(['code' => $result->message]);
        }

        $request->session()->forget('confirm-password.emailed');
        $request->session()->passwordConfirmed();

        return redirect()->intended(Fortify::redirects('password-confirmation'));
    }
```

`AuthenticatorApp::fortify()` returns null when the user has no confirmed app, so those users get the emailed code as before. Fortify rejects an app code that was already used, also one used to log in. Wrong app codes and wrong emailed codes share the lockout.

A test for `ConfirmWithCodeTest`:

```php
use PragmaRX\Google2FA\Google2FA;

// ...

    public function test_the_authenticator_app_confirms_the_password(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $google2fa = app(Google2FA::class);
        $secret = $google2fa->generateSecretKey();
        $user = User::factory()->create([
            'two_factor_secret' => encrypt($secret),
            'two_factor_confirmed_at' => now(),
        ]);
        $code = $google2fa->getCurrentOtp($secret);

        $this->actingAs($user)
            ->get(route('security.edit'))
            ->assertRedirect(route('password.confirm'));

        $this->post(route('password.confirm.verify'), ['code' => $code])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.edit'));

        $this->get(route('security.edit'))->assertOk();

        // The same app code does not work twice.
        $this->post(route('password.confirm.verify'), ['code' => $code])
            ->assertSessionHasErrors('code');
    }
```

## Notes

- During the send cooldown, and after too many wrong codes, `send()` returns `throttled` with the message "Too many attempts. Try again later." Check for `OtpStatus::Throttled` if you want your own text for the cooldown.
- The code fields expect six digits, the package default. If you change `code_length` or `code_format`, change the fields to match.
- The recipe assumes the magic link is off, the default. With `ACTION_OTP_LINK=true` the code mail also carries a link, and following it uses up the code without marking the password as confirmed. Keep the link off, or send this code with an own notification through `#[SendWith]`.
