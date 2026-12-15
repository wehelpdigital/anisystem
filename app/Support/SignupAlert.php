<?php

namespace App\Support;

use App\Models\AsEmailTask;
use App\Models\AsSiteSetting;
use App\Models\User;
use App\Services\MailService;
use Illuminate\Http\Request;

/**
 * A note to the team when someone new signs up (2026-12-01, the owner: "send me an email notification ... when
 * someone new registers to the app").
 *
 * One email per new account, from the email form or from Google, sent after the page has answered so a signup
 * never waits on a mail server. The words are the mother app's template team_new_signup (switch it off there and
 * the notes stop). The address lives on the settings shelf, alerts.signupTo (several allowed, comma separated),
 * else SIGNUP_ALERT_TO, so it stays out of this public repo.
 */
final class SignupAlert
{
    public const TEMPLATE = 'team_new_signup';

    public const SETTING = 'alerts.signupTo';

    /** Called where an account is born: what the browser knows is read now, the email goes after the answer. */
    public static function later(User $user, Request $request, string $way): void
    {
        $extra = [
            'plan' => (string) ($request->input('plan') ?: $request->session()->get('signup.plan') ?: ''),
            'guide' => (string) (ContentGate::readPath($request->session()->get('gate.read')) ?: ''),
        ];
        $id = (int) $user->id;
        $go = fn () => rescue(fn () => self::send($id, $way, $extra), 0, true);

        app()->runningInConsole() ? $go() : app()->terminating($go);
    }

