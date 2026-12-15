# Starter kits: change email and delete account with a code

The Laravel starter kits save a new email address as soon as the user submits it, then send a verification link to it. Deleting the account asks for the password. This recipe changes both flows in the React, Vue and Livewire kits:

- **Change email.** The new address is saved only after the user types the code sent to it, so it is proven before it replaces the old one. `email_verified_at` is set at the same time.
- **Delete account.** The user types a code sent to their address instead of the password.

Neither flow needs a password, so both also work for users who sign in with a passkey, Socialite or SSO and never set one.

Checked in December 2026 with the starter kits on Laravel 13.46 (Fortify 1.45, Inertia 3.11 for React and Vue, Livewire 4.4 with Flux 2.22) and laravel-action-otp 2.4 and 2.5. With these changes each kit passes its own tests, Pint and Larastan. The React and Vue kits also pass the lint, the type check and the build. Both flows were tried in the browser in all three kits.

## Before you start

```bash
composer require jtargosz/laravel-action-otp
php artisan action-otp:doctor
```

The doctor checks what makes codes never arrive. On a new kit it reports one WARN, for the queue. The code mail is queued and the kits use `QUEUE_CONNECTION=database`. `composer run dev` already runs a queue worker. In production keep `php artisan queue:work` running.

The kits write mail to the log (`MAIL_MAILER=log`), so during development the code is in `storage/logs/laravel.log`.

## 1. The actions (all kits)

Each flow is an action class. It waits in the cache until the code is verified, then `handle()` runs once.

`app/OtpActions/ChangeEmailAction.php`:

```php
<?php

namespace App\OtpActions;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Jtargosz\ActionOtp\Contracts\VerifiableAction;

class ChangeEmailAction implements VerifiableAction
{
    public function __construct(
        public int $userId,
        public string $email,
    ) {}

    public function handle(): mixed
    {
        $user = User::findOrFail($this->userId);

        try {
            // The user typed the code sent to this address, so it is verified.
            $user->forceFill([
                'email' => $this->email,
                'email_verified_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            // Someone else took the address after the code was sent.
            throw ValidationException::withMessages([
                'code' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }

        return $user;
    }
}
```

`app/OtpActions/DeleteAccountAction.php`:

```php
<?php

namespace App\OtpActions;

use App\Models\User;
use Jtargosz\ActionOtp\Contracts\VerifiableAction;

class DeleteAccountAction implements VerifiableAction
{
    public function __construct(public int $userId) {}

    public function handle(): mixed
    {
        return User::findOrFail($this->userId)->delete();
    }
}
```

Both flows use the user id as the identifier. They share the send cooldown (30 seconds by default) and the count of wrong tries. The purposes `change-email` and `delete-account` keep the two codes apart.

The `users` table of the kits has a unique index on `email`. The form validation checks the new address when the code is sent. If someone else takes the address before the code comes back, the index stops the save and `handle()` turns that into an error on the `code` field.

## 2. React and Vue

The server code is the same in both kits.

### Routes

In `routes/settings.php`, add the `confirm-email` and `delete-code` routes and rate limit the routes that send or check a code. The `confirm-email` route also needs a recent password confirmation, as the security page of the kits does. The code proves that the new address works. The confirmation proves that the person changing it owns the account, so someone who only holds a logged-in session cannot move the account to their own mailbox.

```php
Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('profile.update');
    Route::post('settings/profile/confirm-email', [ProfileController::class, 'confirmEmail'])
        ->middleware(['throttle:10,1', 'password.confirm'])
        ->name('profile.confirm-email');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('settings/profile/delete-code', [ProfileController::class, 'sendDeleteCode'])
        ->middleware('throttle:6,1')
        ->name('profile.delete-code');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])
        ->middleware('throttle:10,1')
        ->name('profile.destroy');
    // ...
```

### Controller

`app/Http/Controllers/Settings/ProfileController.php`. The Vue kit renders `settings/Profile` in `edit()`. Keep that line as it is.

