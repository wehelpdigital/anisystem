<?php

namespace App\Support\Mobile;

use Illuminate\Http\Request;

/** Whether this request is the phone app's, set by the MobileSignIn middleware once the token is proven. */
final class Mobile
{
    public const FLAG = 'mobile.user';

    public static function on(?Request $request = null): bool
    {
        return (bool) ($request ?? request())->attributes->get(self::FLAG);
    }
}
