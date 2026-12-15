<?php

namespace App\Support;

use App\Models\AsEmailTask;
use App\Models\User;
use App\Services\MailService;
use Illuminate\Support\Carbon;

/**
 * Up to three reminders for an address that was never confirmed (2026-12-01, the owner: "add an automated feature
 * that user is emailed when failed to or did not confirm email, and do this up to 3 times with fomo like last chance
 * mo na in the third email").
 *
 * WHO. A signup still pending at its link, and an active account EmailConfirm::needed() stops: an address that could
 * reach a person (EmailConfirm::reachable), not a super admin, not a crew login.
 *
 * WHEN. Counted from the first ask, which is the first email_verification mail to that address in the mail book (the
 * signup itself when there is none): reminder 1 a day later, 2 after three days, 3 after six. Two reminders are at
 * least GAP_HOURS apart, so an account met late gets them spaced rather than in a burst, and none goes out within a
 * day of a confirmation email the person asked for again. An address first asked more than WINDOW_DAYS ago is left
 * alone: a reminder out of nowhere a month later reads as spam. Sent between 7 in the morning and 9 at night, Manila.
 *
 * HOW. Templates confirm_reminder_1..3 (AniSystemEmailTemplateSeeder, edited in the mother app), each with a fresh
 * 3 digit code and the login button (since 2026-12-15; a fresh 3 day link before). The mail book row (relatedType user, relatedId the account) is the record that a reminder was sent; a
 * failed row is retried by the queue, never sent twice. Confirming stops the run at once: emailVerifiedAt is set.
 */
final class ConfirmReminders
{
    /** The reminder number => its template. */
    public const KEYS = [1 => 'confirm_reminder_1', 2 => 'confirm_reminder_2', 3 => 'confirm_reminder_3'];

    /** Days after the first ask when each reminder is due. */
    public const DUE_DAYS = [1 => 1, 2 => 3, 3 => 6];

    public const GAP_HOURS = 40;

    public const WINDOW_DAYS = 30;

    /** How many go out in one run at most. */
    public const PER_RUN = 50;

    /**
     * Send the reminders that are due now.
     *
     * @return array<int, array{user:int, email:string, step:int, sent:bool}> what was sent (or, dry, would be)
     */
    public static function run(bool $dry = false, ?Carbon $now = null): array
    {
        $now = $now ?: now();
        $hour = (int) $now->copy()->timezone('Asia/Manila')->format('G');
        if ($hour < 7 || $hour >= 21) {
            return [];
        }

        $out = [];
        foreach (self::candidates($now) as $user) {
            if (count($out) >= self::PER_RUN) {
                break;
            }
            $step = self::dueStep($user, $now);
            if ($step === null) {
                continue;
            }
            $sent = $dry ? false : self::send($user, $step);
            $out[] = ['user' => (int) $user->id, 'email' => (string) $user->email, 'step' => $step, 'sent' => $sent];
        }

        return $out;
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private static function candidates(Carbon $now)
    {
        return User::active()
            ->whereNull('emailVerifiedAt')
            ->whereIn('status', ['pending', 'active'])
            ->orderBy('id')
            ->get()
            ->filter(function (User $u) {
                if ($u->status === 'active') {
                    return EmailConfirm::needed($u);
                }

                // Since 2026-12-15 the payment comes first: a signup that has not paid gets the payment reminders
                // (SignupReminders), and only one that paid and never typed its code gets these.
                return ! $u->isSuperAdmin() && EmailConfirm::reachable($u) && SignupFlow::paid($u);
            })
            ->values();
    }

    /** Which reminder this account is owed now, or null. */
    public static function dueStep(User $user, Carbon $now): ?int
    {
        $email = trim((string) $user->email);
        // The first ask: the link, or since 2026-12-15 the 3 digit code (mailed after the payment).
        $firstAsk = AsEmailTask::where('toEmail', $email)->whereIn('templateKey', ['email_verification', 'email_code'])->min('created_at');
        $anchor = $firstAsk ? Carbon::parse($firstAsk) : $user->created_at;
        if (! $anchor || $anchor->lt($now->copy()->subDays(self::WINDOW_DAYS))) {
            return null;
        }

        $done = AsEmailTask::where('relatedType', 'user')->where('relatedId', $user->id)
            ->whereIn('templateKey', array_values(self::KEYS));
        $count = (clone $done)->count();
        $step = $count + 1;
        if ($step > count(self::KEYS) || $now->lt($anchor->copy()->addDays(self::DUE_DAYS[$step]))) {
            return null;
        }
        $last = (clone $done)->max('created_at');
        if ($last && $now->lt(Carbon::parse($last)->addHours(self::GAP_HOURS))) {
            return null;
        }
        $lastAsk = AsEmailTask::where('toEmail', $email)->whereIn('templateKey', ['email_verification', 'email_code'])->max('created_at');
        if ($lastAsk && $now->lt(Carbon::parse($lastAsk)->addHours(20))) {
            return null;
        }

        return $step;
    }

    /** Mail reminder $step to this account with a fresh link. False when its template is missing or switched off. */
    public static function send(User $user, int $step): bool
    {
        $key = self::KEYS[$step] ?? null;
        $mail = app(MailService::class);
        if (! $key || ! $mail->render($key, [], $user)) {
            return false;
        }

        // A fresh 3 digit code, and the way in to type it (2026-12-15: a code, not a link). The tag keeps its old
        // name, so a template edited in the mother app still has a working button.
        return $mail->sendTemplateToUser($key, $user, ['verifyUrl' => route('login'), 'code' => EmailConfirm::newCode($user)], [
            'relatedType' => 'user',
            'relatedId' => $user->id,
        ]);
    }
}