```php
<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\OtpActions\ChangeEmailAction;
use App\OtpActions\DeleteAccountAction;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\OtpStatus;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'pendingEmail' => $request->session()->get('pending_email'),
        ]);
    }

    /**
     * Update the name. A new email address waits for the code sent to it.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $email = $request->string('email')->value();

        $user->update(['name' => $request->validated('name')]);

        if ($email === $user->email) {
            // Saving the current address cancels a pending change.
            if ($request->session()->pull('pending_email') !== null) {
                ActionOtp::to($user->id)->for('change-email')->clear();
            }

            Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

            return to_route('profile.edit');
        }

        $result = ActionOtp::to($user->id)->for('change-email')->send(
            new ChangeEmailAction($user->id, $email),
            Notification::route('mail', $email),
        );

        if ($result->status !== OtpStatus::Sent) {
            return back()->withErrors(['email' => $result->message]);
        }

        $request->session()->put('pending_email', $email);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We sent a code to :email.', ['email' => $email])]);

        return to_route('profile.edit');
    }

    /**
     * Change the email once the code sent to the new address matches.
     */
    public function confirmEmail(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);

        $result = ActionOtp::to($request->user()->id)->for('change-email')->verify($request->string('code')->value());

        if (! $result->ok()) {
            return back()->withErrors(['code' => $result->message]);
        }

        $request->session()->forget('pending_email');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Email updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Email the code that confirms the account deletion.
     */
    public function sendDeleteCode(Request $request): RedirectResponse
    {
        $user = $request->user();

        $result = ActionOtp::to($user->id)->for('delete-account')->send(new DeleteAccountAction($user->id), $user);

        if ($result->status !== OtpStatus::Sent) {
            return back()->withErrors(['code' => $result->message]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We sent a code to :email.', ['email' => $user->email])]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile once the emailed code matches.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $result = ActionOtp::to($request->user()->id)->for('delete-account')->verify($request->string('code')->value());

        if (! $result->ok()) {
            return back()->withErrors(['code' => $result->message]);
        }

        // DeleteAccountAction deleted the user. logout() would save it again
        // to cycle the remember token, logoutCurrentDevice() does not.
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
```

`update()` saves the name at once. A new address gets a code, and it waits in the session as `pending_email` until `confirmEmail()` verifies the code. Without a recent password confirmation, `password.confirm` first sends the user to the confirm password page and then back to the profile page. The pending address and its code stay, so the user types the code again. Saving the current address again cancels the change. The change email code goes to the new address, the delete code to the current one.

`app/Http/Requests/Settings/ProfileDeleteRequest.php` asks for the code instead of the password:

```php
<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileDeleteRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string'],
        ];
    }
}
```

### Wayfinder

The pages call the routes through the `.form()` helpers that Wayfinder generates. The Vite plugin of the kits writes them (`formVariants: true` in `vite.config.ts`), so after adding the routes run `npm run dev` or `npm run build`, or `php artisan wayfinder:generate --with-form`. Plain `php artisan wayfinder:generate` leaves out `.form()`, and `npm run types:check` then fails.

### React

`resources/js/pages/settings/profile.tsx`: new imports, the `pendingEmail` prop, the code state and the confirm form after the profile form.

```tsx
import { Form, Head, usePage } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
// ...

export default function Profile({
    mustVerifyEmail,
    status,
    pendingEmail,
}: {
    mustVerifyEmail: boolean;
    status?: string;
    pendingEmail?: string | null;
}) {
    const { auth } = usePage<PageProps>().props;
    const [code, setCode] = useState('');

    // ...

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    Save
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                {pendingEmail && (
                    <Form
                        {...ProfileController.confirmEmail.form()}
                        options={{
                            preserveScroll: true,
                        }}
                        onFinish={() => setCode('')}
                        className="space-y-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="code">
                                        Enter the code we sent to {pendingEmail}
                                    </Label>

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
                                    disabled={processing}
                                    data-test="confirm-email-button"
                                >
                                    Confirm email
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </div>
```

`resources/js/components/delete-user.tsx`. The dialog sends the code with one form and deletes with the other:

