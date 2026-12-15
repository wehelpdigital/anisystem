<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SuperAdminBridge;
use App\Support\SignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function show(Request $request)
    {
        // A guide's gate sent them: the dashboard offers the page back (App\Support\ContentGate).
        \App\Support\ContentGate::remember($request->query('read'));

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::active()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($credentials['email']))])
            ->first();

        $authenticated = $user && Hash::check($credentials['password'], $user->password);

        if (! $authenticated) {
            // Cross-app sign-in: a shared mother-site super admin may use their
            // admin credentials, bridged to a normal anisystem member (their own
            // schedules + full community access). Sessions stay isolated — the
            // apps use different cookies/tables (see config/session.php).
            $bridged = SuperAdminBridge::attempt($credentials['email'], $credentials['password']);
            if ($bridged) {
                $user = $bridged;
                $authenticated = true;
            }
        }

        if (! $authenticated) {
            throw ValidationException::withMessages([
                'email' => 'That email and password do not match. Please try again.',
            ]);
        }

        if (! in_array($user->status, ['pending', 'active'], true)) {
            throw ValidationException::withMessages([
                'email' => 'Your account is disabled.',
            ]);
        }

        // A day of idleness ends the session; "Keep me logged in" adds the
        // remember cookie, ten days from the last visit (see App\Support\SignIn).
        SignIn::user($user, $request->boolean('remember'));

        $request->session()->regenerate();

        // Claim the single active-session slot for this login (see
        // EnforceSingleSession) — any other open session is superseded.
        $user->forceFill(['currentSessionId' => $request->session()->getId()])->saveQuietly();

        // Right person, right password, but the signup is not finished (2026-12-15): the payment first, then the
        // 3 digit code. Signed in, they reach only those (EnsureEmailConfirmed).
        if ($user->status === 'pending') {
            $request->session()->put('signup.email', $user->email);
            $paid = \App\Support\SignupFlow::paid($user);

            return redirect()->to(\App\Support\SignupFlow::next($user, $request))
                ->with('error', $paid
                    ? 'Your registration is not complete yet. Verify your account with the 3 digit code we email you.'
                    : 'Your registration is not complete yet. Pay for your plan, then verify your account to finish it.');
        }

        // An active account whose address was never proven confirms it first, with a code (2026-11-19, 2026-12-15).
        if (\App\Support\EmailConfirm::needed($user)) {
            $request->session()->put('signup.email', $user->email);

            return redirect()->route('verify.notice')
                ->with('error', 'Please confirm your email first. We sent a 3 digit code to your inbox.');
        }

        // More than one way to use this account — ask which, rather than
        // guessing and making them undo it.
        if (\App\Support\UserHats::needsChoice($user)) {
            return redirect()->route('account.choose');
        }

        // The one exception (2026-12-03, the owner): the "Latest in Agriculture" card of a funnel email
        // opens its article inside the app, asking for a login first; that login lands on the article.
        $back = (string) $request->session()->pull('nl.return', '');
        if ($back !== '' && preg_match('~^/app/community/blog(/\d+)?$~', $back)) {
            return redirect($back);
        }

        // Always the dashboard — never the deep link that bounced them here.
        // A login is an arrival, and the owner wants every arrival to start
        // at the same front door.
        return redirect()->route('app.dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
