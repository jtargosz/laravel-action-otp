<?php

namespace Jtargosz\ActionOtp\Tests\Feature;

use InvalidArgumentException;
use Jtargosz\ActionOtp\Support\ActionPolicy;
use Jtargosz\ActionOtp\Tests\Fixtures\AlphaEightAction;
use Jtargosz\ActionOtp\Tests\TestCase;

class ComponentsTest extends TestCase
{
    public function test_code_input_defaults_to_a_numeric_field_from_config(): void
    {
        $this->blade('<x-action-otp::code-input />')
            ->assertSee('<label for="code">Verification code</label>', false)
            ->assertSee('id="code"', false)
            ->assertSee('name="code"', false)
            ->assertSee('autocomplete="one-time-code"', false)
            ->assertSee('maxlength="6"', false)
            ->assertSee('inputmode="numeric"', false)
            ->assertSee('pattern="[0-9]*"', false)
            ->assertSee('required="required"', false)
            ->assertDontSee('aria-invalid', false)
            ->assertDontSee('role="alert"', false);
    }

    public function test_code_input_for_letter_codes(): void
    {
        config()->set('action-otp.code_length', 10);

        $this->blade('<x-action-otp::code-input format="alphanumeric" />')
            ->assertSee('maxlength="10"', false)
            ->assertSee('autocapitalize="characters"', false)
            ->assertSee('spellcheck="false"', false)
            ->assertDontSee('inputmode', false);

        $this->blade('<x-action-otp::code-input :length="4" />')
            ->assertSee('maxlength="4"', false);
    }

    public function test_code_input_reads_the_action_attributes(): void
    {
        $this->blade('<x-action-otp::code-input :action="$action" />', ['action' => AlphaEightAction::class])
            ->assertSee('maxlength="8"', false)
            ->assertSee('autocapitalize="characters"', false);
    }

    public function test_code_input_merges_attributes_and_custom_names(): void
    {
        $this->blade('<x-action-otp::code-input name="otp" id="login-otp" label="" class="w-full" placeholder="123456" />')
            ->assertSee('id="login-otp"', false)
            ->assertSee('name="otp"', false)
            ->assertSee('class="w-full"', false)
            ->assertSee('placeholder="123456"', false)
            ->assertDontSee('<label', false);

        $this->blade('<x-action-otp::code-input label="Code from SMS" />')
            ->assertSee('<label for="code">Code from SMS</label>', false);
    }

    public function test_code_input_shows_the_validation_error(): void
    {
        $this->withViewErrors(['code' => 'Code does not match.']);

        $this->blade('<x-action-otp::code-input />')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="code-error"', false)
            ->assertSee('<p id="code-error" role="alert">Code does not match.</p>', false);
    }

    public function test_code_input_label_is_translated(): void
    {
        app()->setLocale('pl');

        $this->blade('<x-action-otp::code-input />')->assertSee('Kod weryfikacyjny');
    }

    public function test_resend_renders_a_post_form_with_the_cooldown(): void
    {
        $view = $this->blade('<x-action-otp::resend action="/otp/resend" class="mt-2" />');

        $view->assertSee('<form method="POST" action="/otp/resend" class="mt-2">', false)
            ->assertSee('name="_token"', false)
            ->assertSee('data-seconds="30"', false)
            ->assertSee('data-wait="Send a new code in :seconds s"', false)
            ->assertSee('>Send a new code</button>', false)
            ->assertSee('<script', false)
            ->assertDontSee('nonce=', false)
            ->assertDontSee('type="hidden" name="identifier"', false);
    }

    public function test_resend_hidden_fields_seconds_and_nonce(): void
    {
        $this->blade(
            '<x-action-otp::resend action="/otp/resend" identifier="ann@example.com" purpose="login" :seconds="5" nonce="abc123" />'
        )
            ->assertSee('<input type="hidden" name="identifier" value="ann@example.com">', false)
            ->assertSee('<input type="hidden" name="purpose" value="login">', false)
            ->assertDontSee('name="challenge"', false)
            ->assertSee('data-seconds="5"', false)
            ->assertSee('nonce="abc123"', false);
    }

    public function test_resend_without_cooldown_has_no_script(): void
    {
        config()->set('action-otp.send_cooldown', 0);

        $this->blade('<x-action-otp::resend action="/otp/resend" />')
            ->assertSee('data-seconds="0"', false)
            ->assertDontSee('<script', false);
    }

    public function test_resend_label_is_translated(): void
    {
        app()->setLocale('pl');

        $this->blade('<x-action-otp::resend action="/otp/resend" />')
            ->assertSee('Wyślij nowy kod')
            ->assertSee('Nowy kod za :seconds s');
    }

    public function test_policy_for_class_rejects_non_actions(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ActionPolicy::forClass(\stdClass::class);
    }
}