```tsx
import { Form } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';

export default function DeleteUser() {
    const [code, setCode] = useState('');

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Delete account"
                description="Delete your account and all of its resources"
            />
            <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                <div className="relative space-y-0.5 text-red-600 dark:text-red-100">
                    <p className="font-medium">Warning</p>
                    <p className="text-sm">
                        Please proceed with caution, this cannot be undone.
                    </p>
                </div>

                <Dialog onOpenChange={() => setCode('')}>
                    <DialogTrigger asChild>
                        <Button
                            variant="destructive"
                            data-test="delete-user-button"
                        >
                            Delete account
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>
                            Are you sure you want to delete your account?
                        </DialogTitle>
                        <DialogDescription>
                            Once your account is deleted, all of its resources
                            and data will also be permanently deleted. We will
                            email you a code to confirm.
                        </DialogDescription>

                        <Form
                            {...ProfileController.sendDeleteCode.form()}
                            options={{
                                preserveScroll: true,
                            }}
                            className="space-y-2"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Button
                                        type="submit"
                                        variant="secondary"
                                        disabled={processing}
                                        data-test="send-delete-code-button"
                                    >
                                        Email me a code
                                    </Button>

                                    <InputError message={errors.code} />
                                </>
                            )}
                        </Form>

                        <Form
                            {...ProfileController.destroy.form()}
                            options={{
                                preserveScroll: true,
                            }}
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

                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button variant="secondary">
                                                Cancel
                                            </Button>
                                        </DialogClose>

                                        <Button
                                            variant="destructive"
                                            disabled={processing}
                                            asChild
                                        >
                                            <button
                                                type="submit"
                                                data-test="confirm-delete-user-button"
                                            >
                                                Delete account
                                            </button>
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </div>
    );
}
```

### Vue

`resources/js/pages/settings/Profile.vue`: new imports, the code ref and the confirm form after the profile form.

```vue
<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
// ...

const page = usePage();
const user = computed(() => page.props.auth.user);
const code = ref('');
</script>

<template>
    <!-- ... -->
            <div class="flex items-center gap-4">
                <Button :disabled="processing" data-test="update-profile-button"
                    >Save</Button
                >
            </div>
        </Form>

        <Form
            v-if="page.props.pendingEmail"
            v-bind="ProfileController.confirmEmail.form()"
            :options="{
                preserveScroll: true,
            }"
            class="space-y-6"
            @finish="code = ''"
            v-slot="{ errors, processing }"
        >
            <input type="hidden" name="code" :value="code" />

            <div class="grid gap-2">
                <Label for="code">
                    Enter the code we sent to {{ page.props.pendingEmail }}
                </Label>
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

            <Button :disabled="processing" data-test="confirm-email-button"
                >Confirm email</Button
            >
        </Form>
    </div>
```

`resources/js/components/DeleteUser.vue`:

```vue
<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';

const code = ref('');
</script>

<template>
    <div class="space-y-6">
        <Heading
            variant="small"
            title="Delete account"
            description="Delete your account and all of its resources"
        />
        <div
            class="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10"
        >
            <div class="relative space-y-0.5 text-red-600 dark:text-red-100">
                <p class="font-medium">Warning</p>
                <p class="text-sm">
                    Please proceed with caution, this cannot be undone.
                </p>
            </div>
            <Dialog @update:open="code = ''">
                <DialogTrigger as-child>
                    <Button variant="destructive" data-test="delete-user-button"
                        >Delete account</Button
                    >
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader class="space-y-3">
                        <DialogTitle
                            >Are you sure you want to delete your
                            account?</DialogTitle
                        >
                        <DialogDescription>
                            Once your account is deleted, all of its resources
                            and data will also be permanently deleted. We will
                            email you a code to confirm.
                        </DialogDescription>
                    </DialogHeader>

                    <Form
                        v-bind="ProfileController.sendDeleteCode.form()"
                        :options="{
                            preserveScroll: true,
                        }"
                        class="space-y-2"
                        v-slot="{ errors, processing }"
                    >
                        <Button
                            type="submit"
                            variant="secondary"
                            :disabled="processing"
                            data-test="send-delete-code-button"
                        >
                            Email me a code
                        </Button>
                        <InputError :message="errors.code" />
                    </Form>

                    <Form
                        v-bind="ProfileController.destroy.form()"
                        :options="{
                            preserveScroll: true,
                        }"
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

                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button variant="secondary">Cancel</Button>
                            </DialogClose>

                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                                data-test="confirm-delete-user-button"
                            >
                                Delete account
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
```

