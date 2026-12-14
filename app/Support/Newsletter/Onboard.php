<?php

namespace App\Support\Newsletter;

use App\Models\AsNlEmail;
use App\Models\AsSiteSetting;
use App\Services\AcumbamailService;
use App\Services\EmailVerifier;
use App\Services\ResendMailer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ONBOARD AN OLD LIST (2026-12-14, the owner: "i have an old email list of
 * farmers, that i want them to be onboard. ... we can't blast them an email all
 * at once since this is a new email account and can cause the email address to
 * be tagged as spam ... can we have a separate flow feature that sends it
 * slowly?").
 *
 * Kept apart from the newsletter so a cold list cannot hurt it: its own sender
 * (an address the owner sets, sent one by one through Resend, never through the
 * newsletter's Acumbamail lists), its own short sequence (as_nl_onboard_steps,
 * emails the newsletter's builder edits, priority "onboard", never queued), its
 * own people (as_nl_onboard_people) and its own sends (as_nl_onboard_sends).
 *
 * HOW SLOWLY. Day one sends startPerDay emails; every day that sent anything
 * after it allows growPct percent more, up to dailyCap. A day's emails go at
 * random moments spread over the sending hours (Manila), never at night, and
 * on weekdays only if that is set. Follow-ups that are due go before new
 * people. The newsletter's clock (newsletter:tick, every ten minutes) sends
 * whatever moments have passed, a few at a time.
 *
 * WHEN IT STOPS BY ITSELF. Bounces and spam complaints are read back from
 * Resend for each email sent; unsubscribes come through the email's own link
 * (and the inbox's one-click button). When a new one arrives while its rate
 * is over the limit (bounceMax, complaintMax, unsubMax, all percents of the
 * emails sent), sending is switched off with the reason in plain words. Three
 * refusals in a row from the mail service do the same.
 *
 * WHO STOPS GETTING IT. Anyone who clicks a link (other than Unsubscribe and
 * Privacy) has "joined": they are added to the newsletter's audience
 * (Audience::touchLead) and get nothing more from here. So does anyone who
 * makes an anee.io account. A reply is marked by hand in the mother app (there
 * is no inbox to read here). Unsubscribes, bounces and complaints are final
 * for every anee.io email (as_nl_audience, unsubscribed). Whoever reaches the
 * end without clicking is "done" and is never added to the newsletter.
 */
final class Onboard
{
    public const PRIORITY = 'onboard';

    private const KEY = 'onboard.settings';

    /** Resend takes two calls a second on the usual plan. */
    private const GAP_MS = 550;

    /** The most emails one pass of the clock sends (the slots spread the rest). */
    private const PER_PASS = 6;

    /** Statuses that still get emails. */
    public const OPEN = ['waiting', 'active'];

    public const STATUS_WORDS = [
        'waiting' => 'Not started', 'active' => 'Getting the emails', 'done' => 'Got every email',
        'joined' => 'Joined the newsletter', 'replied' => 'Replied', 'unsubscribed' => 'Unsubscribed',
        'bounced' => 'Bounced', 'complained' => 'Marked as spam', 'stopped' => 'Stopped', 'skipped' => 'Skipped',
    ];

    /** Tests turn the pause between sends off. */
    public static bool $quiet = false;

    public static function ready(): bool
    {
        return Schema::hasTable('as_nl_onboard_people') && Schema::hasTable('as_nl_onboard_steps') && Schema::hasTable('as_nl_onboard_sends');
    }

    public static function now(): Carbon
    {
        return Carbon::now('Asia/Manila');
    }

    /* ============================================================ settings */

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'pausedReason' => '',
            'pausedAt' => '',
            'onSince' => '',
            'acked' => ['bounced' => 0, 'complained' => 0, 'unsub' => 0],
            'fromName' => NlSettings::fromName(),
            'fromEmail' => '',
            'replyTo' => '',
            'startPerDay' => 15,
            'growPct' => 15,
            'dailyCap' => 120,
            'hoursFrom' => '08:00',
            'hoursTo' => '17:00',
            'weekdaysOnly' => true,
            'bounceMax' => 3.0,
            'complaintMax' => 0.1,
            'unsubMax' => 5.0,
            'verify' => false,
            'footer' => 'Natanggap mo ito dahil nasa dati naming listahan ng mga magsasaka ang email mo. Kung ayaw mo na, pindutin ang Unsubscribe sa ibaba at hindi ka na namin susulatan.',
            'address' => '',
            'consent' => 'Kapag pinindot mo ang kahit anong link sa email na ito (maliban sa Unsubscribe at Privacy), isasama ka namin sa libreng anee.io newsletter. Pwede kang umalis kahit kailan.',
        ];
    }

    public static function settings(): array
    {
        $raw = json_decode((string) AsSiteSetting::get(self::KEY, ''), true);

        return self::normal(array_merge(self::defaults(), is_array($raw) ? array_intersect_key($raw, self::defaults()) : []));
    }

    private static function normal(array $s): array
    {
        $clock = fn ($v, $d) => preg_match('~^([01]\d|2[0-3]):[0-5]\d$~', (string) $v) ? (string) $v : $d;
        $mail = fn ($v) => filter_var(trim((string) $v), FILTER_VALIDATE_EMAIL) ? strtolower(trim((string) $v)) : '';
        $line = fn ($v, int $max) => mb_substr(trim(preg_replace('/[ \t]+/', ' ', strip_tags((string) $v)) ?? ''), 0, $max);
        $s['enabled'] = (bool) $s['enabled'];
        $s['weekdaysOnly'] = (bool) $s['weekdaysOnly'];
        $s['verify'] = (bool) $s['verify'];
        $s['startPerDay'] = max(1, min(500, (int) $s['startPerDay']));
        $s['growPct'] = max(0, min(100, (int) $s['growPct']));
        $s['dailyCap'] = max(1, min(2000, (int) $s['dailyCap']));
        $s['hoursFrom'] = $clock($s['hoursFrom'], '08:00');
        $s['hoursTo'] = $clock($s['hoursTo'], '17:00');
        if (strcmp($s['hoursTo'], $s['hoursFrom']) <= 0) {
            [$s['hoursFrom'], $s['hoursTo']] = ['08:00', '17:00'];
        }
        $s['bounceMax'] = round(max(0.5, min(20, (float) $s['bounceMax'])), 2);
        $s['complaintMax'] = round(max(0.01, min(5, (float) $s['complaintMax'])), 2);
        $s['unsubMax'] = round(max(0.5, min(50, (float) $s['unsubMax'])), 2);
        $s['fromName'] = $line($s['fromName'], 80) ?: NlSettings::fromName();
        $s['fromEmail'] = $mail($s['fromEmail']);
        $s['replyTo'] = $mail($s['replyTo']);
        $s['footer'] = $line($s['footer'], 400);
        $s['address'] = $line($s['address'], 300);
        $s['consent'] = $line($s['consent'], 400);
        $s['pausedReason'] = mb_substr((string) $s['pausedReason'], 0, 600);
        $s['acked'] = array_map('intval', array_merge(['bounced' => 0, 'complained' => 0, 'unsub' => 0], array_intersect_key((array) $s['acked'], ['bounced' => 1, 'complained' => 1, 'unsub' => 1])));

        return $s;
    }

    private static function put(array $s): void
    {
        AsSiteSetting::put(self::KEY, json_encode(self::normal($s), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** What the owner may change from the settings sheet (the switch has its own doors). */
    public static function saveSettings(array $in): string
    {
        $s = self::settings();
        foreach (['fromName', 'fromEmail', 'replyTo', 'startPerDay', 'growPct', 'dailyCap', 'hoursFrom', 'hoursTo', 'weekdaysOnly',
            'bounceMax', 'complaintMax', 'unsubMax', 'verify', 'footer', 'address', 'consent'] as $k) {
            if (array_key_exists($k, $in)) {
                $s[$k] = $in[$k];
            }
        }
        if (array_key_exists('fromEmail', $in) && trim((string) $in['fromEmail']) !== '' && ! filter_var(trim((string) $in['fromEmail']), FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('The sender address does not look like an email address.');
        }
        self::put($s);

        return 'Settings saved.';
    }

    /** Switch it on. Refused while something would make the emails go wrong. */
    public static function start(): string
    {
        if ($p = self::problems()) {
            throw new \RuntimeException('Not yet: ' . $p[0]);
        }
        $s = self::settings();
        $t = self::totals();
        $s['enabled'] = true;
        $s['pausedReason'] = '';
        $s['pausedAt'] = '';
        $s['onSince'] = self::now()->format('Y-m-d H:i:s');
        // What already happened is known and accepted: only a NEW bounce, complaint or unsubscribe can stop it again.
        $s['acked'] = ['bounced' => $t['bounced'], 'complained' => $t['complained'], 'unsub' => $t['unsub']];
        self::put($s);
        $today = self::today();

        return $today['sendDay'] && ! $today['over']
            ? 'Started. Today it sends up to ' . $today['quota'] . ', spread until ' . self::clock($s['hoursTo']) . '.'
            : 'Started. The first emails go on the next sending day from ' . self::clock($s['hoursFrom']) . '.';
    }

    public static function pause(string $reason = ''): void
    {
        $s = self::settings();
        $s['enabled'] = false;
        $s['pausedReason'] = $reason;
        $s['pausedAt'] = self::now()->format('Y-m-d H:i:s');
        self::put($s);
    }

    /**
     * What must be fixed before it can send, in plain words.
     *
     * @return list<string>
     */
    public static function problems(?array $s = null): array
    {
        if (! self::ready()) {
            return ['The tables are not on this database yet (the migration runs on deploy).'];
        }
        $s ??= self::settings();
        $out = [];
        if (! app(ResendMailer::class)->configured()) {
            $out[] = 'The mail service (Resend) has no key on anee.io, so nothing can be sent.';
        }
        if ($s['fromEmail'] === '') {
            $out[] = 'Set the address these emails come from (Settings).';
        } elseif (self::freeMailbox($s['fromEmail'])) {
            $out[] = $s['fromEmail'] . ' is a free mailbox: its own rules refuse mail sent in its name by a mail service. Use an address on your own domain.';
        }
        if ($s['address'] === '') {
            $out[] = 'Add a postal address for the footer (Settings). The law on marketing email asks for one, and filters look for it.';
        }
        $steps = self::stepRows(true);
        if ($steps->isEmpty()) {
            $out[] = 'There are no emails to send yet. Add the starter emails or write one.';
        }
        foreach ($steps as $i => $st) {
            $e = AsNlEmail::active()->find($st->emailId);
            if (! $e) {
                $out[] = 'Email ' . ($i + 1) . ' was removed. Delete its step.';

                continue;
            }
            if (trim((string) $e->subject) === '') {
                $out[] = 'Email ' . ($i + 1) . ' ("' . Str::limit($e->title, 40) . '") has no subject line.';
            }
            if ($short = SpamCheck::shortenersIn(Renderer::html(['content' => $e->blocks ?? []], Theme::get(), 'test'))) {
                $out[] = 'Email ' . ($i + 1) . ' uses a link shortener (' . implode(', ', $short) . '). Link to the page itself.';
            }
        }

        return $out;
    }

    /** Things worth knowing that do not stop it. @return list<string> */
    public static function warnings(?array $s = null): array
    {
        $s ??= self::settings();
        $out = [];
        if ($s['fromEmail'] !== '' && strcasecmp($s['fromEmail'], NlSettings::fromEmail()) === 0) {
            $out[] = 'It sends from the newsletter\'s own address. A separate address keeps any trouble with the old list away from the newsletter.';
        }
        if (self::ready() && ! DB::table('as_nl_onboard_people')->whereIn('status', self::OPEN)->exists()) {
            $out[] = 'Nobody is waiting for these emails. Import the old list.';
        }
        if ($s['dailyCap'] > 300) {
            $out[] = 'A daily limit over 300 is a lot for a new address. Most senders stay under 100 to 200 a day for the first weeks.';
        }

        return $out;
    }

    private static function freeMailbox(string $email): bool
    {
        return in_array(strtolower(Str::after($email, '@')), ['gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.com.ph', 'ymail.com', 'outlook.com', 'hotmail.com', 'live.com', 'icloud.com', 'aol.com', 'proton.me', 'protonmail.com'], true);
    }

    /* ============================================================ the pace */

    /** How many emails ramp day $n allows: startPerDay, growPct more each day, never over dailyCap. */
    public static function quotaFor(int $rampDay, array $s): int
    {
        $n = (float) $s['startPerDay'] * ((1 + $s['growPct'] / 100) ** max(0, $rampDay - 1));

        return (int) min($s['dailyCap'], max(1, round($n)));
    }

    /** Which ramp day today is: the days that sent anything before today, plus one (a pause does not jump the ramp). */
    public static function rampDay(?Carbon $day = null): int
    {
        $day ??= self::now();

        return (int) DB::table('as_nl_onboard_sends')->where('status', 'sent')->where('created_at', '<', $day->copy()->startOfDay()->format('Y-m-d H:i:s'))
            ->selectRaw('count(distinct date(created_at)) as n')->value('n') + 1;
    }

    public static function isSendDay(Carbon $day, array $s): bool
    {
        return ! ($s['weekdaysOnly'] && $day->isWeekend());
    }

    /**
     * The moments a day's emails go: the sending hours cut into $quota equal parts, one random
     * moment in each, the same every time for the same day (seeded by the date).
     *
     * @return list<Carbon>
     */
    public static function slots(string $date, int $quota, array $s, ?Carbon $after = null): array
    {
        $from = Carbon::parse($date . ' ' . $s['hoursFrom'] . ':00', 'Asia/Manila');
        $to = Carbon::parse($date . ' ' . $s['hoursTo'] . ':00', 'Asia/Manila');
        if ($after && $after->gt($from)) {
            $from = $after->copy();
        }
        $span = $to->getTimestamp() - $from->getTimestamp();
        if ($quota <= 0 || $span <= 0) {
            return [];
        }
        $rand = new \Random\Randomizer(new \Random\Engine\Mt19937(crc32('onboard:' . $date . ':' . $from->format('H:i'))));
        $part = $span / $quota;
        $out = [];
        for ($i = 0; $i < $quota; $i++) {
            $out[] = $from->copy()->addSeconds((int) floor($i * $part) + $rand->getInt(0, max(0, (int) floor($part * 0.85))));
        }

        return $out;
    }

    /** Today, as the pace sees it. */
    public static function today(?array $s = null, ?Carbon $now = null): array
    {
        $s ??= self::settings();
        $now ??= self::now();
        $date = $now->toDateString();
        $sendDay = self::isSendDay($now, $s);
        $from = Carbon::parse($date . ' ' . $s['hoursFrom'] . ':00', 'Asia/Manila');
        $to = Carbon::parse($date . ' ' . $s['hoursTo'] . ':00', 'Asia/Manila');
        $ramp = self::rampDay($now);
        $full = self::quotaFor($ramp, $s);
        // Started in the middle of the day: only the hours left, and only their share of the day's emails.
        $on = $s['onSince'] !== '' ? Carbon::parse($s['onSince'], 'Asia/Manila') : null;
        $after = $on && $on->toDateString() === $date && $on->gt($from) ? $on : null;
        $quota = $full;
        if ($after) {
            $span = max(1, $to->getTimestamp() - $from->getTimestamp());
            $quota = $after->gte($to) ? 0 : max(1, (int) round($full * ($to->getTimestamp() - $after->getTimestamp()) / $span));
        }
        $sent = self::sentOn($date);
        $slots = $sendDay ? self::slots($date, $quota, $s, $after) : [];
        $passed = count(array_filter($slots, fn (Carbon $t) => $t->lte($now)));
        $next = null;
        foreach ($slots as $i => $t) {
            if ($i >= $sent && $t->gt($now)) {
                $next = $t;
                break;
            }
        }

        return [
            'date' => $date, 'sendDay' => $sendDay, 'rampDay' => $ramp, 'quota' => $sendDay ? $quota : 0, 'fullQuota' => $full,
            'sent' => $sent, 'due' => $sendDay && $now->gte($from) && $now->lt($to) ? max(0, $passed - $sent) : 0,
            'over' => $now->gte($to), 'before' => $now->lt($from), 'next' => $next?->format('Y-m-d H:i:s'),
        ];
    }

    /** Emails that went (or are going) on a day: they count against its limit. */
    private static function sentOn(string $date): int
    {
        return DB::table('as_nl_onboard_sends')->whereIn('status', ['sent', 'sending'])
            ->where('created_at', '>=', $date . ' 00:00:00')->where('created_at', '<=', $date . ' 23:59:59')->count();
    }

    /** The next sending days and what each allows, as things stand. @return list<array{date: string, rampDay: int, quota: int}> */
    public static function rampAhead(int $days = 7, ?array $s = null): array
    {
        $s ??= self::settings();
        $now = self::now();
        $ramp = self::rampDay($now) + (self::sentOn($now->toDateString()) > 0 ? 1 : 0);
        $out = [];
        $d = $now->copy()->startOfDay()->addDay();
        for ($i = 0; count($out) < $days && $i < 30; $i++, $d->addDay()) {
            if (self::isSendDay($d, $s)) {
                $out[] = ['date' => $d->toDateString(), 'rampDay' => $ramp, 'quota' => self::quotaFor($ramp, $s)];
                $ramp++;
            }
        }

        return $out;
    }

    /**
     * About when the last email goes: the emails left, dealt day by day at the ramp's pace from today,
     * then the waits of the sequence for the last people started.
     */
    public static function finishEstimate(int $emailsLeft, array $s, ?Carbon $now = null, ?int $tailDays = null): ?Carbon
    {
        if ($emailsLeft <= 0) {
            return null;
        }
        $now ??= self::now();
        $tailDays ??= self::tailDays();
        $today = self::today($s, $now);
        $left = $emailsLeft;
        $d = $now->copy()->startOfDay();
        $ramp = $today['rampDay'];
        if ($today['sendDay'] && ! $today['over']) {
            $left -= max(0, $today['quota'] - $today['sent']);
            $ramp++;
        } elseif ($today['sent'] > 0) {
            $ramp++;
        }
        for ($i = 0; $left > 0 && $i < 1500; $i++) {
            $d->addDay();
            if (self::isSendDay($d, $s)) {
                $left -= self::quotaFor($ramp, $s);
                $ramp++;
            }
        }

        return $d->addDays($tailDays);
    }

    /** The days a person waits between their first email and their last. */
    private static function tailDays(): int
    {
        $steps = self::stepRows(true);

        return (int) $steps->slice(1)->sum(fn ($st) => max(1, (int) $st->waitDays));
    }

    /* ======================================================= the auto pause */

    /** Everything counted over the real emails sent (tests left out). */
    public static function totals(): array
    {
        if (! self::ready()) {
            return ['sent' => 0, 'opened' => 0, 'clicked' => 0, 'bounced' => 0, 'complained' => 0, 'unsub' => 0, 'failed' => 0];
        }
        $row = DB::table('as_nl_onboard_sends')->where('status', '!=', 'test')->selectRaw(
            "sum(case when status = 'sent' then 1 else 0 end) as sent,
             sum(case when status = 'sent' and openedAt is not null then 1 else 0 end) as opened,
             sum(case when status = 'sent' and clickedAt is not null then 1 else 0 end) as clicked,
             sum(case when bouncedAt is not null then 1 else 0 end) as bounced,
             sum(case when complainedAt is not null then 1 else 0 end) as complained,
             sum(case when unsubscribedAt is not null then 1 else 0 end) as unsub,
             sum(case when status = 'failed' then 1 else 0 end) as failed")->first();

        return array_map(fn ($v) => (int) $v, (array) $row);
    }

    /**
     * Why it should stop now, in words, or null. A rate over its limit stops it only when something NEW
     * happened since it was last started ($s['acked']), so the owner can look, decide, and start again.
     */
    public static function verdict(array $t, array $s): ?string
    {
        $sent = max(1, $t['sent']);
        $pct = fn (int $n) => round($n * 100 / $sent, 2);
        $checks = [
            ['bounced', 3, $s['bounceMax'], fn ($n, $p) => "{$n} of {$t['sent']} emails bounced ({$p}%), over the {$s['bounceMax']}% limit. Old lists hold dead and mistyped addresses: remove the bounced ones (they are already off the list) and consider checking addresses before they get an email (Settings), then start again."],
            ['complained', 1, $s['complaintMax'], fn ($n, $p) => "{$n} " . ($n === 1 ? 'person' : 'people') . " marked an email as spam ({$p}% of {$t['sent']}), over the {$s['complaintMax']}% limit. Read the first email again as a stranger would: is it clear who is writing and why? Then start again."],
            ['unsub', 5, $s['unsubMax'], fn ($n, $p) => "{$n} of {$t['sent']} unsubscribed ({$p}%), over the {$s['unsubMax']}% limit. The words or the pace may be off for this list. Look at the emails, then start again."],
        ];
        foreach ($checks as [$key, $min, $max, $say]) {
            $n = (int) $t[$key];
            if ($n > (int) ($s['acked'][$key] ?? 0) && $n >= $min && $pct($n) > $max) {
                return 'Paused by itself: ' . $say($n, $pct($n));
            }
        }

        return null;
    }

    /* ============================================================ the clock */

    /**
     * One pass of the clock: read back bounces and complaints, stop if they say so, then send whatever
     * moments of today have passed, follow-ups first.
     */
    public static function run(int $max = self::PER_PASS, ?Carbon $now = null): array
    {
        if (! self::ready()) {
            return ['status' => 'not ready'];
        }
        $out = ['status' => 'off', 'events' => 0, 'sent' => 0, 'failed' => 0, 'stopped' => 0];
        $out['events'] = self::pollEvents(20);
        $s = self::settings();
        if (! $s['enabled']) {
            $out['status'] = $s['pausedReason'] !== '' ? 'paused' : 'off';

            return $out;
        }
        if ($why = self::verdict(self::totals(), $s)) {
            self::pause($why);

            return ['status' => 'paused'] + $out;
        }
        if ($p = self::problems($s)) {
            self::pause('Paused by itself: ' . $p[0]);

            return ['status' => 'paused'] + $out;
        }
        $now ??= self::now();
        $today = self::today($s, $now);
        $room = min($max, $today['due']);
        if ($room <= 0) {
            $out['status'] = 'nothing due';

            return $out;
        }
        $lock = Cache::lock('nl-onboard', 600);
        if (! $lock->get()) {
            return ['status' => 'busy'] + $out;
        }
        try {
            $out['status'] = 'done';
            $streak = 0;
            foreach (self::nextPeople($room * 3, $now) as $p) {
                if ($out['sent'] >= $room) {
                    break;
                }
                if ($why = self::stopBeforeSending($p, $s)) {
                    DB::table('as_nl_onboard_people')->where('id', $p->id)->update($why + ['nextAt' => null, 'updated_at' => now()]);
                    $out['stopped']++;

                    continue;
                }
                $step = self::nextStep($p->id);
                if (! $step) {
                    DB::table('as_nl_onboard_people')->where('id', $p->id)->update(['status' => 'done', 'nextAt' => null, 'updated_at' => now()]);

                    continue;
                }
                $r = self::sendOne($p, $step, $s);
                if ($r['ok']) {
                    $out['sent']++;
                    $streak = 0;
                } else {
                    $out['failed']++;
                    $streak++;
                    if ($streak >= 3) {
                        self::pause('Paused by itself: the mail service refused 3 emails in a row (' . Str::limit($r['error'], 160) . '). Check the sender address in Resend, then start again.');
                        $out['status'] = 'paused';
                        break;
                    }
                }
                if (! self::$quiet) {
                    usleep(self::GAP_MS * 1000);
                }
            }

            return $out;
        } finally {
            $lock->release();
        }
    }

    /** Follow-ups that are due first, then new people in the order they were imported. */
    private static function nextPeople(int $limit, Carbon $now)
    {
        $follow = DB::table('as_nl_onboard_people')->where('status', 'active')->whereNotNull('nextAt')
            ->where('nextAt', '<=', $now->format('Y-m-d H:i:s'))->orderBy('nextAt')->orderBy('id')->limit($limit)->get();
        if ($follow->count() >= $limit) {
            return $follow;
        }
        $new = DB::table('as_nl_onboard_people')->where('status', 'waiting')->orderBy('position')->orderBy('id')->limit($limit - $follow->count())->get();

        return $follow->concat($new);
    }

    /** A reason this person should not get the next email after all (they joined, or left elsewhere). */
    private static function stopBeforeSending(object $p, array $s): ?array
    {
        $email = strtolower((string) $p->email);
        $aud = DB::table('as_nl_audience')->where('email', $email)->first();
        if ($aud && (int) $aud->unsubscribed) {
            return ['status' => 'unsubscribed', 'reason' => 'Left anee.io\'s emails elsewhere before this email was due.', 'unsubscribedAt' => now()];
        }
        if (Schema::hasTable('anisystem_users') && DB::table('anisystem_users')->whereRaw('LOWER(email) = ?', [$email])->where('deleteStatus', 1)->exists()) {
            return ['status' => 'joined', 'reason' => 'Has an anee.io account now, so the newsletter has them.', 'joinedAt' => now()];
        }
        if ($p->status === 'waiting' && $s['verify']) {
            $v = app(EmailVerifier::class);
            if ($v->configured()) {
                $r = $v->check($email);
                DB::table('as_nl_onboard_people')->where('id', $p->id)->update(['checkNote' => mb_substr('Reoon: ' . ($r['status'] ?? '?'), 0, 300)]);
                if (empty($r['ok'])) {
                    return ['status' => 'skipped', 'reason' => 'The address check says it would not arrive (' . ($r['status'] ?? 'invalid') . ').'];
                }
            }
        }

        return null;
    }

    /** The first active step this person has not had yet. */
    private static function nextStep(int $personId): ?object
    {
        $had = DB::table('as_nl_onboard_sends')->where('personId', $personId)->where('status', 'sent')->pluck('stepId')->map(fn ($i) => (int) $i)->all();

        return self::stepRows(true)->first(fn ($st) => ! in_array($st->id, $had, true));
    }

    /** @return \Illuminate\Support\Collection<int, object> */
    private static function stepRows(bool $activeOnly = false)
    {
        return DB::table('as_nl_onboard_steps')->where('deleteStatus', 1)->when($activeOnly, fn ($q) => $q->where('active', 1))
            ->orderBy('position')->orderBy('id')->get()->map(function ($r) {
                $r->id = (int) $r->id;
                $r->emailId = (int) $r->emailId;

                return $r;
            });
    }

    /**
     * One email to one person, through Resend, from the onboarding sender.
     *
     * @return array{ok: bool, error: string, sendId: int|null}
     */
    public static function sendOne(object $p, object $step, ?array $s = null): array
    {
        $s ??= self::settings();
        $e = AsNlEmail::active()->find($step->emailId);
        if (! $e || $e->kind !== 'builder') {
            return ['ok' => false, 'error' => 'Its email was removed.', 'sendId' => null];
        }
        $token = Tracker::token();
        $sample = Funnel::sample($p);
        $built = self::build($e, $sample, $token, 'personal', 'onboard-' . $step->id, $s);
        $subject = mb_substr(MergeTags::fillText(trim((string) $e->subject) ?: $e->title, $sample), 0, 250);
        $id = DB::table('as_nl_onboard_sends')->insertGetId([
            'personId' => $p->id, 'stepId' => $step->id, 'emailId' => $e->id, 'email' => strtolower((string) $p->email), 'token' => $token,
            'subject' => $subject, 'status' => 'sending', 'links' => json_encode($built['links'], JSON_UNESCAPED_SLASHES),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $mailer = app(ResendMailer::class);
        $rid = $mailer->send((string) $p->email, (string) ($p->name ?? ''), $subject, $built['html'], [
            'from' => self::from($s),
            'replyTo' => $s['replyTo'] ?: $s['fromEmail'],
            'headers' => ['List-Unsubscribe' => '<' . Tracker::unsubUrl($token) . '>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'],
        ]);
        if (! $rid) {
            $err = mb_substr((string) $mailer->lastError(), 0, 600);
            DB::table('as_nl_onboard_sends')->where('id', $id)->update(['status' => 'failed', 'error' => $err, 'updated_at' => now()]);
            // Twice refused for the same person: it is their address, not the service.
            $fails = DB::table('as_nl_onboard_sends')->where('personId', $p->id)->where('status', 'failed')->count();
            DB::table('as_nl_onboard_people')->where('id', $p->id)->update($fails >= 2
                ? ['status' => 'stopped', 'reason' => mb_substr('The mail service refused this address twice: ' . $err, 0, 300), 'nextAt' => null, 'updated_at' => now()]
                : ['reason' => mb_substr('Last try refused: ' . $err, 0, 300), 'updated_at' => now()]);

            return ['ok' => false, 'error' => $err, 'sendId' => $id];
        }
        DB::table('as_nl_onboard_sends')->where('id', $id)->update(['status' => 'sent', 'resendId' => $rid, 'sentAt' => now(), 'updated_at' => now()]);
        $next = self::nextStep((int) $p->id);
        DB::table('as_nl_onboard_people')->where('id', $p->id)->update([
            'status' => $next ? 'active' : 'done', 'lastStepId' => $step->id, 'stepsDone' => (int) $p->stepsDone + 1,
            'sentCount' => (int) $p->sentCount + 1, 'lastSentAt' => now(), 'reason' => null,
            'nextAt' => $next ? self::now()->addDays(max(1, (int) $next->waitDays))->format('Y-m-d H:i:s') : null,
            'updated_at' => now(),
        ]);

        return ['ok' => true, 'error' => '', 'sendId' => $id];
    }

    public static function from(?array $s = null): string
    {
        $s ??= self::settings();

        return str_replace(['<', '>', '"'], '', $s['fromName']) . ' <' . $s['fromEmail'] . '>';
    }

    /* ============================================================ the email */

    /** The newsletter's look with this list's own footer: why they got it, and the postal address. */
    public static function theme(?array $s = null): array
    {
        $s ??= self::settings();
        $t = Theme::get();
        $t['footer'] = trim($s['footer'] . ($s['address'] !== '' ? "\n" . $s['address'] : ''));

        return $t;
    }

    /** The consent line under the email: a click joins the newsletter. */
    private static function consentRows(array $t, array $s): string
    {
        if ($s['consent'] === '') {
            return '';
        }

        return '<tr><td class="nl-muted" align="center" style="padding:16px 28px 0;font-family:' . Theme::fontStack($t) . ';font-size:13px;line-height:1.55;color:' . $t['muted'] . ';">'
            . e($s['consent']) . '</td></tr>';
    }

    /**
     * The whole email for one person: the email, the consent line, its own footer and links.
     *
     * @return array{html: string, links: list<string>}
     */
    public static function build(AsNlEmail|array $e, array $sample, string $token, string $mode = 'personal', string $utm = '', ?array $s = null, string $scheme = 'auto'): array
    {
        $s ??= self::settings();
        $t = self::theme($s);
        $parts = $e instanceof AsNlEmail
            ? ['subject' => (string) $e->subject, 'preheader' => (string) $e->preheader, 'content' => $e->blocks ?? []]
            : ['subject' => (string) ($e['subject'] ?? ''), 'preheader' => (string) ($e['preheader'] ?? ''), 'content' => $e['content'] ?? []];
        $html = Renderer::html($parts + [
            'after' => self::consentRows($t, $s),
            'footLinks' => ['unsub' => Tracker::unsubUrl($token), 'web' => Tracker::webUrl($token)],
        ], $t, $mode, $utm, $mode === 'preview' ? $scheme : 'auto', $sample);
        if ($mode !== 'personal') {
            return ['html' => $html, 'links' => []];
        }

        return Tracker::wrap($html, $token);
    }

    /** The builder's live preview of an onboarding email (its unsaved words). */
    public static function preview(array $email, string $scheme = 'light'): string
    {
        return self::build($email, ['NAME' => 'Juan', 'GREET' => 'Juan', 'EMAIL' => 'juan@example.com'], 'preview', 'preview', '', null, $scheme)['html'];
    }

    /** What SpamCheck needs to judge an onboarding email as it really goes. */
    public static function spamContext(): array
    {
        $s = self::settings();
        $t = self::theme($s);

        return [
            'fromName' => $s['fromName'],
            'fromEmail' => $s['fromEmail'] ?: NlSettings::fromEmail(),
            'theme' => $t,
            'after' => self::consentRows($t, $s),
            'provider' => 'resend',
            'footer' => $t['footer'],
        ];
    }

    /** A test to one address, exactly as a person would get it, from the onboarding sender (kept out of the counts). */
    public static function test(AsNlEmail $e, string $to, string $first, $content = null): void
    {
        $s = self::settings();
        if ($s['fromEmail'] === '') {
            throw new \RuntimeException('Set the address these emails come from first (Settings), so the test comes from it too.');
        }
        $token = Tracker::token();
        $sample = ['NAME' => $first, 'GREET' => $first ?: MergeTags::GREET_FALLBACK, 'EMAIL' => $to];
        $parts = ['subject' => (string) $e->subject, 'preheader' => (string) $e->preheader, 'content' => $content !== null ? $content : ($e->blocks ?? [])];
        $built = self::build($parts, $sample, $token, 'personal', 'onboard-test', $s);
        $subject = '[Test] ' . MergeTags::fillText(trim((string) $e->subject) ?: $e->title, $sample);
        DB::table('as_nl_onboard_sends')->insert([
            'personId' => 0, 'stepId' => 0, 'emailId' => $e->id, 'email' => strtolower($to), 'token' => $token, 'subject' => mb_substr($subject, 0, 250),
            'status' => 'test', 'links' => json_encode($built['links'], JSON_UNESCAPED_SLASHES), 'sentAt' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $mailer = app(ResendMailer::class);
        if (! $mailer->send($to, '', $subject, $built['html'], ['from' => self::from($s), 'replyTo' => $s['replyTo'] ?: $s['fromEmail'],
            'headers' => ['List-Unsubscribe' => '<' . Tracker::unsubUrl($token) . '>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']])) {
            throw new \RuntimeException('The test did not go: ' . ($mailer->lastError() ?: 'the mail service refused it.'));
        }
    }

    /* =================================================== opens, clicks, exits */

    private static function send(string $token): ?object
    {
        return self::ready() && preg_match('~^[A-Za-z0-9]{32}$~', $token) ? DB::table('as_nl_onboard_sends')->where('token', $token)->first() : null;
    }

    /** Is this token one of this list's emails? */
    public static function owns(string $token): bool
    {
        return (bool) self::send($token);
    }

    public static function opened(string $token): bool
    {
        $s = self::send($token);
        if (! $s) {
            return false;
        }
        DB::table('as_nl_onboard_sends')->where('id', $s->id)->update(['opens' => (int) $s->opens + 1, 'openedAt' => $s->openedAt ?: now(), 'updated_at' => now()]);
        if ($s->personId) {
            DB::table('as_nl_onboard_people')->where('id', $s->personId)->whereNull('openedAt')->update(['openedAt' => now()]);
        }

        return true;
    }

    /**
     * Count a click, say where it goes (null: not this list's), and move the person into the newsletter:
     * a click is the yes the consent line asks for. A link to the privacy page is only a look.
     */
    public static function clicked(string $token, int $n, string $ua = ''): ?string
    {
        $s = self::send($token);
        if (! $s) {
            return null;
        }
        $url = (json_decode((string) $s->links, true) ?: [])[$n] ?? null;
        if (! is_string($url) || ! preg_match('~^https?://~i', $url)) {
            return null;
        }
        DB::table('as_nl_onboard_sends')->where('id', $s->id)->update([
            'clicks' => (int) $s->clicks + 1, 'clickedAt' => $s->clickedAt ?: now(),
            'openedAt' => $s->openedAt ?: now(), 'opens' => max(1, (int) $s->opens), 'updated_at' => now(),
        ]);
        $p = $s->personId ? DB::table('as_nl_onboard_people')->find($s->personId) : null;
        if (! $p) {
            return $url;
        }
        DB::table('as_nl_onboard_people')->where('id', $p->id)->update(['clickedAt' => $p->clickedAt ?: now(), 'openedAt' => $p->openedAt ?: now(), 'updated_at' => now()]);
        $justLooking = (bool) preg_match('~/legal/~i', (string) parse_url($url, PHP_URL_PATH));
        if (! $justLooking && in_array($p->status, ['waiting', 'active', 'done', 'replied'], true)) {
            self::join($p, 'Clicked a link in "' . Str::limit((string) $s->subject, 60) . '".');
        }

        return $url;
    }

    /** Into the newsletter's audience, and out of this list. */
    private static function join(object $p, string $why): void
    {
        DB::table('as_nl_onboard_people')->where('id', $p->id)->update(['status' => 'joined', 'reason' => mb_substr($why, 0, 300), 'joinedAt' => now(), 'nextAt' => null, 'updated_at' => now()]);
        Audience::touchLead((string) $p->email, (string) ($p->name ?? ''));
    }

    /** @return array{email: string, name: string, already: bool, cold: true}|null */
    public static function unsubscribe(string $token): ?array
    {
        $s = self::send($token);
        if (! $s) {
            return null;
        }
        $email = strtolower((string) $s->email);
        $p = $s->personId ? DB::table('as_nl_onboard_people')->find($s->personId) : null;
        $already = $p && $p->status === 'unsubscribed';
        if (! $s->unsubscribedAt) {
            DB::table('as_nl_onboard_sends')->where('id', $s->id)->update(['unsubscribedAt' => now(), 'updated_at' => now()]);
        }
        if ($s->status === 'test') {
            return ['email' => $email, 'name' => '', 'already' => false, 'cold' => true];
        }
        if ($p && ! $already) {
            DB::table('as_nl_onboard_people')->where('id', $p->id)->update(['status' => 'unsubscribed', 'reason' => 'Unsubscribed from an onboarding email.',
                'unsubscribedAt' => now(), 'nextAt' => null, 'updated_at' => now()]);
        }
        self::suppress($email, (string) ($p->name ?? ''), 'Unsubscribed (from an onboarding email)');

        return ['email' => $email, 'name' => (string) ($p->name ?? ''), 'already' => $already, 'cold' => true];
    }

    /** Final for every anee.io email: never added to a list again, and off any list they were on. */
    private static function suppress(string $email, string $name, string $why): void
    {
        $row = DB::table('as_nl_audience')->where('email', $email)->first();
        if (! $row) {
            DB::table('as_nl_audience')->insert(['email' => $email, 'userId' => null, 'name' => mb_substr($name, 0, 190) ?: null, 'cells' => '[]',
                'unsubscribed' => 1, 'error' => $why, 'syncedAt' => now(), 'created_at' => now(), 'updated_at' => now()]);

            return;
        }
        if ((int) $row->unsubscribed) {
            return;
        }
        DB::table('as_nl_audience')->where('id', $row->id)->update(['unsubscribed' => 1, 'error' => $why, 'syncedAt' => now(), 'updated_at' => now()]);
        try {
            $am = app(AcumbamailService::class);
            if ($am->tokenSet()) {
                $lists = Seg::lists();
                foreach ((array) json_decode((string) $row->cells, true) as $c) {
                    if (isset($lists[$c])) {
                        $am->listUnsubscribe((int) $lists[$c], $email);
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** The email in the browser, as that person got it. */
    public static function webView(string $token): ?string
    {
        $s = self::send($token);
        $e = $s ? AsNlEmail::find((int) $s->emailId) : null;
        if (! $e) {
            return null;
        }
        $p = $s->personId ? DB::table('as_nl_onboard_people')->find($s->personId) : null;
        $sample = $p ? Funnel::sample($p) : ['NAME' => '', 'GREET' => MergeTags::GREET_FALLBACK, 'EMAIL' => (string) $s->email];

        return self::build($e, $sample, $token, 'test')['html'];
    }

    /**
     * Bounces and spam complaints, read back from Resend for the emails of the last four days: soon after
     * each goes, then every twelve hours. Each bounce or complaint stops that person for good.
     *
     * @return int how many came back bounced or complained this time
     */
    public static function pollEvents(int $budget = 20): int
    {
        $mailer = app(ResendMailer::class);
        if (! $mailer->configured() || ! self::ready()) {
            return 0;
        }
        $now = self::now();
        $rows = DB::table('as_nl_onboard_sends')->where('status', 'sent')->whereNotNull('resendId')
            ->whereNull('bouncedAt')->whereNull('complainedAt')
            ->where('sentAt', '>=', $now->copy()->subDays(4)->format('Y-m-d H:i:s'))
            ->where('sentAt', '<=', $now->copy()->subMinutes(20)->format('Y-m-d H:i:s'))
            ->where(fn ($q) => $q->whereNull('eventsAt')->orWhere('eventsAt', '<=', $now->copy()->subHours(12)->format('Y-m-d H:i:s')))
            ->orderByRaw('case when eventsAt is null then 0 else 1 end')->orderBy('sentAt')->orderBy('id')->limit($budget)->get();
        $hits = 0;
        foreach ($rows as $r) {
            $ev = $mailer->lastEvent((string) $r->resendId);
            $fields = ['eventsAt' => now(), 'updated_at' => now()];
            if ($ev !== null) {
                $fields['lastEvent'] = mb_substr($ev, 0, 30);
            }
            if ($ev === 'bounced' || $ev === 'complained') {
                $hits++;
                $fields[$ev === 'bounced' ? 'bouncedAt' : 'complainedAt'] = now();
                if ($r->personId) {
                    DB::table('as_nl_onboard_people')->where('id', $r->personId)->update([
                        'status' => $ev, 'reason' => $ev === 'bounced' ? 'The email bounced: the address does not take mail.' : 'Marked an onboarding email as spam.',
                        'bouncedAt' => $ev === 'bounced' ? now() : null, 'nextAt' => null, 'updated_at' => now(),
                    ]);
                }
                self::suppress(strtolower((string) $r->email), '', $ev === 'bounced' ? 'Bounced (an onboarding email)' : 'Marked as spam (an onboarding email)');
            }
            DB::table('as_nl_onboard_sends')->where('id', $r->id)->update($fields);
            if (! self::$quiet) {
                usleep(self::GAP_MS * 1000);
            }
        }

        return $hits;
    }

    /* =============================================================== people */

    public static function people(string $q = '', string $status = '', int $page = 1): array
    {
        $per = 50;
        $base = DB::table('as_nl_onboard_people')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('email', 'like', '%' . $q . '%')->orWhere('name', 'like', '%' . $q . '%')
                ->orWhere('farm', 'like', '%' . $q . '%')->orWhere('location', 'like', '%' . $q . '%')))
            ->when(isset(self::STATUS_WORDS[$status]), fn ($w) => $w->where('status', $status));
        $total = (clone $base)->count();
        $rows = $base->orderByRaw("case status when 'active' then 0 when 'waiting' then 1 else 2 end")->orderBy('position')->orderBy('id')
            ->offset(($page - 1) * $per)->limit($per)->get();

        return [
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)),
            'rows' => $rows->map(fn ($p) => [
                'id' => (int) $p->id, 'email' => $p->email, 'name' => (string) $p->name, 'farm' => (string) $p->farm, 'crop' => (string) $p->crop,
                'location' => (string) $p->location, 'status' => $p->status, 'statusWords' => self::STATUS_WORDS[$p->status] ?? $p->status,
                'reason' => (string) $p->reason, 'sent' => (int) $p->sentCount, 'lastSentAt' => $p->lastSentAt, 'nextAt' => $p->nextAt,
                'openedAt' => $p->openedAt, 'clickedAt' => $p->clickedAt, 'joinedAt' => $p->joinedAt, 'repliedAt' => $p->repliedAt,
                'checkNote' => (string) $p->checkNote,
            ])->values(),
        ];
    }

    /** People who replied, by id or by pasted addresses: they get nothing more from here. @return int how many */
    public static function markReplied(array $ids = [], string $text = ''): int
    {
        $emails = [];
        if ($text !== '' && preg_match_all('/[A-Z0-9._%+\'-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text, $m)) {
            $emails = array_values(array_unique(array_map('strtolower', $m[0])));
        }
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (! $ids && ! $emails) {
            return 0;
        }

        return DB::table('as_nl_onboard_people')->whereIn('status', ['waiting', 'active', 'done'])
            ->where(fn ($q) => $q->whereIn('id', $ids ?: [0])->orWhereIn('email', $emails ?: ['-']))
            ->update(['status' => 'replied', 'reason' => 'Replied. Answer them from the sender\'s inbox.', 'repliedAt' => now(), 'nextAt' => null, 'updated_at' => now()]);
    }

    public static function stop(int $id): void
    {
        $n = DB::table('as_nl_onboard_people')->where('id', $id)->whereIn('status', ['waiting', 'active', 'done'])
            ->update(['status' => 'stopped', 'reason' => 'Stopped by hand.', 'nextAt' => null, 'updated_at' => now()]);
        if (! $n) {
            throw new \RuntimeException('They are not getting these emails anyway.');
        }
    }

    /** Take out everyone who has had nothing yet (to undo an import). @return int how many */
    public static function removeUnsent(string $which): int
    {
        $statuses = $which === 'skipped' ? ['skipped'] : ($which === 'waiting' ? ['waiting'] : ['waiting', 'skipped']);
        $ids = DB::table('as_nl_onboard_people')->whereIn('status', $statuses)->where('sentCount', 0)->pluck('id');
        $sent = DB::table('as_nl_onboard_sends')->whereIn('personId', $ids)->where('status', '!=', 'test')->pluck('personId')->unique()->all();
        $go = $ids->diff($sent)->values()->all();
        foreach (array_chunk($go, 500) as $chunk) {
            DB::table('as_nl_onboard_people')->whereIn('id', $chunk)->delete();
        }

        return count($go);
    }

    /* ================================================================ steps */

    /** Add an email to the sequence: an existing onboarding email, or a new empty one. @return array{step: array, emailId: int} */
    public static function addStep(?int $emailId, int $waitDays, string $who): array
    {
        if ($emailId) {
            $e = AsNlEmail::active()->where('priority', self::PRIORITY)->find($emailId);
            if (! $e) {
                throw new \RuntimeException('That email is not one of the onboarding emails.');
            }
        } else {
            $n = DB::table('as_nl_onboard_steps')->where('deleteStatus', 1)->count() + 1;
            $e = AsNlEmail::create([
                'priority' => self::PRIORITY, 'position' => $n * 10, 'kind' => 'builder', 'title' => 'Onboarding email ' . $n, 'subject' => '',
                'preheader' => null, 'blocks' => Renderer::clean(['blocks' => [
                    ['type' => 'text', 'html' => '<p>Kumusta, *|GREET|*?</p><p></p>'],
                    ['type' => 'text', 'html' => '<p>' . Voice::signOffHtml() . '</p>'],
                ]]), 'audience' => [], 'status' => 'draft', 'createdBy' => $who, 'updatedBy' => $who, 'deleteStatus' => 1,
            ]);
        }
        $first = ! DB::table('as_nl_onboard_steps')->where('deleteStatus', 1)->exists();
        $id = DB::table('as_nl_onboard_steps')->insertGetId([
            'emailId' => $e->id, 'waitDays' => $first ? 0 : max(1, min(60, $waitDays)), 'active' => 1,
            'position' => (int) DB::table('as_nl_onboard_steps')->where('deleteStatus', 1)->max('position') + 10,
            'createdBy' => $who, 'updatedBy' => $who, 'deleteStatus' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['stepId' => $id, 'emailId' => (int) $e->id];
    }

    /** The order, the waits and the switches, as the list shows them (top to bottom). */
    public static function saveSteps(array $rows, string $who): void
    {
        $known = DB::table('as_nl_onboard_steps')->where('deleteStatus', 1)->pluck('id')->map(fn ($i) => (int) $i)->all();
        DB::transaction(function () use ($rows, $known, $who) {
            $pos = 10;
            foreach ($rows as $i => $r) {
                $id = (int) ($r['id'] ?? 0);
                if (! in_array($id, $known, true)) {
                    continue;
                }
                $fields = ['position' => $pos, 'updatedBy' => $who, 'updated_at' => now()];
                if (array_key_exists('waitDays', $r)) {
                    $fields['waitDays'] = $pos === 10 ? 0 : max(1, min(60, (int) $r['waitDays']));
                } elseif ($pos === 10) {
                    $fields['waitDays'] = 0;
                }
                if (array_key_exists('active', $r)) {
                    $fields['active'] = $r['active'] ? 1 : 0;
                }
                DB::table('as_nl_onboard_steps')->where('id', $id)->update($fields);
                $pos += 10;
            }
        });
    }

    public static function deleteStep(int $id, string $who): void
    {
        $st = DB::table('as_nl_onboard_steps')->where('id', $id)->where('deleteStatus', 1)->first();
        if (! $st) {
            throw new \RuntimeException('That step is gone already.');
        }
        DB::table('as_nl_onboard_steps')->where('id', $id)->update(['deleteStatus' => 0, 'updatedBy' => $who, 'updated_at' => now()]);
        if (! DB::table('as_nl_onboard_steps')->where('deleteStatus', 1)->where('emailId', $st->emailId)->exists()) {
            AsNlEmail::where('id', $st->emailId)->where('priority', self::PRIORITY)->update(['deleteStatus' => 0, 'updatedBy' => $who]);
        }
        // The first step never waits.
        $first = DB::table('as_nl_onboard_steps')->where('deleteStatus', 1)->orderBy('position')->orderBy('id')->first();
        if ($first && (int) $first->waitDays !== 0) {
            DB::table('as_nl_onboard_steps')->where('id', $first->id)->update(['waitDays' => 0]);
        }
    }

    /** The steps with their emails and how each did. */
    public static function steps(): array
    {
        $rows = self::stepRows();
        $emails = AsNlEmail::whereIn('id', $rows->pluck('emailId'))->get()->keyBy('id');
        $stats = DB::table('as_nl_onboard_sends')->where('status', 'sent')->whereIn('stepId', $rows->pluck('id'))
            ->selectRaw('stepId, count(*) as sent, sum(case when openedAt is not null then 1 else 0 end) as opened, sum(case when clickedAt is not null then 1 else 0 end) as clicked,
                sum(case when unsubscribedAt is not null then 1 else 0 end) as unsub, sum(case when bouncedAt is not null then 1 else 0 end) as bounced')
            ->groupBy('stepId')->get()->keyBy('stepId');
        $day = 0;
        $started = false;

        return $rows->values()->map(function ($st) use ($emails, $stats, &$day, &$started) {
            $e = $emails[$st->emailId] ?? null;
            $x = $stats[$st->id] ?? null;
            if ($st->active) {
                $day += $started ? max(1, (int) $st->waitDays) : 0;
                $started = true;
            }

            return [
                'id' => $st->id, 'emailId' => $st->emailId, 'waitDays' => (int) $st->waitDays, 'active' => (bool) $st->active, 'day' => $day,
                'title' => $e?->title ?? 'Removed email', 'subject' => (string) ($e?->subject ?? ''), 'preheader' => (string) ($e?->preheader ?? ''),
                'missing' => ! $e || (int) $e->deleteStatus !== 1,
                'spam' => $e ? SpamCheck::badge($e) : null,
                'sent' => (int) ($x->sent ?? 0), 'opened' => (int) ($x->opened ?? 0), 'clicked' => (int) ($x->clicked ?? 0),
                'unsub' => (int) ($x->unsub ?? 0), 'bounced' => (int) ($x->bounced ?? 0),
            ];
        })->all();
    }

    /* ============================================================ the page */

    public static function dashboard(): array
    {
        $s = self::settings();
        $now = self::now();
        $counts = array_fill_keys(array_keys(self::STATUS_WORDS), 0);
        foreach (DB::table('as_nl_onboard_people')->selectRaw('status, count(*) as n')->groupBy('status')->get() as $r) {
            $counts[$r->status] = (int) $r->n;
        }
        $steps = self::steps();
        $active = array_values(array_filter($steps, fn ($st) => $st['active'] && ! $st['missing']));
        $nSteps = count($active);
        // Emails still to go: every step for the people not started, the rest of it for the ones on the way.
        $left = $counts['waiting'] * $nSteps;
        if ($nSteps) {
            $done = DB::table('as_nl_onboard_sends as s')->join('as_nl_onboard_people as p', 'p.id', '=', 's.personId')
                ->where('p.status', 'active')->where('s.status', 'sent')->whereIn('s.stepId', array_column($active, 'id'))->count();
            $left += max(0, $counts['active'] * $nSteps - $done);
        }
        $t = self::totals();
        $pct = fn (int $n) => $t['sent'] ? round($n * 100 / $t['sent'], 1) : 0;
        $today = self::today($s, $now);
        $finish = $s['enabled'] || $left ? self::finishEstimate($left, $s, $now) : null;
        $recent = DB::table('as_nl_onboard_sends')->where('status', '!=', 'test')->orderByDesc('id')->limit(12)->get()
            ->map(fn ($r) => ['email' => $r->email, 'subject' => $r->subject, 'status' => $r->status, 'at' => $r->sentAt ?: $r->created_at,
                'event' => $r->bouncedAt ? 'bounced' : ($r->complainedAt ? 'complained' : ($r->unsubscribedAt ? 'unsubscribed' : ($r->clickedAt ? 'clicked' : ($r->openedAt ? 'opened' : '')))),
                'error' => $r->error]);

        return [
            'settings' => $s,
            'state' => $s['enabled'] ? 'on' : ($s['pausedReason'] !== '' ? 'paused' : 'off'),
            'problems' => self::problems($s),
            'warnings' => self::warnings($s),
            'counts' => $counts,
            'people' => array_sum($counts),
            'totals' => $t,
            'rates' => ['opened' => $pct($t['opened']), 'clicked' => $pct($t['clicked']), 'bounced' => $pct($t['bounced']),
                'complained' => $pct($t['complained']), 'unsub' => $pct($t['unsub'])],
            'left' => $left,
            'peopleLeft' => $counts['waiting'] + $counts['active'],
            'today' => $today + ['nextWords' => $today['next'] ? Carbon::parse($today['next'], 'Asia/Manila')->format('g:i A') : null],
            'ramp' => self::rampAhead(7, $s),
            'finish' => $finish ? ['date' => $finish->toDateString(), 'words' => $finish->format('M j, Y'), 'days' => (int) $now->copy()->startOfDay()->diffInDays($finish->copy()->startOfDay())] : null,
            'steps' => $steps,
            'recent' => $recent,
            'provider' => [
                'name' => 'Resend', 'from' => $s['fromEmail'] !== '' ? self::from($s) : '', 'replyTo' => $s['replyTo'] ?: $s['fromEmail'],
                'ready' => app(ResendMailer::class)->configured(),
            ],
            'verifyAvailable' => app(EmailVerifier::class)->configured(),
            'tickAlive' => ($tick = AsSiteSetting::get('newsletter.tick')) && Carbon::parse($tick)->gt(now()->subMinutes(25)),
        ];
    }

    private static function clock(string $hm): string
    {
        return Carbon::parse('2000-01-01 ' . $hm . ':00')->format('g:i A');
    }
}
