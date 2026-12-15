<?php

namespace App\Support;

use App\Models\User;
use App\Services\MailService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;

/**
 * Every account confirms its email before it uses anee.io (2026-11-19, the owner: "they should be verified first, we
 * need to verify the emails").
 *
 * A new email signup always did: it stays pending until its link is tapped. This closes what was left: an active
 * account whose address was never proven (made before confirmation existed, or by a door that did not ask) now meets
 * the same "check your inbox" page at the login and on its next visit, and gets its link. Proven already: a Google
 * login (Google proves it), a worker invite accepted (it was mailed to that address).
 *
 * Left alone, because no mail could reach them or nobody is there to read it: super admins, the house accounts
 * (User::SYSTEM_EMAILS) and the test and demo addresses (.test, .invalid, .local, example.com/net/org). Also a
 * worker login a boss made or linked for their crew (as_worker_grants): the boss, a confirmed account, vouches for
 * it and hands over the password, and a field hand's address is often one the boss made up, so no inbox answers.
 */
final class EmailConfirm
{
    /** Whether this account must confirm its address before going on. */
    public static function needed(?User $user): bool
    {
        if (! $user || $user->status !== 'active' || ! empty($user->emailVerifiedAt) || $user->isSuperAdmin()) {
            return false;
        }
        if (! self::reachable($user)) {
            return false;
        }

        return ! self::crewLogin((int) $user->id);
    }

    /** Whether a link mailed to this account could reach a person: not a house account, not a test or demo address. */
    public static function reachable(User $user): bool
    {
        $email = mb_strtolower(trim((string) $user->email));
        if ($email === '' || in_array($email, User::SYSTEM_EMAILS, true)) {
            return false;
        }
        $domain = (string) substr((string) strrchr($email, '@'), 1);

        return $domain !== '' && ! preg_match('/(^|\.)(test|invalid|local|localhost)$|^example\.(com|net|org)$/', $domain);
    }

    /** @var array<int, bool> */
    private static array $crew = [];

    /** Whether a boss made or linked this login for their crew (any grant still on the books). */
    private static function crewLogin(int $userId): bool
    {
        return self::$crew[$userId] ??= \App\Models\WorkerGrant::where('workerUserId', $userId)
            ->where('deleteStatus', 1)->exists();
    }

    /** A fresh confirmation link for this account: signed, good for 3 days (the emails say so). */
    public static function link(User $user): string
    {
        return URL::temporarySignedRoute('verify.email', now()->addDays(3), [
            'id' => $user->id,
            'hash' => sha1(mb_strtolower($user->email)),
        ]);
    }

    /* ------------------------------------------------------------------
     | The 3 digit code (2026-12-15, the owner: "have a code entered in the verification, not link ... 3 digit code
     | is already good"). The code page (verify.notice) asks for it; the person typing it is signed in, so they
     | proved the password first, and a code alone never opens an account. Only the newest code counts; it lasts a
     | day, takes five wrong tries, and is tied to the address it was mailed to.
     * ------------------------------------------------------------------ */

    public const CODE_HOURS = 24;

    public const CODE_TRIES = 5;

    private static function codeKey(User $user): string
    {
        return 'verify-code:' . $user->id;
    }

