<?php

namespace Jtargosz\ActionOtp\Tests\Fixtures;

use Illuminate\Auth\GenericUser;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * A user with Fortify's two-factor columns, for AuthenticatorAppTest.
 */
class FortifyUser extends GenericUser
{
    use TwoFactorAuthenticatable;
}
