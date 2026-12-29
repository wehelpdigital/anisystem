<?php

namespace App\Http\Controllers;

use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AccountController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions)
    {
    }

    public function index(Request $request)
    {
        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileAccount::profile($request->user());
        }

        return view('account.index', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Which hat, before the app opens.
     *
     * A person who farms their own land and also works two days a week on a
     * neighbour's saw one of those two farms — whichever the app guessed —
     * and had to find a switcher in the header to correct it. Asking once, on
     * the way in, costs a tap and removes the guess.
     */
    public function choose(Request $request)
    {
        $hats = \App\Support\UserHats::for($request->user());

        // Nothing to choose between: go where they were going. The admin
        // site is not one of the options — see UserHats::adminUrl.
        if (count($hats) < 2) {
            return redirect()->intended(route('app.dashboard'));
        }

        return view('auth.choose', [
            'hats' => $hats,
            'adminUrl' => \App\Support\UserHats::adminUrl($request->user()),
            'user' => $request->user(),
        ]);
    }

    /** Apply the chosen hat and open the app in it. */
    public function chooseApply(Request $request)
    {
        $key = (string) $request->input('hat');
        $hats = \App\Support\UserHats::for($request->user());
        $hat = collect($hats)->firstWhere('key', $key);

        if (! $hat) {
            return redirect()->route('account.choose');
        }

        if ($hat['kind'] === 'worker') {
            $request->session()->put('activeBossId', $hat['bossId']);
        } else {
            /* "My own farm" is a CHOICE, and has to be stored as one.
             *
             * Forgetting the key only said "nothing chosen yet", and the
             * fallback for somebody who owns no land of their own is the
             * first farm they work on — so a worker with no seasons of their
             * own could pick their own farm, land on it, and be standing back
             * in the boss's farm by the next page. Their own id is the
             * convention activeGrant() already reads for this. */
            $request->session()->put('activeBossId', (int) $request->user()->id);
        }

        // Asked and answered — the chooser does not appear again this session
        // unless it is asked for by name.
        $request->session()->put('hatChosen', $key);

        return redirect()->route('app.dashboard');
    }

    /**
     * Switch which farm a worker is viewing (#25). bossId 0 = their own account.
     */
    public function switchFarm(Request $request)
    {
        $bossId = (int) $request->input('bossId');
        if ($bossId === 0) {
            // Stored, not forgotten — see the chooser above for why.
            $request->session()->put('activeBossId', (int) $request->user()->id);
        } else {
            $ok = \App\Models\WorkerGrant::active()
                ->where('workerUserId', $request->user()->id)
                ->where('bossUserId', $bossId)
                ->where('status', \App\Models\WorkerGrant::STATUS_ACTIVE)
                ->exists();
            if ($ok) {
                $request->session()->put('activeBossId', $bossId);
            }
        }

        // Where the switch was for (2026-10-15: the Community notice sends the
        // page the worker was opening). Only a path inside the app.
        $next = (string) $request->input('next', '');
        if ($next !== '' && preg_match('~^/app(/|$)~', $next) && ! str_contains($next, '\\') && ! str_starts_with($next, '//') && mb_strlen($next) <= 500) {
            return redirect()->to($next);
        }

        return redirect()->route('sm.index');
    }

    public function updateProfile(Request $request)
    {
        // The country is the account's and is not changed from this form
        // (the owner's call, 2026-09-17); whatever a request says, the phone
        // rule and the saved row keep the account's own.
        $country = \App\Support\Region::of($request->user());
        $phoneRule = \App\Support\Region::phone($country);
        $request->merge([
            'phone' => \App\Support\Region::cleanPhone($request->input('phone'), $country),
        ]);
        $request->request->remove('country');

        $data = $request->validate([
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:' . $phoneRule['regex']],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'headline' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:500'],
            'profession' => ['nullable', 'string', 'max:60'],
            // Farmer, student or other (2026-11-19): the newsletter's segments read it.
            'occupation' => ['nullable', 'in:' . implode(',', array_keys(\App\Models\User::OCCUPATIONS))],
            'yearsFarming' => ['nullable', 'integer', 'min:0', 'max:120'],
            'farmSize' => ['nullable', 'string', 'max:60'],
            'cropsGrown' => ['nullable', 'string', 'max:255'],
            'farmingMethod' => ['nullable', 'string', 'max:60'],
            'allowMessages' => ['nullable', 'boolean'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'coverPos' => ['nullable', 'integer', 'min:0', 'max:100'],
        ], [
            'phone.regex' => $phoneRule['error'],
            'cover.max' => 'The cover photo must be 8 MB or smaller.',
        ]);

        // Cover is a file, not a text column — pull it out before the mass update.
        unset($data['cover']);
        $data['allowMessages'] = $request->boolean('allowMessages');
        $data['headline'] = trim((string) $request->input('headline')) ?: null;

        if ($request->hasFile('cover')) {
            $data['coverPath'] = \App\Support\MediaOptimizer::storeImageAsWebp($request->file('cover'), 'community/covers');
        }

        // Which band of the banner shows. Only meaningful alongside a photo,
        // but harmless to keep either way — a later upload resets it to 50
        // from the page, because a new photo has a new middle.
        if ($request->filled('coverPos')) {
            $data['coverPos'] = max(0, min(100, (int) $request->input('coverPos')));
        }

        // Left unanswered, the answer they gave stays.
        if (empty($data['occupation'])) {
            unset($data['occupation']);
        }
        $whoBefore = $request->user()->occupation;
        $request->user()->update($data);
        if (isset($data['occupation']) && $data['occupation'] !== $whoBefore) {
            \App\Support\Newsletter\Audience::touchUser((int) $request->user()->id);
        }

        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileAccount::said('Profile updated.');
        }

        return redirect()->route('account.index')->with('success', 'Profile updated.');
    }

    /**
     * Set or clear the profile photo.
     *
     * Its own endpoint rather than a field on the profile form: a picture is
     * the one thing people change on its own, and making them scroll to a
     * Save button to see their own face is the sort of friction that stops
     * them bothering. The browser has already shrunk it; this compresses
     * again, because what a browser sends is a courtesy, not a promise.
     */
    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'clear' => ['nullable', 'boolean'],
        ], [
            'avatar.max' => 'The photo must be 8 MB or smaller.',
        ]);

        $user = $request->user();

        if ($request->boolean('clear')) {
            $user->update(['avatarPath' => null]);

            return response()->json([
                'success' => true,
                'message' => 'Photo removed. Your initials will show instead.',
                'data' => ['url' => null],
            ]);
        }

        if (! $request->hasFile('avatar')) {
            return response()->json(['success' => false, 'message' => 'No photo was sent.'], 422);
        }

        // 512 is twice the biggest circle the app draws, which keeps it sharp
        // on a retina screen without storing a wall poster.
        // 1024, not 512: the avatar viewer shows a face at ~670 device pixels
        // on a phone, and a 512px master arrives there already soft.
        $path = \App\Support\MediaOptimizer::storeImageAsWebp($request->file('avatar'), 'community/avatars', 1024, 86);
        $user->update(['avatarPath' => $path]);

        return response()->json([
            'success' => true,
            'message' => 'Photo updated.',
            'data' => ['url' => \App\Support\MediaStore::url($path)],
        ]);
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            if (\App\Support\Mobile\Mobile::on($request)) {
                return response()->json(['success' => false, 'message' => 'Your current password is incorrect.', 'errors' => ['current_password' => ['Your current password is incorrect.']]], 422);
            }

            return back()->withErrors([
                'current_password' => 'Your current password is incorrect.',
            ]);
        }

        $user->update(['password' => $data['password']]);

        // The token carries a print of the password: this phone gets a new one, every other phone logs in again.
        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileAccount::said('Password updated.')->header('X-Anee-Token', \App\Support\Mobile\MobileToken::make($user->fresh()));
        }

        return redirect()->route('account.index')->with('success', 'Password updated.');
    }

    public function subscription(Request $request)
    {
        // The credits log lives on My Credits now; an old link still lands.
        if ($request->query('tab') === 'credits') {
            return redirect()->route('ai.credits', array_filter(['page' => $request->query('credits')]));
        }

        $user = $request->user();

        // Fresh sync against the mother system's order decisions so the page
        // always reflects the latest verify/reject state.
        $this->subscriptions->syncUser($user, force: true);

        $user->refresh();

        $subscription = $user->currentSubscription();
        $history = $user->subscriptions()->get();
        $now = \Carbon\Carbon::now('Asia/Manila');
        app(\App\Services\OrderService::class)->expireStale($user);

        $view = [
            'user' => $user,
            'subscription' => $subscription,
            // The plan in force, and any lined up after it (2026-09-30).
            'active' => $user->activeSubscription(),
            'upcoming' => $history->filter(fn ($s) => $s->status === 'active' && $s->startsAt && $s->startsAt->gt($now) && $s->expiresAt?->gt($now))->sortBy('startsAt')->values(),
            'history' => $history,
            'orders' => \App\Models\AsOrder::where('userId', $user->id)->where('status', '!=', \App\Models\AsOrder::CANCELLED)->latest('id')->limit(10)->get(),
            'reviewPlan' => app(\App\Services\OrderService::class)->inReview($user, 'plan'),
            'locked' => (bool) session('locked'),
        ];

        return \App\Support\Mobile\Mobile::on($request) ? \App\Support\Mobile\MobileAccount::subscription($view) : view('account.subscription', $view);
    }

    public function refreshSubscription(Request $request)
    {
        $this->subscriptions->syncUser($request->user(), force: true);

        return redirect()->route('account.subscription')->with('success', 'Status refreshed.');
    }
}
