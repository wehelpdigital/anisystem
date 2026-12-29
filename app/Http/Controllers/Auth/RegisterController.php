<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MailService;
use Illuminate\Http\Request;
use App\Support\SignIn;

class RegisterController extends Controller
{
    public function __construct(private MailService $mail)
    {
    }

    public function show(Request $request)
    {
        // An ad may point here directly: its tags are kept for the account.
        \App\Support\SignupSource::remember($request);
        // A guide's gate sent them: the dashboard offers the page back (App\Support\ContentGate).
        \App\Support\ContentGate::remember($request->query('read'));

        return view('auth.signup', [
            'plan' => $request->query('plan'),
            // The plan the signup offers first: a locked tool's own (?to=uhay), else the lowest (2026-12-15).
            'start' => (string) ($request->query('to') ?: $request->query('plan') ?: 'binhi'),
            // The guide they left, named on the form: they come back to it after the email link (WelcomeController).
            'reading' => \App\Support\ContentGate::waiting(),
        ]);
    }

    /**
     * Email signup: the account is born 'pending' and signed in, but it reaches only the payment and the code page
     * (2026-12-15, the owner: the payment first, then the email, "so that user pays first before registration").
     * The 3 digit code finishes it (SignupFlow); until then there is no welcome mail and no member.
     */
    public function register(Request $request)
    {
        // The app's own door has no form token, so only the app may knock (a page elsewhere cannot send its header).
        abort_if($request->routeIs('mobile.signup.send') && ! \App\Support\Mobile\MobileSignup::guest($request), 404);
        // The country first: the phone rule is the country's. Unknown or
        // missing, it is where the visitor is reading from.
        $country = \App\Support\Region::valid($request->input('country')) ?: \App\Support\Region::code();
        // While the international version is closed for maintenance, every
        // new account is a Philippine one (the form offers no other country).
        if (! \App\Support\Region::intlOpen()) {
            $country = \App\Support\Region::HOME;
        }
        $phoneRule = \App\Support\Region::phone($country);
        // Normalize phone: strip spaces, dashes and brackets before validating.
        $request->merge([
            'phone' => \App\Support\Region::cleanPhone($request->input('phone'), $country),
            'email' => trim((string) $request->input('email')),
            'country' => $country,
        ]);

        // A pending account holding this address is this same person coming back before they finished. With its
        // password they carry on where they stopped (the payment, then the code); without it, the login asks for it.
        $pending = User::active()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $request->input('email'))])
            ->where('status', 'pending')
            ->first();

        if ($pending) {
            if (! \Illuminate\Support\Facades\Hash::check((string) $request->input('password'), (string) $pending->password)) {
                if (\App\Support\Mobile\MobileSignup::guest($request)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'This email already started a sign up. Log in with its password to finish it.']);
                }

                return back()->withInput($request->except('password'))->withErrors([
                    'email' => 'This email already started a sign up. Log in with its password to finish it.',
                ]);
            }
            // Their answers may have changed since the first try.
            $occ = (string) $request->input('occupation');
            $request->validate(['occupation' => ['required', 'in:' . implode(',', array_keys(User::OCCUPATIONS))]]
                + \App\Support\SignupAnswers::rules($occ), \App\Support\SignupAnswers::MESSAGES + [
                    'occupation.required' => 'Please choose the one that fits you best.',
                ]);
            $pending->forceFill(['occupation' => $occ])->saveQuietly();
            \App\Support\SignupAnswers::record((int) $pending->id, $occ, $request);
            WelcomeController::keep((int) $pending->id, $request);
            if ($request->filled('plan')) {
                $request->session()->put('signup.plan', $request->input('plan'));
            }
            if (\App\Support\Mobile\MobileSignup::guest($request)) {
                return \App\Support\Mobile\MobileSignup::in($pending, $request, 'Welcome back. Your registration is not complete yet: pay for your plan, then verify your account.');
            }
            $this->signIn($pending, $request);

            return redirect()->to(\App\Support\SignupFlow::next($pending, $request))
                ->with('success', 'Welcome back. Your registration is not complete yet: pay for your plan, then verify your account.');
        }

        $data = $request->validate([
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'size:2'],
            'phone' => ['required', 'regex:' . $phoneRule['regex']],
            'email' => [
                'required',
                'email',
                'max:255',
                function ($attribute, $value, $fail) {
                    $exists = User::active()
                        ->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $value)])
                        ->exists();
                    if ($exists) {
                        $fail('An account with this email already exists. Please log in instead.');
                    }
                },
            ],
            // Typed twice again since 2026-12-15 (the owner: "also add a confirm password field in that page").
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            // The End User License Agreement (2026-10-28), ticked.
            'eula' => ['accepted'],
            // Who they are (2026-11-19, the owner): farmer, student or other, for the newsletter's segments.
            'occupation' => ['required', 'in:' . implode(',', array_keys(User::OCCUPATIONS))],
        // What the farmer, the student or anyone else tells us, and where they heard of us (2026-12-15).
        ] + \App\Support\SignupAnswers::rules((string) $request->input('occupation')), \App\Support\SignupAnswers::MESSAGES + [
            'eula.accepted' => 'Please read and tick the agreement to create your account.',
            'occupation.required' => 'Please choose the one that fits you best.',
            'occupation.in' => 'Please choose the one that fits you best.',
            'phone.regex' => $phoneRule['error'],
            'phone.required' => 'Please enter your mobile number.',
            'firstName.required' => 'Please enter your first name.',
            'lastName.required' => 'Please enter your last name.',
            'email.required' => 'Please enter your email address.',
            'email.email' => 'That email address does not look right. Please check it.',
            'password.required' => 'Please choose a password.',
            'password.min' => 'Your password needs at least 8 characters.',
            'password.confirmed' => 'The two passwords do not match. Please type the same one twice.',
        ]);

        $user = User::create([
            'firstName' => $data['firstName'],
            'lastName' => $data['lastName'],
            'phone' => $data['phone'],
            'country' => $country,
            'email' => $data['email'],
            'password' => $data['password'],
            'occupation' => $data['occupation'],
            'status' => 'pending',
            'deleteStatus' => 1,
        ]);

        // Nothing is mailed yet: the payment comes first, then the 3 digit code (2026-12-15, the owner).
        \App\Support\SignupAnswers::record((int) $user->id, $data['occupation'], $request);
        \App\Support\SignupSource::record($user, $request);
        // On the newsletter from this moment (the owner: "clicking next from here will still save and create the
        // account to our general nurture newsletter"): all and not members yet, until the registration is finished.
        rescue(fn () => \App\Support\Newsletter\Audience::touchUser((int) $user->id), null, true);
        \App\Support\Legal::record((int) $user->id, 'eula', \App\Support\Legal::EULA_VERSION, null, $request);
        \App\Support\SiteAnalytics::signedUp((int) $user->id, $request, 'email');
        \App\Support\MetaAds::signedUp($user, $request);
        // The pages they read on the way here, now theirs (the admin panel's client sheet shows them).
        \App\Support\VisitorJourney::claim($user, $request, 'email');
        WelcomeController::keep((int) $user->id, $request);
        // The team hears of every new account (2026-12-01), after this page has answered.
        \App\Support\SignupAlert::later($user, $request, 'email');

        if (\App\Support\Mobile\MobileSignup::guest($request)) {
            return \App\Support\Mobile\MobileSignup::in($user, $request, 'Your account is saved. Next, pay for your plan.');
        }
        // Signed in as a pending account: it reaches the payment and the code page, nothing else (EnsureEmailConfirmed).
        $this->signIn($user, $request);
        $request->session()->put('signup.email', $user->email);
        // One page view long: the next page reports the signup to the ads.
        $request->session()->flash('signup.fresh', true);
        if ($request->filled('plan')) {
            $request->session()->put('signup.plan', $request->input('plan'));
        }

        return redirect()->to(\App\Support\SignupFlow::next($user, $request))
            ->with('success', 'Your account is saved. Next, pay for your plan. Last, verify your account with the 3 digit code we email you.');
    }

    /**
     * The code page, the last step of a signup (2026-12-15): "type the 3 digit code we sent". Also where an older
     * account that never confirmed its address is asked for it. A code goes out when the page opens without a live
     * one; a pending account that has not paid yet is sent to the payment first.
     */
    public function notice(Request $request)
    {
        \App\Support\ContentGate::remember($request->query('read'));
        $user = $request->user();
        if (\App\Support\Mobile\Mobile::on($request) && ! ($this->unproven($user) && ($user->status !== 'pending' || \App\Support\SignupFlow::paid($user)))) {
            return \App\Support\Mobile\MobileSignup::state($user, $request);
        }
        if ($user && ! $this->unproven($user)) {
            // Finished already (a payment after Google or an old link finished it): the ads hear of it on the next page.
            $request->session()->reflash();

            return \App\Support\SignupFlow::landing($user, $request, (bool) $request->session()->get('signup.done'));
        }
        if ($user && $user->status === 'pending' && ! \App\Support\SignupFlow::paid($user)) {
            return redirect()->to(\App\Support\SignupFlow::next($user, $request))
                ->with('success', 'Pay for your plan first. Then you verify your account with a code we email you.');
        }
        $sent = false;
        if ($user && ! \App\Support\EmailConfirm::codeLive($user)) {
            try {
                $sent = \App\Support\EmailConfirm::sendCode($user);
            } catch (\Throwable $e) {
                // The page offers a new code.
            }
        }
        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileSignup::state($user, $request, $sent);
        }
        $order = $user ? \App\Models\AsOrder::where('userId', $user->id)->where('kind', 'plan')
            ->whereIn('status', [\App\Models\AsOrder::REVIEW, \App\Models\AsOrder::APPROVED])->latest('id')->first() : null;

        return view('auth.verify-notice', [
            'user' => $user,
            'email' => $user?->email ?: $request->session()->get('signup.email'),
            'reading' => \App\Support\ContentGate::waiting(),
            // An account that already had a login and is asked to confirm its address (2026-11-19), not a new signup.
            'existing' => $user && $user->status === 'active',
            'order' => $order,
            'justSent' => $sent || (bool) session('vn.sent'),
            'reachable' => $user ? \App\Support\EmailConfirm::reachable($user) : true,
        ]);
    }

    /** Whether the address on this signed in account is still to be proven (or its signup to be finished). */
    private function unproven(User $user): bool
    {
        return $user->status === 'pending' || (empty($user->emailVerifiedAt) && ! $user->isSuperAdmin());
    }

    /** Whether this browser's account is finished, for a page left open elsewhere. Only yes or no. */
    public function status(Request $request)
    {
        $user = $request->user();

        return response()->json(['confirmed' => (bool) ($user && ! $this->unproven($user))])
            ->header('Cache-Control', 'no-store');
    }

    /** A new code: one a minute per account, tops. */
    public function resend(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login')->with('error', 'Log in to get your code.');
        }
        if (! $this->unproven($user)) {
            return \App\Support\Mobile\Mobile::on($request) ? \App\Support\Mobile\MobileSignup::state($user, $request) : redirect()->route('verify.notice');
        }
        $sent = \App\Support\EmailConfirm::sendCode($user);
        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileSignup::state($user, $request, true, $sent ? 'A new code is on its way to ' . $user->email . '.' : 'A code went out less than a minute ago. Look in your inbox, or ask again in a minute.');
        }

        return redirect()->route('verify.notice')
            ->with($sent ? 'vn.sent' : 'vn.rest', true)
            ->with('success', $sent ? 'A new code is on its way to ' . $user->email . '.' : 'A code went out less than a minute ago. Look in your inbox, or ask again in a minute.');
    }

    /**
     * The code, typed. Right: a pending account that has paid is a member now (the registration is finished); an
     * older account is confirmed. Wrong: the page says how many tries are left.
     */
    public function code(Request $request)
    {
        $user = $request->user();
        if (! $this->unproven($user) || ($user->status === 'pending' && \App\Support\Mobile\Mobile::on($request) && ! \App\Support\SignupFlow::paid($user))) {
            return \App\Support\Mobile\Mobile::on($request) ? \App\Support\Mobile\MobileSignup::state($user, $request) : redirect()->route('verify.notice');
        }
        if ($user->status === 'pending' && ! \App\Support\SignupFlow::paid($user)) {
            return redirect()->to(\App\Support\SignupFlow::next($user, $request));
        }
        $result = \App\Support\EmailConfirm::checkCode($user, (string) $request->input('code'));
        if ($result !== 'ok') {
            $left = \App\Support\EmailConfirm::triesLeft($user);
            $say = match ($result) {
                'wrong' => 'That code is not right. Check the newest email from anee.io. ' . ($left === 1 ? 'One try left.' : $left . ' tries left.'),
                'locked' => 'Too many tries. Tap "Send a new code" and use the new one.',
                default => 'That code has run out. Tap "Send a new code" and use the new one.',
            };

            if (\App\Support\Mobile\Mobile::on($request)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['code' => $say]);
            }

            return redirect()->route('verify.notice')->withErrors(['code' => $say]);
        }

        $fresh = $user->status === 'pending';
        if ($fresh) {
            \App\Support\SignupFlow::complete($user, $request, 'email');
        } else {
            // An account that had a login but never proved its address: proven now (2026-11-19).
            $user->forceFill(['emailVerifiedAt' => now()])->saveQuietly();
        }
        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileSignup::state($user->fresh(), $request, false, $fresh ? 'Your registration is complete. Welcome to anee.io!' : 'Email confirmed. Thank you!');
        }
        $request->session()->regenerate();
        $user->forceFill(['currentSessionId' => $request->session()->getId()])->saveQuietly();

        return \App\Support\SignupFlow::landing($user->fresh(), $request, $fresh);
    }

    /** A typo in the address of a signup not finished yet: fixed here, and the code goes to the new one. */
    public function change(Request $request)
    {
        $user = $request->user();
        if ($user->status !== 'pending') {
            return \App\Support\Mobile\Mobile::on($request) ? \App\Support\Mobile\MobileSignup::state($user, $request) : redirect()->route('verify.notice');
        }
        $request->merge(['email' => trim((string) $request->input('email'))]);
        $data = $request->validate([
            'email' => [
                'required', 'email', 'max:255',
                function ($attribute, $value, $fail) use ($user) {
                    $taken = User::active()->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $value)])
                        ->where('id', '!=', $user->id)->exists();
                    if ($taken) {
                        $fail('An account with this email already exists.');
                    }
                },
            ],
        ], [
            'email.required' => 'Please enter your email address.',
            'email.email' => 'That email address does not look right. Please check it.',
        ]);
        if (mb_strtolower($data['email']) !== mb_strtolower((string) $user->email)) {
            \App\Support\EmailConfirm::forgetCode($user);
            $user->forceFill(['email' => $data['email']])->saveQuietly();
            $request->session()->put('signup.email', $user->email);
        }
        $sent = \App\Support\EmailConfirm::sendCode($user, true);
        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileSignup::state($user, $request, (bool) $sent, 'We sent a new code to ' . $user->email . '.');
        }

        return redirect()->route('verify.notice')->with('vn.sent', $sent)
            ->with('success', 'We sent a new code to ' . $user->email . '.');
    }

    /**
     * The click that proves the address. Signed and time-boxed; the hash ties
     * the link to the address it was mailed to, so a link keeps working after
     * a resend but never for a different account.
     */
    public function verify(Request $request, int $id, string $hash)
    {
        $user = User::active()->find($id);

        if (! $user || ! hash_equals(sha1(mb_strtolower($user->email)), $hash)) {
            return redirect()->route('signup')
                ->with('error', 'That confirmation link is not valid. Sign up again to get a fresh one.');
        }
        if (! in_array($user->status, ['pending', 'active'], true)) {
            return redirect()->route('login')->with('error', 'Your account is disabled.');
        }

        // The address is proven by the tap. Since 2026-12-15 the payment comes first: a pending account that has not
        // paid yet keeps the proof and is sent to pay; one that has is finished here (SignupFlow).
        $fresh = $user->status === 'pending';
        if (empty($user->emailVerifiedAt)) {
            $user->forceFill(['emailVerifiedAt' => now()])->saveQuietly();
        }
        $this->signIn($user, $request);
        \App\Support\EmailConfirm::forgetCode($user);

        if ($fresh && ! \App\Support\SignupFlow::paid($user)) {
            return redirect()->to(\App\Support\SignupFlow::next($user, $request))
                ->with('success', 'Email confirmed. Pay for your plan to finish your registration.');
        }
        if ($fresh) {
            \App\Support\SignupFlow::complete($user, $request, 'email');
        }

        return \App\Support\SignupFlow::landing($user->fresh(), $request, $fresh);
    }

    /**
     * A signed in account whose email is not confirmed asks for its code from a members' guide (2026-11-19: the
     * guides open to a confirmed email). The guide is kept, so the code brings them back to it.
     */
    public function sendMine(Request $request)
    {
        \App\Support\ContentGate::remember((string) $request->input('read'));
        if (! $this->unproven($request->user())) {
            return back()->with('success', 'Your email is confirmed already.');
        }

        return redirect()->route('verify.notice');
    }

    /** Signed in at a signup door: no box to tick here, so kept for ten days, and this browser holds the one session. */
    private function signIn(User $user, Request $request): void
    {
        SignIn::user($user, true);
        $request->session()->regenerate();
        $user->forceFill(['currentSessionId' => $request->session()->getId()])->saveQuietly();
    }
}
