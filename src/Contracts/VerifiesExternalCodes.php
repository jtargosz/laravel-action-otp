<?php

namespace Jtargosz\ActionOtp\Contracts;

use Closure;
use Jtargosz\ActionOtp\Support\OtpResult;

/**
 * Codes that something else checks, such as an authenticator app (Fortify,
 * Filament) or an SMS service that keeps its own codes. Kept apart from
 * ManagesCodes, so classes that implement ManagesCodes keep working.
 */
interface VerifiesExternalCodes
{
    /**
     * Runs the action once when $check accepts the code. Nothing is sent and
     * no pending code is needed. Wrong codes count towards the same lockout
     * as sent codes of this identifier, and a locked identifier does not
     * reach $check.
     *
     * @param  Closure(string): bool  $check  gets the trimmed code. Only true accepts it.
     */
    public function verifyWith(VerifiableAction $action, string $code, Closure $check): OtpResult;
}
