<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\NewMemberWelcome;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Support\SignIn;

/**
 * "Continue with Google", hand-rolled: redirect out with a state nonce,
 * trade the returned code for tokens, read the profile, and let the person
 * in. Google vouching for an address counts as email confirmation — a
 * pending email-signup that comes back through Google is activated on the
 * spot, and a brand-new Google account is born active.
 *
 * Renders nowhere unless services.google.client_id is configured.
 */
class GoogleAuthController extends Controller
{
    public function redirect(Request $request)
    {
        if (blank(config('services.google.client_id'))) {
            return redirect()->route('login');
        }

        $state = Str::random(40);
        $request->session()->put('google.state', $state);
        // The signup form's "which best describes you", carried on the button (2026-11-19).
        if (array_key_exists((string) $request->query('occupation'), User::OCCUPATIONS)) {
            $request->session()->put('signup.occupation', (string) $request->query('occupation'));
        }
        // And the plan chosen on the signup (2026-12-15): a new account pays for it next.
        if (in_array(\App\Support\Plans::alias((string) $request->query('plan')), \App\Support\Plans::ladder(), true)) {
            $request->session()->put('signup.plan', \App\Support\Plans::alias((string) $request->query('plan')));
        }

        return redirect('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => route('google.callback'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]));
    }

    public function callback(Request $request)
    {
        $state = $request->session()->pull('google.state');

        if ($request->filled('error') || blank($request->input('code'))
            || blank($state) || ! hash_equals($state, (string) $request->input('state'))) {
            return redirect()->route('login')->with('error', 'Logging in with Google was cancelled or did not go through. Please try again.');
        }

        try {
            $tokens = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'code' => $request->input('code'),
                'grant_type' => 'authorization_code',
                'redirect_uri' => route('google.callback'),
            ])->throw()->json();

            $profile = Http::withToken($tokens['access_token'])
                ->get('https://www.googleapis.com/oauth2/v3/userinfo')
                ->throw()->json();
        } catch (\Throwable $e) {
            Log::warning('Google OAuth failed: '.$e->getMessage());

            return redirect()->route('login')->with('error', 'Logging in with Google did not go through. Please try again.');
        }

        $email = trim((string) ($profile['email'] ?? ''));
        $sub = (string) ($profile['sub'] ?? '');

        if ($email === '' || $sub === '' || ! ($profile['email_verified'] ?? false)) {
            return redirect()->route('login')->with('error', 'Google did not share a verified email for that account.');
        }

        $user = User::active()->where('googleId', $sub)->first()
            ?? User::active()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();

        if ($user && ! in_array($user->status, ['active', 'pending'], true)) {
            return redirect()->route('login')->with('error', 'Your account is disabled.');
        }

        // A new account, or a pending one Google finishes: the welcome page may follow.
        $fresh = ! $user || $user->status === 'pending';
        if ($user) {
            $patch = [];
            if (blank($user->googleId)) {
                $patch['googleId'] = $sub;
            }
            if (blank($user->emailVerifiedAt)) {
                $patch['emailVerifiedAt'] = now();
            }
            if ($patch !== []) {
                $user->forceFill($patch)->saveQuietly();
            }
            if ($user->status === 'pending') {
                // Google just proved the address the emailed link was waiting on.
                NewMemberWelcome::activate($user);
                \App\Support\SiteAnalytics::confirmed((int) $user->id, $request, 'google');
                \App\Support\MetaAds::registered($user, $request);
                \App\Support\VisitorJourney::confirmed((int) $user->id);
            }
        } else {
            $user = User::create([
                'firstName' => trim((string) ($profile['given_name'] ?? '')) ?: Str::before($email, '@'),
                'lastName' => trim((string) ($profile['family_name'] ?? '')),
                'email' => $email,
                'googleId' => $sub,
                // Where they are reading from; settable in the account later.
                // (Home only while the international version is closed.)
                'country' => (\App\Support\Region::intlOpen() ? \App\Support\Region::detect($request) : null) ?: \App\Support\Region::code(),
                // Nobody knows this password, and that is the point — the
                // account opens with Google (or a password reset later).
                'password' => Str::random(40),
                'occupation' => $request->session()->pull('signup.occupation'),
                'status' => 'pending',
                'deleteStatus' => 1,
            ]);
            NewMemberWelcome::activate($user);
            \App\Support\SignupSource::record($user, $request, 'google');
            \App\Support\SiteAnalytics::signedUp((int) $user->id, $request, 'google');
            // Google has already proved the address, so the registration is finished on the spot.
            \App\Support\SiteAnalytics::confirmed((int) $user->id, $request, 'google');
            \App\Support\MetaAds::signedUp($user, $request);
            \App\Support\MetaAds::registered($user, $request);
            \App\Support\VisitorJourney::claim($user, $request, 'google');
            // The team hears of every new account (2026-12-01), after this page has answered.
            \App\Support\SignupAlert::later($user, $request, 'google');
        }

        SignIn::user($user, true); // no box to tick at this door: kept for ten days
        $request->session()->regenerate();
        $user->forceFill(['currentSessionId' => $request->session()->getId()])->saveQuietly();
        // Google proved the address, so the registration is finished now: the next page tells the ads so.
        if ($fresh) {
            $request->session()->flash('signup.done', true);
        }

        if (\App\Support\UserHats::needsChoice($user)) {
            return redirect()->route('account.choose');
        }

        // No free plan (2026-12-15): a new account pays for the plan it chose, or chooses one.
        if ($fresh && ! \App\Support\Tier::paid($user)) {
            $tier = (string) $request->session()->pull('signup.plan', '');
            if (in_array($tier, \App\Support\Plans::ladder(), true)) {
                return redirect()->route('checkout', ['item' => $tier . ':month'])
                    ->with('success', 'Welcome to anee.io! One last step: pay for your plan and your farm opens.');
            }

            return redirect()->route('plans.choose');
        }

        // A signup that began on a members' guide chooses where to go, the guide first (Auth\WelcomeController).
        if ($fresh && \App\Support\ContentGate::waiting()) {
            return redirect()->route('signup.welcome');
        }

        // Same rule as the password door: every login lands on the dashboard.
        return redirect()->route('app.dashboard');
    }
}
