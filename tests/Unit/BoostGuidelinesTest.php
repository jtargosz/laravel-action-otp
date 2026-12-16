<?php

namespace Jtargosz\ActionOtp\Tests\Unit;

use Illuminate\Support\Facades\Blade;
use Jtargosz\ActionOtp\Tests\TestCase;

/**
 * Laravel Boost renders resources/boost/guidelines/core.blade.php with Blade
 * on boost:install. The snippets must come out as written.
 */
class BoostGuidelinesTest extends TestCase
{
    private function rendered(): string
    {
        $path = __DIR__.'/../../resources/boost/guidelines/core.blade.php';

        $this->assertFileExists($path);

        return Blade::render((string) file_get_contents($path));
    }

    public function test_guidelines_render_with_blade(): void
    {
        $text = $this->rendered();

        $this->assertStringNotContainsString('@verbatim', $text);
        $this->assertStringNotContainsString('@endverbatim', $text);

        foreach ([
            'VerifiableAction',
            'ActionOtp::to(',
            '->for(',
            '->withChallenge(',
            '->verify(',
            'otp.confirm',
            'ValidOtpCode',
            'ActionOtp::fake(',
            'action-otp:doctor',
            '<x-action-otp::code-input',
            '{{ $email }}',
            'filament-action-otp',
            'withChallenge()` when verifying',
            'docs/recipes/starter-kits.md',
            'docs/recipes/confirm-with-a-code.md',
            '->verifyWith(',
            'AuthenticatorApp::fortify(',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_every_snippet_is_closed(): void
    {
        $text = $this->rendered();

        $this->assertSame(substr_count($text, '<code-snippet'), substr_count($text, '</code-snippet>'));
        $this->assertGreaterThanOrEqual(6, substr_count($text, '<code-snippet'));
    }
}
