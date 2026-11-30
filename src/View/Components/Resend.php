<?php

namespace Jtargosz\ActionOtp\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\View\Component;

/**
 * <x-action-otp::resend action="/otp/resend" />: POST form whose button counts
 * down the send cooldown. The countdown is a hint only, the server enforces
 * the cooldown. Without JavaScript the button is enabled.
 */
class Resend extends Component
{
    public int $seconds;

    public string $id;

    public function __construct(
        public string $action,
        public ?string $identifier = null,
        public ?string $purpose = null,
        public ?string $challenge = null,
        ?int $seconds = null,
        public ?string $nonce = null,
        public ?string $label = null,
    ) {
        $this->seconds = max(0, $seconds ?? (int) config('action-otp.send_cooldown', 30));
        $this->id = 'action-otp-resend-'.Str::lower(Str::random(8));
    }

    /**
     * @return array<string, string>
     */
    public function hiddenFields(): array
    {
        return array_filter([
            'identifier' => $this->identifier,
            'purpose' => $this->purpose,
            'challenge' => $this->challenge,
        ], fn (?string $value) => $value !== null && $value !== '');
    }

    public function render(): View
    {
        return view('action-otp::components.resend');
    }
}