The OTP input of the Vue kit has no `name` here, so a hidden `code` input carries the value, the same way the two-factor challenge page of the kit does it.

### Tests

Four tests in `tests/Feature/Settings/ProfileUpdateTest.php` check the old behavior: `test_profile_information_can_be_updated`, `test_email_is_stored_in_lowercase_so_the_user_can_still_log_in`, `test_user_can_delete_their_account` and `test_correct_password_must_be_provided_to_delete_account`. Replace them with these three. The first one also checks that the new address is stored in lowercase.

```php
use App\Models\User;
use App\OtpActions\ChangeEmailAction;
use App\OtpActions\DeleteAccountAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Tests\TestCase;

// ...

    public function test_email_changes_only_after_the_code_sent_to_the_new_address()
    {
        ActionOtp::fake('123456');

        $user = User::factory()->unverified()->create();

        $this
            ->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'New@Example.com',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        ActionOtp::assertSent(ChangeEmailAction::class, fn (ChangeEmailAction $action) => $action->email === 'new@example.com');
        $this->assertSame('Test User', $user->refresh()->name);
        $this->assertNotSame('new@example.com', $user->email);

        $this
            ->from(route('profile.edit'))
            ->post(route('profile.confirm-email'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertNotSame('new@example.com', $user->refresh()->email);

        $this
            ->post(route('profile.confirm-email'), ['code' => '123456'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('new@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_confirming_the_new_email_needs_a_recent_password_confirmation()
    {
        ActionOtp::fake('123456');

        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'new@example.com',
            ]);

        $this
            ->post(route('profile.confirm-email'), ['code' => '123456'])
            ->assertRedirect(route('password.confirm'));

        $this->assertNotSame('new@example.com', $user->refresh()->email);
    }

    // ...

    public function test_account_is_deleted_only_with_the_emailed_code()
    {
        ActionOtp::fake('123456');

        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->post(route('profile.delete-code'))
            ->assertSessionHasNoErrors();

        ActionOtp::assertSent(DeleteAccountAction::class);

        $this
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['code' => '000000'])
            ->assertSessionHasErrors('code')
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh());

        $this
            ->delete(route('profile.destroy'), ['code' => '123456'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }
```

## 3. Livewire

The Livewire kit needs no routes or controllers. The two components call the package directly.

### Profile

`resources/views/pages/settings/⚡profile.blade.php`. The class gets the `code` and `pendingEmail` properties, one more line in `mount()`, a new `updateProfileInformation()` and `confirmEmail()`. The rest of the class stays as it is.