    /** Where the notes go. */
    public static function recipients(): array
    {
        $raw = (string) (rescue(fn () => AsSiteSetting::get(self::SETTING), null, false) ?: config('anisystem.signup_alert_to', ''));

        return array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[\s,;]+/', strtolower($raw)) ?: []),
            fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL)
        )));
    }

    /** @return int how many addresses it went to */
    public static function send(int $userId, string $way, array $extra = []): int
    {
        $user = User::active()->find($userId);
        $to = self::recipients();
        if (! $user || ! $to) {
            return 0;
        }
        // One note per account, whoever calls twice.
        if (AsEmailTask::where('templateKey', self::TEMPLATE)->where('relatedType', 'user')->where('relatedId', $userId)->exists()) {
            return 0;
        }

        $tags = self::tags($user, $way, $extra);
        $sent = 0;
        foreach ($to as $address) {
            $ok = app(MailService::class)->sendTemplate(self::TEMPLATE, $address, 'anee.io team', $tags,
                ['relatedType' => 'user', 'relatedId' => $userId]);
            $sent += $ok ? 1 : 0;
        }

        return $sent;
    }

    /** A site as a person names it: "www.google.com/" is Google search, "chatgpt.com" is ChatGPT. */
    private static function site(string $raw, bool $referrer): string
    {
        $host = strtolower(trim((string) preg_replace('#^[a-z]+://#i', '', $raw)));
        $host = (string) preg_replace('#^(www|m|l|lm|web)\.#', '', explode('/', $host)[0]);
        // First match wins: Gemini before Google, Copilot before Bing.
        $names = [
            '/^gemini\.google/' => 'Gemini', '/copilot/' => 'Copilot',
            '/(^|\.)google\.|^google$/' => $referrer ? 'Google search' : 'Google', '/(^|\.)bing\.com$|^bing$/' => $referrer ? 'Bing search' : 'Bing',
            '/(^|\.)(facebook\.com|fb\.com)$|^(facebook|fb)$/' => 'Facebook', '/chatgpt|openai/' => 'ChatGPT', '/perplexity/' => 'Perplexity',
            '/(^|\.)youtube\.com$|^youtube$/' => 'YouTube', '/tiktok/' => 'TikTok', '/instagram/' => 'Instagram',
            '/(^|\.)yahoo\./' => 'Yahoo', '/duckduckgo/' => 'DuckDuckGo',
        ];
        foreach ($names as $re => $name) {
            if (preg_match($re, $host)) {
                return $name;
            }
        }

        return $host !== '' ? $host : $raw;
    }

    /** The template's tags, every one filled and made safe: the stored body has no room for "if". */
    public static function tags(User $user, string $way, array $extra = []): array
    {
        $tz = 'Asia/Manila';
        $google = $way === 'google';
        $name = trim($user->firstName . ' ' . $user->lastName) ?: (string) $user->email;
        $plan = trim((string) ($extra['plan'] ?? ''));
        $guide = trim((string) ($extra['guide'] ?? ''));

        // The road they took here (VisitorJourney), the ad tags as a second witness (SignupSource).
        $road = rescue(fn () => VisitorJourney::forUser((int) $user->id), null, false);
        $utm = $road['utm'] ?? null;
        if (! $utm) {
            $ad = rescue(fn () => \Illuminate\Support\Facades\DB::table('as_signup_sources')->where('userId', $user->id)->first(), null, false);
            $utm = $ad ? array_filter(['source' => $ad->source, 'medium' => $ad->medium, 'campaign' => $ad->campaign]) : null;
        }
        if (! empty($utm['source'])) {
            $more = implode(', ', array_filter([$utm['medium'] ?? null, $utm['campaign'] ?? null]));
            $from = self::site((string) $utm['source'], false) . ($more !== '' ? ' (' . $more . ')' : '');
        } elseif (! empty($road['referrer'])) {
            $from = self::site((string) $road['referrer'], true);
        } else {
            $from = $road ? 'Typed the address, a bookmark or an app' : 'Not known';
        }

        $page = fn (?string $path) => $path
            ? '<a href="' . e(url($path)) . '" style="color:#3d6b22;text-decoration:underline;">' . e($path) . '</a>'
            : 'Not known';
        $before = 'Not known';
        if ($road) {
            $views = (int) ($road['views'] ?? 0);
            $visits = (int) ($road['visits'] ?? 1);
            $before = $views . ' ' . ($views === 1 ? 'page' : 'pages') . ' over ' . $visits . ' ' . ($visits === 1 ? 'visit' : 'visits')
                . (! empty($road['took']) ? ', ' . $road['took'] . ' from the first page' : '');
        }

        $today = now($tz)->startOfDay();
        $count = fn ($q) => number_format((int) rescue(fn () => $q->count(), 0, false));

        return [
            'memberName' => e($name),
            'memberEmail' => e((string) $user->email),
            'memberPhone' => e((string) $user->phone) ?: 'Not given',
            'occupation' => e(User::OCCUPATIONS[$user->occupation] ?? '') ?: 'Not given',
            'signupWay' => $google ? 'Google' : 'the email form',
            // The farm, the study or the reason, and where they say they heard of us (SignupAnswers, 2026-12-15).
            'aboutThem' => e(SignupAnswers::about(SignupAnswers::of((int) $user->id))),
            'heardFrom' => e(SignupAnswers::heard(SignupAnswers::of((int) $user->id))),
            'confirmState' => $google ? 'Yes, Google vouched for it' : 'Not yet: they pay first, then type the code we email them',
            'planPicked' => $plan !== '' ? e((string) (config('tiers.' . $plan . '.name') ?: $plan)) : 'None yet, they choose one before paying',
            'guidePage' => $guide !== '' ? $page($guide) : 'No guide, they came for the app',
            'cameFrom' => e($from),
            'firstPage' => $page($road['landing'] ?? null),
            'beforeSignup' => e($before),
            'device' => e((string) ($road['device'] ?? '')) ?: 'Not known',
            'signedAt' => now($tz)->format('M j, Y, g:i A'),
            'todayCount' => $count(User::active()->where('created_at', '>=', $today)),
            'monthCount' => $count(User::active()->where('created_at', '>=', $today->copy()->startOfMonth())),
            'membersCount' => $count(User::active()->where('status', '!=', 'pending')),
            'clientUrl' => route('admin.clients') . '?client=' . $user->id,
        ];
    }
}
