<?php

namespace Jtargosz\ActionOtp\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        foreach (glob(__DIR__.'/../../lang/*/action-otp.php') ?: [] as $file) {
            yield basename(dirname($file)) => [$file];
        }
    }

    #[DataProvider('locales')]
    public function test_locale_has_exactly_the_english_keys(string $file): void
    {
        $this->assertSame(
            self::keys(require __DIR__.'/../../lang/en/action-otp.php'),
            self::keys(require $file)
        );
    }

    #[DataProvider('locales')]
    public function test_placeholders_match_english(string $file): void
    {
        $en = self::flatten(require __DIR__.'/../../lang/en/action-otp.php');

        foreach (self::flatten(require $file) as $key => $text) {
            preg_match_all('/:[a-z]+/', $en[$key], $expected);
            preg_match_all('/:[a-z]+/', $text, $actual);
            sort($expected[0]);
            sort($actual[0]);

            $this->assertSame($expected[0], $actual[0], "Placeholders differ for {$key}.");
        }
    }

    /**
     * @param  array<string, mixed>  $lines
     * @return list<string>
     */
    private static function keys(array $lines): array
    {
        $keys = array_keys(self::flatten($lines));
        sort($keys);

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $lines
     * @return array<string, string>
     */
    private static function flatten(array $lines, string $prefix = ''): array
    {
        $flat = [];

        foreach ($lines as $key => $value) {
            if (is_array($value)) {
                $flat += self::flatten($value, $prefix.$key.'.');
            } else {
                $flat[$prefix.$key] = (string) $value;
            }
        }

        return $flat;
    }
}
