<?php

namespace App\Support;

use App\Models\AsEmailTask;
use App\Models\User;
use App\Services\MailService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Up to three emails for a signup that stopped before paying (2026-12-15, the owner: "will send abandonment emails if
 * client did not continue to pay or so. note that these emails of abandonment should also be setup in the mother
 * software").
 *
 * WHO. A pending account made by the new form (it has signup answers), within WINDOW_DAYS, with an address that can
 * reach a person, and no plan order sent yet (SignupFlow::paid). One that paid and never typed its code gets the
 * confirm reminders instead (ConfirmReminders).
 *
 * WHEN. Counted from the signup: 2 hours, a day, three days. At least GAP_HOURS apart; between 7 in the morning and
 * 9 at night, Manila.
 *
 * HOW. Templates signup_pay_reminder_1..3 (AniSystemEmailTemplateSeeder), listed and edited in the mother app with the
 * rest; switching one off there stops it. The mail book row (relatedType user, relatedId the account) is the record.
 * Paying stops the run at once.
 */
final class SignupReminders
{
    public const KEYS = [1 => 'signup_pay_reminder_1', 2 => 'signup_pay_reminder_2', 3 => 'signup_pay_reminder_3'];

    /** Hours after the signup when each email is due. */
    public const DUE_HOURS = [1 => 2, 2 => 24, 3 => 72];

    public const GAP_HOURS = 12;

    public const WINDOW_DAYS = 14;

    public const PER_RUN = 50;

    /** @return array<int, array{user:int, email:string, step:int, sent:bool}> */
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
        $answered = \Illuminate\Support\Facades\DB::table(SignupAnswers::TABLE)->pluck('userId')->all();

        return User::active()
            ->where('status', 'pending')
            ->whereIn('id', $answered ?: [0])
            ->where('created_at', '>=', $now->copy()->subDays(self::WINDOW_DAYS))
            ->orderBy('id')
            ->get()
            ->filter(fn (User $u) => ! $u->isSuperAdmin() && EmailConfirm::reachable($u) && ! SignupFlow::paid($u))
            ->values();
    }

    /** Which email this account is owed now, or null. */
    public static function dueStep(User $user, Carbon $now): ?int
    {
        $done = AsEmailTask::where('relatedType', 'user')->where('relatedId', $user->id)->whereIn('templateKey', array_values(self::KEYS));
        $step = (clone $done)->count() + 1;
        if ($step > count(self::KEYS) || ! $user->created_at || $now->lt($user->created_at->copy()->addHours(self::DUE_HOURS[$step]))) {
            return null;
        }
        $last = (clone $done)->max('created_at');
        if ($last && $now->lt(Carbon::parse($last)->addHours(self::GAP_HOURS))) {
            return null;
        }

        return $step;
    }

    /** Mail email $step to this account. False when its template is missing or switched off. */
    public static function send(User $user, int $step): bool
    {
        $key = self::KEYS[$step] ?? null;
        $mail = app(MailService::class);
        if (! $key || ! $mail->render($key, [], $user)) {
            return false;
        }
        $after = Cache::get('signup.after.' . $user->id);
        $plan = Plans::alias((string) (is_array($after) ? ($after['plan'] ?? '') : ''));

        return $mail->sendTemplateToUser($key, $user, [
            'planName' => in_array($plan, Plans::ladder(), true) ? Plans::name($plan) : 'the plan you chose',
            'finishUrl' => route('login'),
        ], [
            'relatedType' => 'user',
            'relatedId' => $user->id,
        ]);
    }
}
