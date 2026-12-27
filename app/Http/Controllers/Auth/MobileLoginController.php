<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SuperAdminBridge;
use App\Support\EmailConfirm;
use App\Support\Mobile\MobileToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** Signing in from the phone app: the same rules as LoginController, answered with a token instead of a cookie. */
class MobileLoginController extends Controller
{
    public function login(Request $request)
    {
        $in = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $email = mb_strtolower(trim($in['email']));

        // Five wrong tries a minute per address and network, on top of the route's own limit.
        $key = 'mobile-login:' . sha1($email . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->no('Too many tries. Wait ' . RateLimiter::availableIn($key) . ' seconds, then try again.', 429);
        }

        $user = User::active()->whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user || ! Hash::check($in['password'], $user->password)) {
            $user = SuperAdminBridge::attempt($in['email'], $in['password']);
        }
        if (! $user) {
            RateLimiter::hit($key, 60);

            return $this->no('That email and password do not match. Please try again.', 422);
        }
        RateLimiter::clear($key);

        if (! in_array($user->status, ['pending', 'active'], true)) {
            return $this->no('Your account is disabled.', 403);
        }
        if ($user->status === 'pending' || EmailConfirm::needed($user)) {
            return $this->no('Your registration is not complete yet. Finish it on the anee.io website, then log in here.', 403);
        }

        return response()->json(['success' => true, 'token' => MobileToken::make($user), 'user' => [
            'id' => (int) $user->id,
            'firstName' => (string) $user->firstName,
            'name' => $user->full_name,
            'initials' => $user->initials,
        ]]);
    }

    private function no(string $message, int $status)
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
