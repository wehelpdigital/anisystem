<?php

namespace App\Support\Newsletter;

use App\Models\AsNlEmail;
use App\Models\AsSiteSetting;
use App\Services\AcumbamailService;
use App\Services\ResendMailer;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * THE GENERAL NURTURE FUNNEL (2026-12-03, the owner: "we still wanna do the
 * process of creating the latest news in the blog. however, we don't wanna
 * send it as an email ... all new subscribers will undergo a general nurture
 * funnel which will be edited and updated in the mother app").
 *
 * Everyone who joins the newsletter's audience (Audience: a confirmed member,
 * an Ask Anee visitor) after the funnel was switched on walks the same steps
 * on their own clock: step "day 0" right away, "day 14" fourteen days after
 * they joined, at the send time, one email a day at most, never at night. The
 * steps are emails of the newsletter's own library (as_nl_emails, the regular
 * line the owner already edits), each with the "Latest in Agriculture" card at
 * the bottom (NewsGlimpse). Each person's email goes by itself through Resend,
 * with their own name, their own unsubscribe link, and a token that counts
 * opens and clicks (Tracker), which is what the mother app's charts read.
 *
 * WITH THE FUNNEL ON, THE DAILY BROADCAST STEPS ASIDE: Planner only sends
 * what is bound to a day (the holiday greetings) so nobody gets the old line
 * and the funnel on the same morning. The farm news is never emailed now
 * (NewsEmail::emailing is off); it lives on the blog and in each funnel email's card.
 */
final class Funnel
{
    public const NAME = 'general';

    /** The hours a funnel email may go (Manila): never at night. */
    private const LATEST = '21:00';

    /** Resend takes two calls a second on the usual plan. */
    private const GAP_MS = 550;

    public static function ready(): bool
    {
        return Schema::hasTable('as_nl_funnel_steps') && Schema::hasTable('as_nl_funnel_people');
    }

    public static function on(): bool
    {
        return self::ready() && AsSiteSetting::yes('funnel.enabled', false);
    }

    public static function now(): Carbon
    {
        return Carbon::now('Asia/Manila');
    }

    public static function sendTime(): string
    {
        $t = (string) AsSiteSetting::get('funnel.send_time', '');

        return preg_match('~^\d{2}:\d{2}$~', $t) ? $t : NlSettings::sendTime();
    }

    /** Who walks in: everyone, members only, or visitors without an account only. */
    public static function who(): string
    {
        $w = (string) AsSiteSetting::get('funnel.who', 'everyone');

        return in_array($w, ['everyone', 'members', 'leads'], true) ? $w : 'everyone';
    }

    public static function startedAt(): ?Carbon
    {
        $s = (string) AsSiteSetting::get('funnel.started_at', '');

        return $s !== '' ? Carbon::parse($s, 'Asia/Manila') : null;
    }

    public static function settings(): array
    {
        return [
            'enabled' => self::on(),
            'sendTime' => self::sendTime(),
            'who' => self::who(),
            'startedAt' => self::startedAt()?->format('Y-m-d H:i'),
            'newsEmails' => NewsEmail::emailing(),
            'fromName' => NlSettings::fromName(),
            'fromEmail' => NlSettings::fromEmail(),
        ];
    }

    /** @return string what changed, in words */
    public static function saveSettings(array $in): string
    {
        $say = [];
        if (array_key_exists('sendTime', $in) && preg_match('~^\d{2}:\d{2}$~', (string) $in['sendTime'])) {
            AsSiteSetting::put('funnel.send_time', (string) $in['sendTime']);
        }
        if (array_key_exists('who', $in) && in_array($in['who'], ['everyone', 'members', 'leads'], true)) {
            AsSiteSetting::put('funnel.who', (string) $in['who']);
        }
        if (array_key_exists('enabled', $in)) {
            $was = self::on();
            $on = (bool) $in['enabled'];
            AsSiteSetting::put('funnel.enabled', $on ? '1' : '0');
            // The day the funnel first goes on is where "new subscribers" start counting.
            if ($on && ! self::startedAt()) {
                AsSiteSetting::put('funnel.started_at', self::now()->format('Y-m-d H:i:s'));
            }
            if ($on !== $was) {
                $say[] = $on ? 'The funnel is ON: everyone who subscribes from now on gets its emails, and the daily broadcast sends only the holiday greetings.'
                    : 'The funnel is OFF: nobody gets its emails until it is back on (each person keeps their place).';
            }
        }

        return $say ? implode(' ', $say) : 'Funnel settings saved.';
    }

    /* =============================================================== steps */

