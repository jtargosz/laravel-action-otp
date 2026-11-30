<?php

namespace Jtargosz\ActionOtp\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use Jtargosz\ActionOtp\Contracts\VerifiableAction;
use Jtargosz\ActionOtp\Support\ActionPolicy;

/**
 * <x-action-otp::code-input />: one text field with one-time-code autofill.
 * Format and length come from the props, the action's attributes or config.
 */
class CodeInput extends Component
{
    public string $format;

    public int $length;

    public string $id;

    /**
     * @param  class-string<VerifiableAction>|null  $action
     * @param  string|null  $label  null uses the translated default, '' renders no label
     */
    public function __construct(
        public string $name = 'code',
        ?string $format = null,
        ?int $length = null,
        ?string $action = null,
        public ?string $label = null,
        ?string $id = null,
    ) {
        $policy = $action === null ? null : ActionPolicy::forClass($action);

        $this->format = $format ?? $policy->format ?? (string) config('action-otp.code_format', 'numeric');
        $this->length = max(1, min(64, $length ?? $policy->length ?? (int) config('action-otp.code_length', 6)));
        $this->id = $id ?? $name;
    }

    /**
     * @return array<string, string|int|bool>
     */
    public function inputAttributes(?string $error): array
    {
        $attributes = [
            'type' => 'text',
            'id' => $this->id,
            'name' => $this->name,
            'autocomplete' => 'one-time-code',
            'maxlength' => $this->length,
            'required' => true,
        ];

        $attributes += $this->format === 'numeric'
            ? ['inputmode' => 'numeric', 'pattern' => '[0-9]*']
            : ['autocapitalize' => 'characters', 'spellcheck' => 'false'];

        if ($error !== null) {
            $attributes['aria-invalid'] = 'true';
            $attributes['aria-describedby'] = $this->id.'-error';
        }

        return $attributes;
    }

    public function render(): View
    {
        return view('action-otp::components.code-input');
    }
}
