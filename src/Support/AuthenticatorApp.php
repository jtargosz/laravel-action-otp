<?php

namespace Jtargosz\ActionOtp\Support;

use Closure;

/**
 * Checks for verifyWith() that use the authenticator app a user set up for
 * two-factor login.
 */
final class AuthenticatorApp
{
    /**
     * The Fortify check for a user with two-factor login turned on (and
     * confirmed, when Fortify asks for that). Null without Fortify or when
     * the user has no app set up, so the caller can send a code instead.
     *
     * Fortify's provider rejects a code that was already used, also one used
     * to log in, and every older code.
     *
     * @return (Closure(string): bool)|null
     */
    public static function fortify(object $user): ?Closure
    {
        $provider = 'Laravel\\Fortify\\Contracts\\TwoFactorAuthenticationProvider';
        $fortify = 'Laravel\\Fortify\\Fortify';

        if (! interface_exists($provider) || ! method_exists($user, 'hasEnabledTwoFactorAuthentication')) {
            return null;
        }

        if ($user->hasEnabledTwoFactorAuthentication() !== true) {
            return null;
        }

        return static function (string $code) use ($user, $provider, $fortify): bool {
            $secret = data_get($user, 'two_factor_secret');

            if (! is_string($secret) || $secret === '') {
                return false;
            }

            // Newer Fortify versions can use their own encrypter, older ones use the app key.
            // @phpstan-ignore function.alreadyNarrowedType (true only for the installed version)
            $encrypter = method_exists($fortify, 'currentEncrypter') ? $fortify::currentEncrypter() : app('encrypter');

            return app($provider)->verify($encrypter->decrypt($secret), $code) === true;
        };
    }
}