```php
<?php

use App\Concerns\ProfileValidationRules;
use App\OtpActions\ChangeEmailAction;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\OtpStatus;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    public string $email = '';
    public string $code = '';

    #[Locked]
    public ?string $pendingEmail = null;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
        $this->pendingEmail = Session::get('change_email.address');
    }

    /**
     * Update the name. A new email address waits for the code sent to it.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        $validated = $this->validate($this->profileRules($user->id));

        $user->update(['name' => $validated['name']]);

        if ($validated['email'] === $user->email) {
            // Saving the current address cancels a pending change.
            $pending = Session::pull('change_email');

            if ($pending !== null) {
                ActionOtp::to($user->id)->for('change-email')->withChallenge($pending['challenge'])->clear();
            }

            $this->pendingEmail = null;

            Flux::toast(variant: 'success', text: __('Profile updated.'));

            return;
        }

        $result = ActionOtp::to($user->id)->for('change-email')->send(
            new ChangeEmailAction($user->id, $validated['email']),
            Notification::route('mail', $validated['email']),
        );

        if ($result->status !== OtpStatus::Sent) {
            $this->addError('email', $result->message);

            return;
        }

        // Keep the challenge: Livewire::test() runs without the session middleware.
        Session::put('change_email', ['address' => $validated['email'], 'challenge' => $result->challenge]);

        $this->pendingEmail = $validated['email'];

        Flux::toast(text: __('We sent a code to :email.', ['email' => $this->pendingEmail]));
    }

    /**
     * Change the email once the code sent to the new address matches.
     */
    public function confirmEmail(): void
    {
        // Like password.confirm on a route: the code proves the address, the confirmation the person.
        if (now()->unix() - (int) Session::get('auth.password_confirmed_at', 0) > (int) config('auth.password_timeout', 10800)) {
            Session::put('url.intended', route('profile.edit'));

            $this->redirect(route('password.confirm'));

            return;
        }

        $this->validate(['code' => ['required', 'string']]);

        $result = ActionOtp::to(Auth::user()->id)
            ->for('change-email')
            ->withChallenge(Session::get('change_email.challenge'))
            ->verify($this->code);

        $this->reset('code');

        if (! $result->ok()) {
            $this->addError('code', $result->message);

            return;
        }

        Session::forget('change_email');
        $this->pendingEmail = null;

        Flux::toast(variant: 'success', text: __('Email updated.'));
    }

    // ...
}; ?>
```

`$pendingEmail` is `#[Locked]`, so the browser cannot change it. Livewire calls do not pass route middleware, so `confirmEmail()` checks the password confirmation itself, with the same session mark and timeout as `password.confirm`. In the template, the confirm form goes after the profile form:

```blade
{{-- ... --}}
            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full" data-test="update-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                </div>

            </div>
        </form>

        @if ($pendingEmail)
            <form wire:submit="confirmEmail" class="my-6 w-full space-y-6">
                <flux:otp wire:model="code" name="code" length="6" :label="__('Enter the code we sent to :email', ['email' => $pendingEmail])" />

                <flux:button variant="primary" type="submit" data-test="confirm-email-button">
                    {{ __('Confirm email') }}
                </flux:button>
            </form>
        @endif
{{-- ... --}}
```

### Delete account

`resources/views/pages/settings/⚡delete-user-modal.blade.php`:

```blade
<?php

use App\OtpActions\DeleteAccountAction;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\OtpStatus;
use Livewire\Component;

new class extends Component {
    public string $code = '';

    /**
     * Email the code that confirms the account deletion.
     */
    public function sendCode(): void
    {
        $user = Auth::user();

        $result = ActionOtp::to($user->id)->for('delete-account')->send(new DeleteAccountAction($user->id), $user);

        if ($result->status !== OtpStatus::Sent) {
            $this->addError('code', $result->message);

            return;
        }

        // Keep the challenge: Livewire::test() runs without the session middleware.
        Session::put('delete_account.challenge', $result->challenge);

        Flux::toast(text: __('We sent a code to :email.', ['email' => $user->email]));
    }

    /**
     * Delete the currently authenticated user once the emailed code matches.
     */
    public function deleteUser(): void
    {
        $this->validate(['code' => ['required', 'string']]);

        $result = ActionOtp::to(Auth::user()->id)
            ->for('delete-account')
            ->withChallenge(Session::get('delete_account.challenge'))
            ->verify($this->code);

        if (! $result->ok()) {
            $this->reset('code');
            $this->addError('code', $result->message);

            return;
        }

        // DeleteAccountAction deleted the user. logout() would save it again
        // to cycle the remember token, logoutCurrentDevice() does not.
        Auth::logoutCurrentDevice();
        Session::invalidate();
        Session::regenerateToken();

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    <form method="POST" wire:submit="deleteUser" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('Are you sure you want to delete your account?') }}</flux:heading>

            <flux:subheading>
                {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. We will email you a code to confirm.') }}
            </flux:subheading>
        </div>

        <flux:button wire:click="sendCode" data-test="send-delete-code-button">
            {{ __('Email me a code') }}
        </flux:button>

        <flux:otp wire:model="code" name="code" length="6" :label="__('Code')" />

        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                {{ __('Delete account') }}
            </flux:button>
        </div>
    </form>
</flux:modal>
```