    private static function codeHash(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id . '|' . mb_strtolower(trim((string) $user->email)) . '|' . $code, (string) config('app.key'));
    }

    /** Whether a code mailed to this account can still be typed. */
    public static function codeLive(User $user): bool
    {
        $c = Cache::get(self::codeKey($user));

        return is_array($c) && ($c['tries'] ?? 0) < self::CODE_TRIES
            && hash_equals((string) ($c['email'] ?? ''), mb_strtolower(trim((string) $user->email)));
    }

    /** A code mailed to this address no longer counts (the address was changed, or it was used). */
    public static function forgetCode(User $user): void
    {
        Cache::forget(self::codeKey($user));
    }

    /**
     * A new 3 digit code, mailed. One a minute per account at most, as the page's button rests; true when one went
     * out now. The words live in the mother app's email editor (email_code).
     */
    public static function sendCode(User $user, bool $force = false): bool
    {
        if (! self::reachable($user)) {
            return false;
        }
        if (! $force && ! Cache::add('verify-resend:' . $user->id, 1, 60)) {
            return false;
        }
        if ($force) {
            Cache::put('verify-resend:' . $user->id, 1, 60);
        }
        $code = self::newCode($user);

        $mail = app(MailService::class);
        $tags = [
            'code' => $code,
            'thanks' => Region::as(Region::of($user), fn () => Region::t('thanks')),
        ];
        if ($mail->render('email_code', $tags, $user)) {
            return $mail->sendTemplateToUser('email_code', $user, $tags, ['userId' => $user->id]);
        }

        // A database the template has not reached yet.
        $html = EmailSkin::wrap(
            '<p>Hi ' . e((string) $user->firstName) . ',</p>'
            . '<p>Here is your code. Type it on the anee.io page to confirm your email.</p>'
            . EmailSkin::code($code)
            . EmailSkin::note('The code works for ' . self::CODE_HOURS . ' hours. If you did not sign up for anee.io, you can ignore this email.'),
            'Your code',
            ['face' => 'happy', 'eyebrow' => 'Last step', 'preheader' => 'Your anee.io code is ' . $code . '.']
        );

        return $mail->send($user->email, $user->full_name, 'Your anee.io code: ' . $code, $html, [
            'templateKey' => 'email_code',
            'userId' => $user->id,
        ]);
    }

    /** A new code for this account, kept (only the newest counts) and returned to be mailed. */
    public static function newCode(User $user): string
    {
        $code = (string) random_int(100, 999);
        Cache::put(self::codeKey($user), [
            'hash' => self::codeHash($user, $code),
            'tries' => 0,
            'email' => mb_strtolower(trim((string) $user->email)),
        ], now()->addHours(self::CODE_HOURS));

        return $code;
    }

    /**
     * Check a typed code: 'ok' (and the code is spent), 'wrong', 'none' (no code, run out, or mailed to another
     * address) or 'locked' (five wrong tries: a new code is needed).
     */
    public static function checkCode(User $user, string $typed): string
    {
        $key = self::codeKey($user);
        $c = Cache::get($key);
        if (! is_array($c) || ! hash_equals((string) ($c['email'] ?? ''), mb_strtolower(trim((string) $user->email)))) {
            return 'none';
        }
        if (($c['tries'] ?? 0) >= self::CODE_TRIES) {
            return 'locked';
        }
        $typed = preg_replace('/\D/', '', $typed) ?? '';
        if ($typed !== '' && hash_equals((string) $c['hash'], self::codeHash($user, $typed))) {
            Cache::forget($key);

            return 'ok';
        }
        $c['tries'] = ($c['tries'] ?? 0) + 1;
        Cache::put($key, $c, now()->addHours(self::CODE_HOURS));

        return $c['tries'] >= self::CODE_TRIES ? 'locked' : 'wrong';
    }

    /** Wrong tries left on the newest code. */
    public static function triesLeft(User $user): int
    {
        $c = Cache::get(self::codeKey($user));

        return is_array($c) ? max(0, self::CODE_TRIES - (int) ($c['tries'] ?? 0)) : 0;
    }

    /**
     * The confirmation link, mailed. One a minute per account at most (the same rest the inbox page shows); true when
     * one went out now. Since 2026-12-15 the signup asks for a code instead (sendCode); the link stays for the
     * reminders and for links already in inboxes.
     */
    public static function send(User $user, bool $force = false): bool
    {
        if (! $force && ! Cache::add('verify-resend:' . $user->id, 1, 60)) {
            return false;
        }
        $link = self::link($user);
        $mail = app(MailService::class);

        /* The words live in the mother app's email editor (email_verification)
         * like every other email; the view is only for a database that has
         * not been given that template yet. */
        $tags = [
            'verifyUrl' => $link,
            'thanks' => Region::as(Region::of($user), fn () => Region::t('thanks')),
        ];
        if ($mail->render('email_verification', $tags, $user)) {
            $mail->sendTemplateToUser('email_verification', $user, $tags, ['userId' => $user->id]);

            return true;
        }

        $html = Region::as(Region::of($user), fn () => view('emails.verify-email', [
            'firstName' => $user->firstName,
            'link' => $link,
        ])->render());
        $mail->send($user->email, $user->full_name, 'Confirm your email for anee.io', $html, [
            'templateKey' => 'email_verification',
            'userId' => $user->id,
        ]);

        return true;
    }
}