    /** The steps in order, with their email's words. */
    public static function steps(bool $activeOnly = false): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        return DB::table('as_nl_funnel_steps as s')->leftJoin('as_nl_emails as e', 'e.id', '=', 's.emailId')
            ->where('s.funnel', self::NAME)->where('s.deleteStatus', 1)
            ->when($activeOnly, fn ($q) => $q->where('s.active', 1)->where('e.deleteStatus', 1))
            ->orderBy('s.day')->orderBy('s.position')->orderBy('s.id')
            ->get(['s.id', 's.emailId', 's.day', 's.position', 's.active', 's.withNews', 's.updatedBy', 's.updated_at',
                'e.title', 'e.subject', 'e.preheader', 'e.status as emailStatus', 'e.deleteStatus as emailAlive', 'e.priority', 'e.meta']);
    }

    public static function addStep(int $emailId, ?int $day, string $who): object
    {
        $e = AsNlEmail::active()->find($emailId);
        if (! $e) {
            throw new \RuntimeException('That email is not in the library any more.');
        }
        if ($e->priority === 'news') {
            throw new \RuntimeException('A news email belongs to its own day. Pick an email from the regular or high lines, or make a new one.');
        }
        $last = DB::table('as_nl_funnel_steps')->where('funnel', self::NAME)->where('deleteStatus', 1)->orderByDesc('day')->orderByDesc('position')->first();
        $day ??= $last ? (int) $last->day + 1 : 0;
        $day = max(0, min(3650, $day));
        $pos = (int) DB::table('as_nl_funnel_steps')->where('funnel', self::NAME)->where('deleteStatus', 1)->where('day', $day)->max('position') + 1;
        $id = DB::table('as_nl_funnel_steps')->insertGetId([
            'funnel' => self::NAME, 'emailId' => $emailId, 'day' => $day, 'position' => $pos, 'active' => 1, 'withNews' => 1,
            'createdBy' => $who, 'updatedBy' => $who, 'deleteStatus' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        self::wakeDone();

        return DB::table('as_nl_funnel_steps')->find($id);
    }

    public static function updateStep(int $id, array $in, string $who): void
    {
        $s = DB::table('as_nl_funnel_steps')->where('id', $id)->where('deleteStatus', 1)->first();
        if (! $s) {
            throw new \RuntimeException('That step is gone. Refresh the page.');
        }
        $f = ['updatedBy' => $who, 'updated_at' => now()];
        if (array_key_exists('day', $in)) {
            $f['day'] = max(0, min(3650, (int) $in['day']));
        }
        if (array_key_exists('active', $in)) {
            $f['active'] = $in['active'] ? 1 : 0;
        }
        if (array_key_exists('withNews', $in)) {
            $f['withNews'] = $in['withNews'] ? 1 : 0;
        }
        if (array_key_exists('emailId', $in)) {
            $e = AsNlEmail::active()->find((int) $in['emailId']);
            if (! $e || $e->priority === 'news') {
                throw new \RuntimeException('Pick an email from the regular or high lines.');
            }
            $f['emailId'] = $e->id;
        }
        DB::table('as_nl_funnel_steps')->where('id', $id)->update($f);
        // People waiting for this step have their time worked out again on the next pass.
        DB::table('as_nl_funnel_people')->where('status', 'active')->where('nextStepId', $id)->update(['nextAt' => now(), 'updated_at' => now()]);
        self::wakeDone();
    }

    public static function removeStep(int $id, string $who): void
    {
        DB::table('as_nl_funnel_steps')->where('id', $id)->update(['deleteStatus' => 0, 'updatedBy' => $who, 'updated_at' => now()]);
        DB::table('as_nl_funnel_people')->where('status', 'active')->where('nextStepId', $id)->update(['nextAt' => now(), 'updated_at' => now()]);
    }

    /** People who finished every step get the new ones added after the end. */
    private static function wakeDone(): void
    {
        DB::table('as_nl_funnel_people')->where('status', 'done')->update(['status' => 'active', 'nextAt' => now(), 'updated_at' => now()]);
    }

    /* ========================================================== who walks in */

    /** Everyone who subscribed since the funnel began and is not in it yet. @return int how many came in */
    public static function enroll(): int
    {
        $since = self::startedAt();
        if (! self::on() || ! $since) {
            return 0;
        }

        return self::admit(self::audience()->where('a.created_at', '>=', $since->format('Y-m-d H:i:s')), 'new');
    }

    /** The people already on the lists, put in by hand from the mother app ("start everyone"). */
    public static function enrollExisting(): int
    {
        if (! self::ready()) {
            return 0;
        }

        return self::admit(self::audience(), 'existing', true);
    }

    /** How many of the people already on the lists are not in the funnel. */
    public static function outsideCount(): int
    {
        return self::ready() ? self::audience()->count() : 0;
    }

    private static function audience()
    {
        $who = self::who();

        return DB::table('as_nl_audience as a')
            ->leftJoin('as_nl_funnel_people as p', function ($j) {
                $j->on('p.email', '=', 'a.email')->where('p.funnel', '=', self::NAME);
            })
            ->whereNull('p.id')->where('a.unsubscribed', 0)
            ->when($who === 'members', fn ($q) => $q->whereNotNull('a.userId'))
            ->when($who === 'leads', fn ($q) => $q->whereNull('a.userId'));
    }

    private static function admit($query, string $source, bool $joinNow = false): int
    {
        $rows = $query->limit(2000)->get(['a.email', 'a.userId', 'a.name', 'a.created_at']);
        $steps = self::steps(true);
        $n = 0;
        foreach ($rows as $r) {
            if (Audience::skip((string) $r->email)) {
                continue;
            }
            $joined = $joinNow ? self::now() : Carbon::parse((string) $r->created_at, 'Asia/Manila');
            $p = (object) ['joinedAt' => $joined->format('Y-m-d H:i:s'), 'lastDay' => -1, 'lastPosition' => -1, 'lastStepId' => 0, 'lastSentAt' => null];
            $next = self::nextStep($p, $steps);
            try {
                DB::table('as_nl_funnel_people')->insert([
                    'funnel' => self::NAME, 'email' => strtolower((string) $r->email), 'userId' => $r->userId, 'name' => $r->name,
                    'joinedAt' => $p->joinedAt, 'source' => $source, 'status' => $next ? 'active' : 'done',
                    'nextStepId' => $next?->id, 'nextAt' => $next ? self::dueAt($p, $next)->format('Y-m-d H:i:s') : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $n++;
            } catch (\Illuminate\Database\QueryException $e) {
                // Someone already in (two passes at once): the unique key keeps them once.
            }
        }

        return $n;
    }

    /* ============================================================ the clock */

    /** The first switched on step after the last one this person got. */
    private static function nextStep(object $p, Collection $steps): ?object
    {
        foreach ($steps as $s) {
            if (! (int) $s->active) {
                continue;
            }
            if ((int) $s->day > (int) $p->lastDay
                || ((int) $s->day === (int) $p->lastDay && ((int) $s->position > (int) $p->lastPosition
                    || ((int) $s->position === (int) $p->lastPosition && (int) $s->id > (int) $p->lastStepId)))) {
                return $s;
            }
        }

        return null;
    }

    /**
     * When a step is due for a person: day 0 at once, day N at the send time N days after they joined; never
     * twice in one day; never at night (the next morning's send time instead); and never in the past.
     */
    private static function dueAt(object $p, object $step, ?Carbon $now = null): Carbon
    {
        $now ??= self::now();
        $joined = Carbon::parse((string) $p->joinedAt, 'Asia/Manila');
        $at = (int) $step->day === 0 ? $joined->copy() : $joined->copy()->startOfDay()->addDays((int) $step->day)->setTimeFromTimeString(self::sendTime());
        if ($p->lastSentAt) {
            $tomorrow = Carbon::parse((string) $p->lastSentAt, 'Asia/Manila')->startOfDay()->addDay()->setTimeFromTimeString(self::sendTime());
            $at = $at->max($tomorrow);
        }
        $at = $at->max($now);

        return self::inHours($at);
    }

    private static function inHours(Carbon $at): Carbon
    {
        $start = $at->copy()->setTimeFromTimeString(self::sendTime());
        $end = $at->copy()->setTimeFromTimeString(self::LATEST);
        if ($at->lt($start)) {
            return $start;
        }
        if ($at->gte($end)) {
            return $start->addDay();
        }

        return $at;
    }

    /**
     * One pass (newsletter:tick, every ten minutes): take in the new subscribers, then send whatever is due.
     *
     * @return array{status: string, enrolled?: int, sent?: int, failed?: int, finished?: int, skipped?: int}
     */
    public static function run(int $limit = 40, bool $dry = false): array
    {
        if (! self::on()) {
            return ['status' => 'off'];
        }
        $lock = Cache::lock('nl-funnel', 900);
        if (! $lock->get()) {
            return ['status' => 'busy'];
        }
        try {
            $out = ['status' => 'done', 'enrolled' => self::enroll(), 'sent' => 0, 'failed' => 0, 'finished' => 0, 'skipped' => 0];
            $now = self::now();
            $steps = self::steps(true);
            $unsub = DB::table('as_nl_audience')->where('unsubscribed', 1)->pluck('email')->map(fn ($e) => strtolower($e))->flip();
            $due = DB::table('as_nl_funnel_people')->where('funnel', self::NAME)->where('status', 'active')
                ->where('nextAt', '<=', $now->format('Y-m-d H:i:s'))->orderBy('nextAt')->limit($limit)->get();
            $streak = 0;
            foreach ($due as $p) {
                if (isset($unsub[strtolower($p->email)])) {
                    DB::table('as_nl_funnel_people')->where('id', $p->id)->update(['status' => 'unsubscribed', 'nextAt' => null, 'updated_at' => now()]);
                    $out['skipped']++;

                    continue;
                }
                $step = self::nextStep($p, $steps);
                if (! $step) {
                    DB::table('as_nl_funnel_people')->where('id', $p->id)->update(['status' => 'done', 'nextStepId' => null, 'nextAt' => null, 'updated_at' => now()]);
                    $out['finished']++;

                    continue;
                }
                // The steps may have moved since this time was set: is it really due now?
                $at = self::dueAt($p, $step, $now);
                if ($at->gt($now->copy()->addMinutes(1))) {
                    DB::table('as_nl_funnel_people')->where('id', $p->id)->update(['nextStepId' => $step->id, 'nextAt' => $at->format('Y-m-d H:i:s'), 'updated_at' => now()]);

                    continue;
                }
                if ($dry) {
                    $out['sent']++;

                    continue;
                }
                $r = self::sendOne($p, $step);
                $sentAt = self::now();
                $after = (object) ['joinedAt' => $p->joinedAt, 'lastDay' => (int) $step->day, 'lastPosition' => (int) $step->position,
                    'lastStepId' => (int) $step->id, 'lastSentAt' => $sentAt->format('Y-m-d H:i:s')];
                $next = self::nextStep($after, $steps);
                if ($r['ok'] || $r['skip']) {
                    DB::table('as_nl_funnel_people')->where('id', $p->id)->update([
                        'lastDay' => $after->lastDay, 'lastPosition' => $after->lastPosition, 'lastStepId' => $after->lastStepId,
                        'lastSentAt' => $r['ok'] ? $after->lastSentAt : $p->lastSentAt,
                        'sentCount' => (int) $p->sentCount + ($r['ok'] ? 1 : 0),
                        'status' => $next ? 'active' : 'done', 'nextStepId' => $next?->id,
                        'nextAt' => $next ? self::dueAt($after, $next, $sentAt)->format('Y-m-d H:i:s') : null,
                        'note' => $r['skip'] ? mb_substr($r['error'], 0, 300) : null, 'updated_at' => now(),
                    ]);
                    $r['ok'] ? $out['sent']++ : $out['skipped']++;
                    $streak = 0;
                    $out['finished'] += $next ? 0 : 1;
                } else {
                    // A refused send tries again in an hour. Only an address the mail service itself rejects
                    // (three times) stops that person; the service being down stops nobody, and the pass
                    // ends after three refusals in a row so a whole outage is not hammered.
                    $theirs = (bool) preg_match('~validation|invalid|not a valid|recipient|bounc|suppress|blocked~i', $r['error']);
                    $fails = DB::table('as_nl_funnel_sends')->where('personId', $p->id)->where('stepId', $step->id)->where('status', 'failed')->count();
                    DB::table('as_nl_funnel_people')->where('id', $p->id)->update($theirs && $fails >= 3
                        ? ['status' => 'stopped', 'nextAt' => null, 'note' => mb_substr('Stopped: the mail service refused this address 3 times (' . $r['error'] . ')', 0, 300), 'updated_at' => now()]
                        : ['nextAt' => self::inHours($sentAt->copy()->addHour())->format('Y-m-d H:i:s'), 'note' => mb_substr('Will try again: ' . $r['error'], 0, 300), 'updated_at' => now()]);
                    $out['failed']++;
                    $streak = $theirs ? 0 : $streak + 1;
                    if ($streak >= 3) {
                        $out['status'] = 'paused: the mail service refused 3 in a row (' . mb_substr($r['error'], 0, 120) . ')';
                        break;
                    }
                }
                usleep(self::GAP_MS * 1000);
            }

            return $out;
        } finally {
            $lock->release();
        }
    }

    /**
     * One person's email for one step, by itself through Resend.
     *
     * @return array{ok: bool, skip: bool, error: string, sendId: int|null}
     */
    public static function sendOne(object $p, object $step): array
    {
        $e = AsNlEmail::active()->find((int) $step->emailId);
        if (! $e || $e->kind !== 'builder') {
            return ['ok' => false, 'skip' => true, 'error' => 'Step skipped: its email was removed from the library.', 'sendId' => null];
        }
        $token = Tracker::token();
        $sample = self::sample($p);
        $built = self::build($e, (bool) $step->withNews, $sample, $token, 'personal', 'funnel-day-' . (int) $step->day);
        $subject = mb_substr(MergeTags::fillText(trim((string) $e->subject) ?: $e->title, $sample), 0, 250);
        $id = DB::table('as_nl_funnel_sends')->insertGetId([
            'personId' => $p->id, 'stepId' => $step->id, 'emailId' => $e->id, 'email' => $p->email, 'token' => $token,
            'subject' => $subject, 'status' => 'sending', 'links' => json_encode($built['links'], JSON_UNESCAPED_SLASHES),
            'newsPageId' => $built['newsPageId'], 'created_at' => now(), 'updated_at' => now(),
        ]);
        $mailer = app(ResendMailer::class);
        $rid = $mailer->send((string) $p->email, (string) ($p->name ?? ''), $subject, $built['html'], [
            'from' => NlSettings::fromName() . ' <' . NlSettings::fromEmail() . '>',
            'replyTo' => NlSettings::fromEmail(),
            'headers' => [
                'List-Unsubscribe' => '<' . Tracker::unsubUrl($token) . '>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ],
        ]);
        DB::table('as_nl_funnel_sends')->where('id', $id)->update($rid
            ? ['status' => 'sent', 'resendId' => $rid, 'sentAt' => now(), 'updated_at' => now()]
            : ['status' => 'failed', 'error' => mb_substr((string) $mailer->lastError(), 0, 600), 'updated_at' => now()]);

        return ['ok' => (bool) $rid, 'skip' => false, 'error' => $rid ? '' : (string) $mailer->lastError(), 'sendId' => $id];
    }

    /** The merge fields for a person: their first name (or "kaibigan"), their address. */
    public static function sample(object $p): array
    {
        $first = trim((string) strtok(trim((string) ($p->name ?? '')), ' '));

        return ['NAME' => $first, 'GREET' => $first !== '' ? $first : MergeTags::GREET_FALLBACK, 'EMAIL' => (string) $p->email];
    }

    /**
     * The whole email for one person: the step's email, the news card, their footer links, counted links.
     *
     * @return array{html: string, links: list<string>, newsPageId: int|null}
     */
    public static function build(AsNlEmail $e, bool $withNews, array $sample, string $token, string $mode = 'personal', string $utm = ''): array
    {
        $theme = Theme::get();
        $news = $withNews ? NewsGlimpse::latest() : null;
        $html = Renderer::html([
            'subject' => (string) $e->subject, 'preheader' => (string) $e->preheader, 'content' => $e->blocks ?? [],
            'after' => $news ? NewsGlimpse::rows($theme, $news) : '',
            'footLinks' => ['unsub' => Tracker::unsubUrl($token), 'web' => Tracker::webUrl($token)],
        ], $theme, $mode, $utm, $mode === 'preview' ? 'light' : 'auto', $sample);
        if ($mode !== 'personal') {
            return ['html' => $html, 'links' => [], 'newsPageId' => $news['pageId'] ?? null];
        }
        $w = Tracker::wrap($html, $token);

        return ['html' => $w['html'], 'links' => $w['links'], 'newsPageId' => $news['pageId'] ?? null];
    }

    /** A step as the builder's preview shows it (the news card included). */
    public static function preview(int $stepId, ?int $emailId = null, ?bool $withNews = null): string
    {
        $s = DB::table('as_nl_funnel_steps')->find($stepId);
        $e = AsNlEmail::active()->find($emailId ?: (int) ($s->emailId ?? 0));
        if (! $e) {
            throw new \RuntimeException('That email is not in the library any more.');
        }

        return self::build($e, $withNews ?? (bool) ($s->withNews ?? true), ['NAME' => 'Juan', 'GREET' => 'Juan', 'EMAIL' => 'juan@example.com'], 'preview', 'preview')['html'];
    }

    /** A test of a step to one address, exactly as a person would get it (counted as a test, not in the charts). */
    public static function test(int $stepId, string $to, string $first): void
    {
        $s = DB::table('as_nl_funnel_steps')->where('id', $stepId)->where('deleteStatus', 1)->first();
        $e = $s ? AsNlEmail::active()->find((int) $s->emailId) : null;
        if (! $e) {
            throw new \RuntimeException('That step has no email to send.');
        }
        $token = Tracker::token();
        $sample = ['NAME' => $first, 'GREET' => $first ?: MergeTags::GREET_FALLBACK, 'EMAIL' => $to];
        $built = self::build($e, (bool) $s->withNews, $sample, $token, 'personal', 'funnel-test');
        $subject = '[Test] ' . MergeTags::fillText(trim((string) $e->subject) ?: $e->title, $sample);
        DB::table('as_nl_funnel_sends')->insert([
            'personId' => 0, 'stepId' => $s->id, 'emailId' => $e->id, 'email' => $to, 'token' => $token, 'subject' => mb_substr($subject, 0, 250),
            'status' => 'test', 'links' => json_encode($built['links'], JSON_UNESCAPED_SLASHES), 'newsPageId' => $built['newsPageId'],
            'sentAt' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $mailer = app(ResendMailer::class);
        if (! $mailer->send($to, '', $subject, $built['html'], ['from' => NlSettings::fromName() . ' <' . NlSettings::fromEmail() . '>', 'replyTo' => NlSettings::fromEmail()])) {
            throw new \RuntimeException('The test did not go: ' . ($mailer->lastError() ?: 'the mail service refused it.'));
        }
    }

    /* ======================================================= opens and clicks */

    private static function send(string $token): ?object
    {
        return self::ready() && preg_match('~^[A-Za-z0-9]{32}$~', $token) ? DB::table('as_nl_funnel_sends')->where('token', $token)->first() : null;
    }

    public static function opened(string $token): void
    {
        $s = self::send($token);
        if (! $s) {
            return;
        }
        DB::table('as_nl_funnel_sends')->where('id', $s->id)->update(['opens' => (int) $s->opens + 1, 'openedAt' => $s->openedAt ?: now(), 'updated_at' => now()]);
        if (! $s->openedAt && $s->personId) {
            DB::table('as_nl_funnel_people')->where('id', $s->personId)->increment('openCount');
        }
    }

    /** Count a click and say where it goes (null: not one of this email's links). */
    public static function clicked(string $token, int $n, string $ua = ''): ?string
    {
        $s = self::send($token);
        if (! $s) {
            return null;
        }
        $links = json_decode((string) $s->links, true) ?: [];
        $url = $links[$n] ?? null;
        if (! is_string($url) || ! preg_match('~^https?://~i', $url)) {
            return null;
        }
        DB::table('as_nl_funnel_clicks')->insert(['sendId' => $s->id, 'n' => $n, 'url' => mb_substr($url, 0, 1000), 'ua' => mb_substr($ua, 0, 300), 'at' => now()]);
        DB::table('as_nl_funnel_sends')->where('id', $s->id)->update([
            'clicks' => (int) $s->clicks + 1, 'clickedAt' => $s->clickedAt ?: now(),
            // A click is an open the picture did not tell us about.
            'openedAt' => $s->openedAt ?: now(), 'opens' => max(1, (int) $s->opens), 'updated_at' => now(),
        ]);
        if ($s->personId) {
            if (! $s->clickedAt) {
                DB::table('as_nl_funnel_people')->where('id', $s->personId)->increment('clickCount');
            }
            if (! $s->openedAt) {
                DB::table('as_nl_funnel_people')->where('id', $s->personId)->increment('openCount');
            }
        }

        return $url;
    }

    /** @return array{email: string, name: string, already: bool}|null */
    public static function unsubscribe(string $token): ?array
    {
        $s = self::send($token);
        if (! $s) {
            return null;
        }
        $email = strtolower((string) $s->email);
        $p = $s->personId ? DB::table('as_nl_funnel_people')->find($s->personId) : null;
        $already = $p && $p->status === 'unsubscribed';
        if (! $s->unsubscribedAt) {
            DB::table('as_nl_funnel_sends')->where('id', $s->id)->update(['unsubscribedAt' => now(), 'updated_at' => now()]);
        }
        if ($p && ! $already) {
            DB::table('as_nl_funnel_people')->where('id', $p->id)->update(['status' => 'unsubscribed', 'nextAt' => null, 'updated_at' => now()]);
        }
        if ($s->status === 'test') {
            return ['email' => $email, 'name' => '', 'already' => false];
        }
        // Final for every anee.io list too: the holiday greetings stop as well (Audience: unsubscribes are final).
        $row = DB::table('as_nl_audience')->where('email', $email)->first();
        if ($row && ! (int) $row->unsubscribed) {
            DB::table('as_nl_audience')->where('id', $row->id)->update(['unsubscribed' => 1, 'error' => 'Unsubscribed (from a funnel email)', 'syncedAt' => now(), 'updated_at' => now()]);
            try {
                $am = app(AcumbamailService::class);
                $lists = Seg::lists();
                foreach ((array) json_decode((string) $row->cells, true) as $c) {
                    if (isset($lists[$c])) {
                        $am->listUnsubscribe((int) $lists[$c], $email);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return ['email' => $email, 'name' => (string) ($p->name ?? $row->name ?? ''), 'already' => $already];
    }

    /** The email in the browser, as that person got it (the news card as it is now). */
    public static function webView(string $token): ?string
    {
        $s = self::send($token);
        $e = $s ? AsNlEmail::find((int) $s->emailId) : null;
        if (! $e) {
            return null;
        }
        $step = DB::table('as_nl_funnel_steps')->find($s->stepId);
        $p = $s->personId ? DB::table('as_nl_funnel_people')->find($s->personId) : null;
        $sample = $p ? self::sample($p) : ['NAME' => '', 'GREET' => MergeTags::GREET_FALLBACK, 'EMAIL' => (string) $s->email];

        return self::build($e, (bool) ($step->withNews ?? true), $sample, $token, 'test')['html'];
    }

    /* ================================================================ charts */

    public static function dashboard(): array
    {
        $steps = self::steps();
        $agg = DB::table('as_nl_funnel_sends')->where('status', '!=', 'test')->groupBy('stepId')
            ->selectRaw("stepId, sum(status = 'sent') as sent, sum(status = 'failed') as failed, sum(openedAt is not null) as opened,
                sum(clickedAt is not null) as clicked, sum(unsubscribedAt is not null) as unsub, max(sentAt) as lastAt")
            ->get()->keyBy('stepId');
        $waiting = DB::table('as_nl_funnel_people')->where('status', 'active')->whereNotNull('nextStepId')->groupBy('nextStepId')
            ->selectRaw('nextStepId, count(*) as n, min(nextAt) as soonest')->get()->keyBy('nextStepId');

        $rows = $steps->map(function ($s) use ($agg, $waiting) {
            $a = $agg[$s->id] ?? null;
            $meta = json_decode((string) $s->meta, true) ?: [];

            return [
                'id' => $s->id, 'emailId' => $s->emailId, 'day' => (int) $s->day, 'position' => (int) $s->position,
                'active' => (bool) $s->active, 'withNews' => (bool) $s->withNews,
                'title' => (string) ($s->title ?? '(removed email)'), 'subject' => (string) ($s->subject ?? ''),
                'series' => $meta['series'] ?? null, 'purpose' => $meta['purpose'] ?? null,
                'missing' => ! $s->emailAlive, 'emailStatus' => $s->emailStatus,
                'sent' => (int) ($a->sent ?? 0), 'failed' => (int) ($a->failed ?? 0), 'opened' => (int) ($a->opened ?? 0),
                'clicked' => (int) ($a->clicked ?? 0), 'unsub' => (int) ($a->unsub ?? 0), 'lastAt' => $a->lastAt ?? null,
                'waiting' => (int) ($waiting[$s->id]->n ?? 0), 'soonest' => $waiting[$s->id]->soonest ?? null,
            ];
        })->values();

        $people = DB::table('as_nl_funnel_people')->where('funnel', self::NAME)->groupBy('status')->selectRaw('status, count(*) n')->pluck('n', 'status');
        $tot = DB::table('as_nl_funnel_sends')->where('status', '!=', 'test')
            ->selectRaw("sum(status = 'sent') as sent, sum(status = 'failed') as failed, sum(openedAt is not null) as opened, sum(clickedAt is not null) as clicked, sum(unsubscribedAt is not null) as unsub")->first();
        $since = self::now()->subDays(29)->startOfDay();
        $series = [];
        for ($d = $since->copy(); $d->lte(self::now()); $d->addDay()) {
            $series[$d->toDateString()] = ['date' => $d->toDateString(), 'sent' => 0, 'opened' => 0, 'clicked' => 0, 'joined' => 0];
        }
        $fill = function (string $table, string $col, string $key, ?\Closure $w = null) use (&$series, $since) {
            $q = DB::table($table)->where($col, '>=', $since->format('Y-m-d H:i:s'));
            if ($w) {
                $w($q);
            }
            foreach ($q->selectRaw("date($col) as d, count(*) as n")->groupBy('d')->get() as $r) {
                if (isset($series[$r->d])) {
                    $series[$r->d][$key] = (int) $r->n;
                }
            }
        };
        $fill('as_nl_funnel_sends', 'sentAt', 'sent', fn ($q) => $q->where('status', 'sent'));
        $fill('as_nl_funnel_sends', 'openedAt', 'opened', fn ($q) => $q->where('status', 'sent'));
        $fill('as_nl_funnel_sends', 'clickedAt', 'clicked', fn ($q) => $q->where('status', 'sent'));
        $fill('as_nl_funnel_people', 'joinedAt', 'joined');

        $enrolled = (int) DB::table('as_nl_funnel_people')->where('funnel', self::NAME)->count();
        $stage = fn (int $day) => (int) DB::table('as_nl_funnel_people')->where('funnel', self::NAME)->where('lastDay', '>=', $day)->count();
        $stages = [
            ['label' => 'In the funnel', 'n' => $enrolled],
            ['label' => 'Got the first email', 'n' => (int) DB::table('as_nl_funnel_people')->where('funnel', self::NAME)->where('sentCount', '>', 0)->count()],
            ['label' => 'Opened at least one', 'n' => (int) DB::table('as_nl_funnel_people')->where('funnel', self::NAME)->where('openCount', '>', 0)->count()],
            ['label' => 'Clicked at least one', 'n' => (int) DB::table('as_nl_funnel_people')->where('funnel', self::NAME)->where('clickCount', '>', 0)->count()],
            ['label' => 'Reached week 2', 'n' => $stage(7)],
            ['label' => 'Reached month 2', 'n' => $stage(30)],
            ['label' => 'Reached month 4', 'n' => $stage(90)],
            ['label' => 'Reached month 7', 'n' => $stage(180)],
        ];
        $sent = (int) ($tot->sent ?? 0);

        return [
            'settings' => self::settings(),
            'outside' => self::outsideCount(),
            'kpi' => [
                'active' => (int) ($people['active'] ?? 0), 'done' => (int) ($people['done'] ?? 0),
                'unsubscribed' => (int) ($people['unsubscribed'] ?? 0), 'stopped' => (int) ($people['stopped'] ?? 0),
                'enrolled' => $enrolled, 'sent' => $sent, 'failed' => (int) ($tot->failed ?? 0),
                'opened' => (int) ($tot->opened ?? 0), 'clicked' => (int) ($tot->clicked ?? 0), 'unsub' => (int) ($tot->unsub ?? 0),
                'openRate' => $sent ? round(100 * (int) $tot->opened / $sent, 1) : null,
                'clickRate' => $sent ? round(100 * (int) $tot->clicked / $sent, 1) : null,
                'unsubRate' => $sent ? round(100 * (int) $tot->unsub / $sent, 1) : null,
                'dueToday' => (int) DB::table('as_nl_funnel_people')->where('status', 'active')->where('nextAt', '<=', self::now()->endOfDay()->format('Y-m-d H:i:s'))->count(),
            ],
            'steps' => $rows,
            'series' => array_values($series),
            'stages' => $stages,
            'activity' => self::activity(24),
            'news' => NewsGlimpse::latest(),
        ];
    }

    /** The latest things that happened: sent, opened, clicked, left. */
    public static function activity(int $limit = 24): array
    {
        $names = fn ($ids) => DB::table('as_nl_funnel_people')->whereIn('id', $ids)->pluck('name', 'id');
        $sends = DB::table('as_nl_funnel_sends as s')->leftJoin('as_nl_funnel_steps as st', 'st.id', '=', 's.stepId')
            ->where('s.status', '!=', 'test')
            ->where(fn ($q) => $q->whereNotNull('s.sentAt')->orWhereNotNull('s.openedAt')->orWhere('s.status', 'failed'))
            ->orderByDesc('s.updated_at')->limit($limit * 2)
            ->get(['s.id', 's.personId', 's.email', 's.subject', 's.status', 's.sentAt', 's.openedAt', 's.clickedAt', 's.unsubscribedAt', 's.updated_at', 'st.day']);
        $who = $names($sends->pluck('personId')->unique()->all());
        $ev = [];
        foreach ($sends as $s) {
            $base = ['person' => (string) ($who[$s->personId] ?? '') ?: $s->email, 'personId' => $s->personId, 'email' => $s->email, 'subject' => $s->subject, 'day' => $s->day];
            if ($s->status === 'failed') {
                $ev[] = $base + ['kind' => 'failed', 'at' => (string) $s->updated_at];
            }
            foreach (['sentAt' => 'sent', 'openedAt' => 'opened', 'clickedAt' => 'clicked', 'unsubscribedAt' => 'left'] as $col => $kind) {
                if ($s->{$col}) {
                    $ev[] = $base + ['kind' => $kind, 'at' => (string) $s->{$col}];
                }
            }
        }
        usort($ev, fn ($a, $b) => strcmp($b['at'], $a['at']));

        return array_slice($ev, 0, $limit);
    }

    public static function people(string $q = '', string $status = '', int $stepId = 0, int $page = 1): array
    {
        $steps = self::steps()->keyBy('id');
        $query = DB::table('as_nl_funnel_people')->where('funnel', self::NAME)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('email', 'like', '%' . $q . '%')->orWhere('name', 'like', '%' . $q . '%')))
            ->when(in_array($status, ['active', 'done', 'unsubscribed', 'stopped'], true), fn ($w) => $w->where('status', $status))
            ->when($stepId > 0, fn ($w) => $w->where('nextStepId', $stepId));
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('joinedAt')->offset(max(0, $page - 1) * 50)->limit(50)->get();

        return [
            'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50),
            'rows' => $rows->map(function ($p) use ($steps) {
                $next = $p->nextStepId ? ($steps[$p->nextStepId] ?? null) : null;

                return [
                    'id' => $p->id, 'name' => $p->name, 'email' => $p->email, 'member' => (bool) $p->userId, 'source' => $p->source,
                    'joinedAt' => substr((string) $p->joinedAt, 0, 16), 'status' => $p->status, 'lastDay' => (int) $p->lastDay,
                    'daysIn' => (int) Carbon::parse((string) $p->joinedAt, 'Asia/Manila')->startOfDay()->diffInDays(self::now()->startOfDay()),
                    'next' => $next ? ['day' => (int) $next->day, 'title' => $next->title] : null, 'nextAt' => $p->nextAt ? substr((string) $p->nextAt, 0, 16) : null,
                    'sent' => (int) $p->sentCount, 'opened' => (int) $p->openCount, 'clicked' => (int) $p->clickCount, 'note' => $p->note,
                ];
            })->values(),
        ];
    }

    public static function person(int $id): array
    {
        $p = DB::table('as_nl_funnel_people')->find($id);
        if (! $p) {
            throw new \RuntimeException('That person is not in the funnel.');
        }
        $sends = DB::table('as_nl_funnel_sends as s')->leftJoin('as_nl_funnel_steps as st', 'st.id', '=', 's.stepId')
            ->where('s.personId', $id)->orderBy('s.id')
            ->get(['s.id', 's.subject', 's.status', 's.error', 's.sentAt', 's.openedAt', 's.opens', 's.clickedAt', 's.clicks', 's.unsubscribedAt', 'st.day']);
        $clicks = DB::table('as_nl_funnel_clicks')->whereIn('sendId', $sends->pluck('id'))->orderBy('at')->get(['sendId', 'url', 'at'])->groupBy('sendId');
        $steps = self::steps(true);
        $coming = [];
        $probe = (object) ['joinedAt' => $p->joinedAt, 'lastDay' => $p->lastDay, 'lastPosition' => $p->lastPosition, 'lastStepId' => $p->lastStepId ?? 0, 'lastSentAt' => $p->lastSentAt];
        if (in_array($p->status, ['active', 'done'], true)) {
            for ($i = 0; $i < 3; $i++) {
                $n = self::nextStep($probe, $steps);
                if (! $n) {
                    break;
                }
                $at = self::dueAt($probe, $n);
                $coming[] = ['day' => (int) $n->day, 'title' => $n->title, 'at' => $at->format('Y-m-d H:i')];
                $probe = (object) ['joinedAt' => $p->joinedAt, 'lastDay' => (int) $n->day, 'lastPosition' => (int) $n->position, 'lastStepId' => (int) $n->id, 'lastSentAt' => $at->format('Y-m-d H:i:s')];
            }
        }

        return [
            'person' => ['id' => $p->id, 'name' => $p->name, 'email' => $p->email, 'member' => (bool) $p->userId, 'joinedAt' => substr((string) $p->joinedAt, 0, 16),
                'status' => $p->status, 'source' => $p->source, 'sent' => (int) $p->sentCount, 'opened' => (int) $p->openCount, 'clicked' => (int) $p->clickCount, 'note' => $p->note],
            'sends' => $sends->map(fn ($s) => [
                'id' => $s->id, 'day' => $s->day, 'subject' => $s->subject, 'status' => $s->status, 'error' => $s->error,
                'sentAt' => $s->sentAt ? substr((string) $s->sentAt, 0, 16) : null, 'openedAt' => $s->openedAt ? substr((string) $s->openedAt, 0, 16) : null,
                'opens' => (int) $s->opens, 'clickedAt' => $s->clickedAt ? substr((string) $s->clickedAt, 0, 16) : null, 'clicks' => (int) $s->clicks,
                'unsubscribedAt' => $s->unsubscribedAt, 'links' => ($clicks[$s->id] ?? collect())->map(fn ($c) => ['url' => $c->url, 'at' => substr((string) $c->at, 0, 16)])->values(),
            ])->values(),
            'coming' => $coming,
        ];
    }

    public static function stepPeople(int $stepId, string $filter = ''): array
    {
        $q = DB::table('as_nl_funnel_sends as s')->leftJoin('as_nl_funnel_people as p', 'p.id', '=', 's.personId')
            ->where('s.stepId', $stepId)->where('s.status', '!=', 'test')
            ->when($filter === 'opened', fn ($w) => $w->whereNotNull('s.openedAt'))
            ->when($filter === 'clicked', fn ($w) => $w->whereNotNull('s.clickedAt'))
            ->when($filter === 'unopened', fn ($w) => $w->where('s.status', 'sent')->whereNull('s.openedAt'))
            ->when($filter === 'failed', fn ($w) => $w->where('s.status', 'failed'));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('s.id')->limit(200)->get(['s.id', 's.personId', 's.email', 'p.name', 's.status', 's.error', 's.sentAt', 's.openedAt', 's.opens', 's.clickedAt', 's.clicks', 's.unsubscribedAt']);
        $waiting = DB::table('as_nl_funnel_people')->where('status', 'active')->where('nextStepId', $stepId)->orderBy('nextAt')->limit(50)->get(['id', 'name', 'email', 'nextAt']);

        return [
            'total' => $total,
            'rows' => $rows->map(fn ($r) => ['personId' => $r->personId, 'name' => $r->name, 'email' => $r->email, 'status' => $r->status, 'error' => $r->error,
                'sentAt' => $r->sentAt ? substr((string) $r->sentAt, 0, 16) : null, 'openedAt' => $r->openedAt ? substr((string) $r->openedAt, 0, 16) : null, 'opens' => (int) $r->opens,
                'clickedAt' => $r->clickedAt ? substr((string) $r->clickedAt, 0, 16) : null, 'clicks' => (int) $r->clicks, 'left' => (bool) $r->unsubscribedAt])->values(),
            'waiting' => $waiting->map(fn ($w) => ['personId' => $w->id, 'name' => $w->name, 'email' => $w->email, 'at' => substr((string) $w->nextAt, 0, 16)])->values(),
        ];
    }
}