`<flux:otp>` is part of free Flux. The kit already uses it on its two-factor pages.

Both components keep the challenge from `send()` in the session and pass it to `withChallenge()`. In the browser the package finds the challenge in the session on its own. `Livewire::test()` runs component calls without middleware, so there is no request session to bind the challenge to, and `verify()` would answer "No code found." Keeping the challenge yourself works in both cases.

### Tests

Replace the same four tests in `tests/Feature/Settings/ProfileUpdateTest.php` with these three:

```php
use App\Models\User;
use App\OtpActions\ChangeEmailAction;
use App\OtpActions\DeleteAccountAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Livewire\Livewire;
use Tests\TestCase;

// ...

    public function test_email_changes_only_after_the_code_sent_to_the_new_address(): void
    {
        ActionOtp::fake('123456');

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $component = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'New@Example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors()
            ->assertSet('pendingEmail', 'new@example.com');

        ActionOtp::assertSent(ChangeEmailAction::class, fn (ChangeEmailAction $action) => $action->email === 'new@example.com');
        $this->assertEquals('Test User', $user->refresh()->name);
        $this->assertNotEquals('new@example.com', $user->email);

        $component
            ->set('code', '000000')
            ->call('confirmEmail')
            ->assertHasErrors(['code']);

        $this->assertNotEquals('new@example.com', $user->refresh()->email);

        $component
            ->set('code', '123456')
            ->call('confirmEmail')
            ->assertHasNoErrors()
            ->assertSet('pendingEmail', null);

        $user->refresh();

        $this->assertEquals('new@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_confirming_the_new_email_needs_a_recent_password_confirmation(): void
    {
        ActionOtp::fake('123456');

        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('email', 'new@example.com')
            ->call('updateProfileInformation')
            ->set('code', '123456')
            ->call('confirmEmail')
            ->assertRedirect(route('password.confirm'));

        $this->assertNotEquals('new@example.com', $user->refresh()->email);
    }

    // ...

    public function test_account_is_deleted_only_with_the_emailed_code(): void
    {
        ActionOtp::fake('123456');

        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.delete-user-modal')
            ->call('sendCode')
            ->assertHasNoErrors();

        ActionOtp::assertSent(DeleteAccountAction::class);

        $component
            ->set('code', '000000')
            ->call('deleteUser')
            ->assertHasErrors(['code']);

        $this->assertNotNull($user->fresh());

        $component
            ->set('code', '123456')
            ->call('deleteUser')
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertNull($user->fresh());
        $this->assertFalse(auth()->check());
    }
```

## Notes

- During the send cooldown, and after too many wrong codes, `send()` returns `throttled` with the message "Too many attempts. Try again later." Check for `OtpStatus::Throttled` if you want your own text for the cooldown.
- If someone takes the new address after the code was sent, the error shows on the `code` field.
- A pending change stays in the session until it is confirmed, cancelled or replaced. After the code expires, confirming fails and the user saves the address again to get a new code.
- The code fields expect six digits, the package default. If you change `code_length` or `code_format`, change the fields to match.
- In the React and Vue kits deletion still sits behind the `verified` middleware, and the Livewire kit still shows the delete form only to verified users.
- The [confirm with a code recipe](confirm-with-a-code.md) lets users without a password pass the password confirmation of the email change with a code sent to their current address.
- Consider mailing the old address once the email has changed, so the owner notices a change they did not make.
- The recipes assume the magic link is off, the default. With `ACTION_OTP_LINK=true` the code mail also carries a link, and following it runs the action through the package route, without the logout of the controller. Keep the link off, or send these codes with an own notification through `#[SendWith]`.
- The default code mail says that an unrequested code can be ignored. For the delete code, an own notification through `#[SendWith]` can tell the user to change their password instead.
