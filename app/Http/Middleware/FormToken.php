<?php

namespace App\Http\Middleware;

use App\Support\Mobile\Mobile;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/** The website's form token check. The phone app proves itself with its own token (MobileSignIn), so it has no form. */
class FormToken extends ValidateCsrfToken
{
    protected function inExceptArray($request)
    {
        return Mobile::on($request) || parent::inExceptArray($request);
    }
}
