<?php

namespace App\Support\Newsletter;

use App\Models\AsNlEmail;
use App\Models\AsSiteSetting;
use App\Services\AcumbamailService;
use App\Services\ResendMailer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * THE GENERAL NURTURE FUNNEL (2026-12-03, the owner: "all new subscribers will
 * undergo a general nurture funnel which will be edited and updated in the
 * mother app", then "like keap or infusion where you can create drag drop with
 * arrows and connect them").
 *
 * Everyone who joins the newsletter's audience (a confirmed member, an Ask Anee
 * visitor) after the funnel was switched on enters at the Start block of the
 * flow (Flow) and walks its arrows on their own clock: an Email block sends when
 * they reach it, a Sequence sends each of its emails on its day, a Wait holds
 * them, an If / else sends them down yes or no, a Wait until holds them until
 * they click (or make an account, or pay) or the days run out. One email a day
 * at most, never at night. Each person's email goes by itself through Resend,
 * with their own unsubscribe link, the "Latest in Agriculture" card at the
 * bottom (NewsGlimpse) and a token that counts opens and clicks (Tracker).
 *
 * The farm news is not emailed (NewsEmail::emailing is off), and the broadcast
 * no longer deals out the regular sequence (Planner): announcements and holiday
 * greetings still go to everyone.
 */
final class Funnel
{
    public const NAME = 'general';

    /** The hours a funnel email may go (Manila): never at night. */
    private const LATEST = '21:00';

    /** Resend takes two calls a second on the usual plan. */
    private const GAP_MS = 550;

    /** The most blocks one person crosses in one pass (a guard; a real flow never needs it). */
    private const HOPS = 40;

    public static function ready(): bool
    {
        return Schema::hasTable('as_nl_funnel_people') && Schema::hasTable('as_nl_flows') && Schema::hasColumn('as_nl_funnel_people', 'nodeId');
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

    /** Who walks in: the Start block says (everyone, members only, visitors without an account only). */
    public static function who(?array $g = null): string
    {
        $s = Flow::start($g ?? Flow::live());

        return $s['who'] ?? 'everyone';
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
        if (array_key_exists('enabled', $in)) {
            $was = self::on();
            $on = (bool) $in['enabled'];
            if ($on && ! Flow::live()['nodes']) {
                throw new \RuntimeException('Publish the flow first: there is nothing live for people to walk.');
            }
            AsSiteSetting::put('funnel.enabled', $on ? '1' : '0');
            // The day the funnel first goes on is where "new subscribers" start counting.
            if ($on && ! self::startedAt()) {
                AsSiteSetting::put('funnel.started_at', self::now()->format('Y-m-d H:i:s'));
            }
            if ($on !== $was) {
                $say[] = $on ? 'The funnel is ON: everyone who subscribes from now on enters at the Start block.'
                    : 'The funnel is OFF: nobody gets its emails until it is back on (each person keeps their place).';
            }
        }

        return $say ? implode(' ', $say) : 'Funnel settings saved.';
    }

    /* ========================================================== who walks in */

    /** Everyone who subscribed since the funnel began and is not in it yet. @return int how many came in */
    public static function enroll(?array $g = null): int
    {
        $since = self::startedAt();
        if (! self::on() || ! $since) {
            return 0;
        }

        return self::admit(self::audience($g)->where('a.created_at', '>=', $since->format('Y-m-d H:i:s')), 'new', false, $g);
    }

    /** The people already on the lists, put in by hand from the mother app. */
    public static function enrollExisting(): int
    {
        return self::ready() ? self::admit(self::audience(), 'existing', true) : 0;
    }

    public static function outsideCount(): int
    {
        return self::ready() ? self::audience()->count() : 0;
    }

    private static function audience(?array $g = null)
    {
        $who = self::who($g);

        return DB::table('as_nl_audience as a')
            ->leftJoin('as_nl_funnel_people as p', function ($j) {
                $j->on('p.email', '=', 'a.email')->where('p.funnel', '=', self::NAME);
            })
            ->whereNull('p.id')->where('a.unsubscribed', 0)
            ->when($who === 'members', fn ($q) => $q->whereNotNull('a.userId'))
            ->when($who === 'leads', fn ($q) => $q->whereNull('a.userId'));
    }

    private static function admit($query, string $source, bool $joinNow = false, ?array $g = null): int
    {
        $g ??= Flow::live();
        $start = Flow::start($g);
        if (! $start) {
            return 0;
        }
        $n = 0;
        foreach ($query->limit(2000)->get(['a.email', 'a.userId', 'a.name', 'a.created_at']) as $r) {
            if (Audience::skip((string) $r->email)) {
                continue;
            }
            $joined = $joinNow ? self::now() : Carbon::parse((string) $r->created_at, 'Asia/Manila');
            try {
                DB::table('as_nl_funnel_people')->insert([
                    'funnel' => self::NAME, 'email' => strtolower((string) $r->email), 'userId' => $r->userId, 'name' => $r->name,
                    'joinedAt' => $joined->format('Y-m-d H:i:s'), 'source' => $source, 'status' => 'active',
                    'nodeId' => $start['id'], 'nodeAt' => $joined->format('Y-m-d H:i:s'), 'nextAt' => self::now()->format('Y-m-d H:i:s'),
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

    /** The earliest moment an email may go: in the day, and not twice in one day. */
    private static function allowedAt(?string $lastSent, Carbon $now): Carbon
    {
        $at = $now->copy();
        if ($lastSent && Carbon::parse($lastSent, 'Asia/Manila')->isSameDay($now)) {
            $at = $now->copy()->startOfDay()->addDay()->setTimeFromTimeString(self::sendTime());
        }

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

    /** "N days later at the send time" from a moment (0: at once). */
    private static function daysLater(Carbon $from, int $days): Carbon
    {
        return $days <= 0 ? $from->copy() : $from->copy()->startOfDay()->addDays($days)->setTimeFromTimeString(self::sendTime());
    }

    /** The next email of a sequence for this person (after the last one they got there), or null when done. */
    private static function nextItem(array $node, array $state): ?array
    {
        $items = array_values($node['items'] ?? []);
        $from = 0;
        if (! empty($state['lastItem'])) {
            $i = array_search($state['lastItem'], array_column($items, 'id'), true);
            if ($i !== false) {
                $from = $i + 1;
            } else {
                // The email they last got here was taken out: go on by day.
                $from = count(array_filter($items, fn ($it) => $it['day'] <= (int) ($state['lastDay'] ?? -1)));
            }
        }
        for ($k = $from; $k < count($items); $k++) {
            if ($items[$k]['active']) {
                return $items[$k];
            }
        }

        return null;
    }

    /** Is it true for this person? (the If / else and Wait until checks) */
    public static function check(object $p, array $node, ?Carbon $since = null): bool
    {
        $c = $node['check'] ?? '';
        $sends = fn () => DB::table('as_nl_funnel_sends')->where('personId', $p->id)->where('status', 'sent');
        switch ($c) {
            case 'opened_last':
            case 'clicked_last':
                $last = $sends()->orderByDesc('id')->first(['openedAt', 'clickedAt']);

                return (bool) ($last && ($c === 'opened_last' ? $last->openedAt : $last->clickedAt));
            case 'opened_any':
            case 'clicked_any':
                $col = $c === 'opened_any' ? 'openedAt' : 'clickedAt';

                return $sends()->whereNotNull($col)->when($since, fn ($q) => $q->where($col, '>=', $since->format('Y-m-d H:i:s')))->exists();
        }
        $row = DB::table('as_nl_audience')->where('email', $p->email)->first(['userId', 'cells']);
        $cells = $row ? array_values(array_filter((array) json_decode((string) $row->cells, true), 'is_string')) : [];

        return match ($c) {
            'member' => (bool) ($p->userId || ($row && $row->userId) || array_intersect($cells, Seg::MEMBER_TIERS)),
            'paid' => (bool) array_intersect($cells, [Seg::PLUS, Seg::SOLO, Seg::OWNER, Seg::PAID]),
            'plan' => (bool) array_intersect($cells, (array) ($node['plans'] ?? [])) || (in_array(Seg::NONUSERS, (array) ($node['plans'] ?? []), true) && ! ($p->userId || ($row && $row->userId))),
            default => false,
        };
    }

    /**
     * One pass (newsletter:tick, every ten minutes): take in the new subscribers, then move everyone who is due.
     *
     * @return array{status: string, enrolled?: int, sent?: int, failed?: int, finished?: int, skipped?: int}
     */
    public static function run(int $limit = 40): array
    {
        if (! self::on()) {
            return ['status' => 'off'];
        }
        $g = Flow::live();
        if (! $g['nodes']) {
            return ['status' => 'nothing published'];
        }
        $lock = Cache::lock('nl-funnel', 900);
        if (! $lock->get()) {
            return ['status' => 'busy'];
        }
        try {
            $out = ['status' => 'done', 'enrolled' => self::enroll($g), 'sent' => 0, 'failed' => 0, 'finished' => 0, 'skipped' => 0];
            $now = self::now();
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
                $r = self::advance($p, $g, $now);
                $out['sent'] += $r['sent'];
                $out['finished'] += $r['done'] ? 1 : 0;
                if ($r['failed']) {
                    $out['failed']++;
                    $streak = $r['theirs'] ? 0 : $streak + 1;
                    if ($streak >= 3) {
                        $out['status'] = 'paused: the mail service refused 3 in a row (' . mb_substr($r['error'], 0, 120) . ')';
                        break;
                    }
                } elseif ($r['sent']) {
                    $streak = 0;
                }
                if ($r['sent'] || $r['failed']) {
                    usleep(self::GAP_MS * 1000);
                }
            }

            return $out;
        } finally {
            $lock->release();
        }
    }

    /**
     * Move one person through the flow as far as they can go now: past the blocks that decide at once, up to
     * an email that is not due yet, a wait, or the end.
     *
     * @return array{sent: int, failed: bool, theirs: bool, error: string, done: bool}
     */
    private static function advance(object $p, array $g, Carbon $now): array
    {
        $res = ['sent' => 0, 'failed' => false, 'theirs' => false, 'error' => '', 'done' => false];
        $nodeId = (string) $p->nodeId;
        $at = $p->nodeAt ? Carbon::parse((string) $p->nodeAt, 'Asia/Manila') : $now->copy();
        $state = json_decode((string) $p->nodeState, true) ?: [];
        $lastSent = $p->lastSentAt;
        $nextAt = null;
        $status = 'active';
        $note = $p->note;
        $sentCount = (int) $p->sentCount;

        $go = function (string $port, array $n) use (&$nodeId, &$at, &$state, $g, $p, $now) {
            $to = Flow::next($g, $n['id'], $port);
            DB::table('as_nl_funnel_moves')->insert(['personId' => $p->id, 'fromNode' => $n['id'], 'port' => $port, 'toNode' => $to, 'at' => $now->format('Y-m-d H:i:s')]);
            $nodeId = (string) $to;
            $at = $now->copy();
            $state = [];

            return $to;
        };

        for ($hop = 0; $hop < self::HOPS; $hop++) {
            $n = $nodeId !== '' ? Flow::node($g, $nodeId) : null;
            if (! $n || $n['type'] === 'end') {
                $status = 'done';
                $res['done'] = true;
                break;
            }
            switch ($n['type']) {
                case 'start':
                    $go('out', $n);

                    continue 2;
                case 'condition':
                    $go(self::check($p, $n) ? 'yes' : 'no', $n);

                    continue 2;
                case 'wait':
                    $until = $n['unit'] === 'hours' ? $at->copy()->addHours((int) $n['amount']) : self::daysLater($at, (int) $n['amount']);
                    if ($now->lt($until)) {
                        $nextAt = $until;
                        break 2;
                    }
                    $go('out', $n);

                    continue 2;
                case 'goal':
                    if (self::check($p, $n, $at)) {
                        $go('yes', $n);

                        continue 2;
                    }
                    $deadline = self::daysLater($at, (int) $n['days']);
                    if ($now->gte($deadline)) {
                        $go('no', $n);

                        continue 2;
                    }
                    // Looked at again every half hour (a click shows up within the half hour).
                    $nextAt = $deadline->min($now->copy()->addMinutes(30));
                    break 2;
                case 'email':
                case 'sequence':
                    $item = null;
                    if ($n['type'] === 'sequence') {
                        $item = self::nextItem($n, $state);
                        if (! $item) {
                            $go('out', $n);

                            continue 2;
                        }
                        $state['start'] ??= $at->format('Y-m-d H:i:s');
                        $due = self::daysLater(Carbon::parse($state['start'], 'Asia/Manila'), (int) $item['day'])->max(self::allowedAt($lastSent, $now));
                        $due = self::inHours($due);
                    } else {
                        $due = self::allowedAt($lastSent, $now);
                    }
                    if ($due->gt($now->copy()->addMinute())) {
                        $nextAt = $due;
                        break 2;
                    }
                    $emailId = $item ? (int) $item['emailId'] : (int) $n['emailId'];
                    $withNews = $item ? (bool) $item['withNews'] : (bool) $n['withNews'];
                    $r = self::sendOne($p, $emailId, $withNews, $n['id'], $item['id'] ?? null);
                    if ($r['skip']) {
                        // Its email was removed from the library: on to the next.
                        if ($item) {
                            $state['lastItem'] = $item['id'];
                            $state['lastDay'] = (int) $item['day'];

                            continue 2;
                        }
                        $go('out', $n);

                        continue 2;
                    }
                    if (! $r['ok']) {
                        $res['failed'] = true;
                        $res['error'] = $r['error'];
                        // A refused address stops that person after three tries; the service being down stops nobody.
                        $res['theirs'] = (bool) preg_match('~validation|invalid|not a valid|recipient|bounc|suppress|blocked~i', $r['error']);
                        $fails = DB::table('as_nl_funnel_sends')->where('personId', $p->id)->where('nodeId', $n['id'])
                            ->where('itemId', $item['id'] ?? null)->where('status', 'failed')->count();
                        if ($res['theirs'] && $fails >= 3) {
                            $status = 'stopped';
                            $note = mb_substr('Stopped: the mail service refused this address 3 times (' . $r['error'] . ')', 0, 300);
                        } else {
                            $nextAt = self::inHours($now->copy()->addHour());
                            $note = mb_substr('Will try again: ' . $r['error'], 0, 300);
                        }
                        break 2;
                    }
                    $res['sent']++;
                    $sentCount++;
                    $lastSent = $now->format('Y-m-d H:i:s');
                    $note = null;
                    if ($item) {
                        $state['lastItem'] = $item['id'];
                        $state['lastDay'] = (int) $item['day'];

                        continue 2;
                    }
                    $go('out', $n);

                    continue 2;
            }
        }

        DB::table('as_nl_funnel_people')->where('id', $p->id)->update([
            'nodeId' => $nodeId !== '' ? $nodeId : null, 'nodeAt' => $at->format('Y-m-d H:i:s'), 'nodeState' => $state ? json_encode($state) : null,
            'status' => $status, 'nextAt' => $status === 'active' ? ($nextAt ?? $now->copy()->addMinutes(10))->format('Y-m-d H:i:s') : null,
            'lastSentAt' => $lastSent, 'sentCount' => $sentCount, 'note' => $note, 'updated_at' => now(),
        ]);

        return $res;
    }

    /**
     * One person's email, by itself through Resend.
     *
     * @return array{ok: bool, skip: bool, error: string, sendId: int|null}
     */
    public static function sendOne(object $p, int $emailId, bool $withNews, ?string $nodeId = null, ?string $itemId = null): array
    {
        $e = AsNlEmail::active()->find($emailId);
        if (! $e || $e->kind !== 'builder') {
            return ['ok' => false, 'skip' => true, 'error' => 'Its email was removed from the library.', 'sendId' => null];
        }
        $token = Tracker::token();
        $sample = self::sample($p);
        $built = self::build($e, $withNews, $sample, $token, 'personal', 'funnel-' . ($nodeId ?? 'x'));
        $subject = mb_substr(MergeTags::fillText(trim((string) $e->subject) ?: $e->title, $sample), 0, 250);
        $id = DB::table('as_nl_funnel_sends')->insertGetId([
            'personId' => $p->id, 'stepId' => 0, 'emailId' => $e->id, 'nodeId' => $nodeId, 'itemId' => $itemId, 'email' => $p->email, 'token' => $token,
            'subject' => $subject, 'status' => 'sending', 'links' => json_encode($built['links'], JSON_UNESCAPED_SLASHES),
            'newsPageId' => $built['newsPageId'], 'created_at' => now(), 'updated_at' => now(),
        ]);
        $mailer = app(ResendMailer::class);
        $rid = $mailer->send((string) $p->email, (string) ($p->name ?? ''), $subject, $built['html'], [
            'from' => NlSettings::fromName() . ' <' . NlSettings::fromEmail() . '>',
            'replyTo' => NlSettings::fromEmail(),
            'headers' => ['List-Unsubscribe' => '<' . Tracker::unsubUrl($token) . '>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'],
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
     * The whole email for one person: the email, the news card, their footer links, counted links.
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

    /** An email as the preview shows it, with or without the news card. */
    public static function preview(int $emailId, bool $withNews = true): string
    {
        $e = AsNlEmail::active()->find($emailId);
        if (! $e) {
            throw new \RuntimeException('That email is not in the library any more.');
        }

        return self::build($e, $withNews, ['NAME' => 'Juan', 'GREET' => 'Juan', 'EMAIL' => 'juan@example.com'], 'preview', 'preview')['html'];
    }

    /** A test to one address, exactly as a person would get it (kept out of the charts). */
    public static function test(int $emailId, bool $withNews, string $to, string $first): void
    {
        $e = AsNlEmail::active()->find($emailId);
        if (! $e) {
            throw new \RuntimeException('That email is not in the library any more.');
        }
        $token = Tracker::token();
        $sample = ['NAME' => $first, 'GREET' => $first ?: MergeTags::GREET_FALLBACK, 'EMAIL' => $to];
        $built = self::build($e, $withNews, $sample, $token, 'personal', 'funnel-test');
        $subject = '[Test] ' . MergeTags::fillText(trim((string) $e->subject) ?: $e->title, $sample);
        DB::table('as_nl_funnel_sends')->insert([
            'personId' => 0, 'stepId' => 0, 'emailId' => $e->id, 'email' => $to, 'token' => $token, 'subject' => mb_substr($subject, 0, 250),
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
        return Schema::hasTable('as_nl_funnel_sends') && preg_match('~^[A-Za-z0-9]{32}$~', $token) ? DB::table('as_nl_funnel_sends')->where('token', $token)->first() : null;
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
            // Someone waiting for a click moves on at the next pass, not in half an hour.
            DB::table('as_nl_funnel_people')->where('id', $s->personId)->where('status', 'active')->update(['nextAt' => now()]);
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
        $p = $s->personId ? DB::table('as_nl_funnel_people')->find($s->personId) : null;
        $sample = $p ? self::sample($p) : ['NAME' => '', 'GREET' => MergeTags::GREET_FALLBACK, 'EMAIL' => (string) $s->email];

        return self::build($e, (bool) $s->newsPageId, $sample, $token, 'test')['html'];
    }

    /* ================================================================ charts */

    /** The numbers on the blocks and the arrows of the live flow. */
    public static function flowStats(): array
    {
        $here = DB::table('as_nl_funnel_people')->where('status', 'active')->whereNotNull('nodeId')->groupBy('nodeId')
            ->selectRaw('nodeId, count(*) n')->pluck('n', 'nodeId');
        $byNode = DB::table('as_nl_funnel_sends')->whereNotNull('nodeId')->where('status', '!=', 'test')->groupBy('nodeId')
            ->selectRaw("nodeId, sum(status = 'sent') as sent, sum(status = 'failed') as failed, sum(openedAt is not null) as opened, sum(clickedAt is not null) as clicked, sum(unsubscribedAt is not null) as unsub")
            ->get()->keyBy('nodeId');
        $byItem = DB::table('as_nl_funnel_sends')->whereNotNull('itemId')->where('status', '!=', 'test')->groupBy('itemId')
            ->selectRaw("itemId, sum(status = 'sent') as sent, sum(openedAt is not null) as opened, sum(clickedAt is not null) as clicked")
            ->get()->keyBy('itemId');
        $edges = DB::table('as_nl_funnel_moves')->groupBy('fromNode', 'port')->selectRaw('fromNode, port, count(*) n')->get();
        $nodes = [];
        foreach ($byNode as $id => $r) {
            $nodes[$id] = ['sent' => (int) $r->sent, 'failed' => (int) $r->failed, 'opened' => (int) $r->opened, 'clicked' => (int) $r->clicked, 'unsub' => (int) $r->unsub];
        }
        foreach ($here as $id => $n) {
            $nodes[$id] = ($nodes[$id] ?? []) + ['here' => (int) $n];
        }

        return [
            'nodes' => $nodes,
            'items' => $byItem->map(fn ($r) => ['sent' => (int) $r->sent, 'opened' => (int) $r->opened, 'clicked' => (int) $r->clicked])->all(),
            'edges' => $edges->mapWithKeys(fn ($r) => [$r->fromNode . ':' . $r->port => (int) $r->n])->all(),
        ];
    }

    public static function dashboard(): array
    {
        $row = Flow::row();
        $draft = Flow::draft();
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
        $count = fn ($w) => (int) $w(DB::table('as_nl_funnel_people')->where('funnel', self::NAME))->count();
        $sent = (int) ($tot->sent ?? 0);
        // The library's words for every email the draft uses, for the blocks' labels.
        $ids = [];
        foreach ($draft['nodes'] as $n) {
            if ($n['type'] === 'email' && $n['emailId']) {
                $ids[] = $n['emailId'];
            }
            foreach ($n['items'] ?? [] as $it) {
                $ids[] = $it['emailId'];
            }
        }
        $emails = $ids ? DB::table('as_nl_emails')->whereIn('id', array_unique($ids))->get(['id', 'title', 'subject', 'deleteStatus', 'status'])
            ->mapWithKeys(fn ($e) => [$e->id => ['title' => $e->title, 'subject' => $e->subject, 'gone' => ! (int) $e->deleteStatus]])->all() : [];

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
            'flow' => [
                'draft' => $draft,
                'version' => (int) ($row->version ?? 0),
                'publishedAt' => $row && $row->publishedAt ? substr((string) $row->publishedAt, 0, 16) : null,
                'publishedBy' => $row->publishedBy ?? null,
                'dirty' => Flow::dirty(),
                'problems' => Flow::problems($draft),
                'stats' => self::flowStats(),
                'emails' => $emails,
                'checks' => Flow::CHECKS,
                'goals' => Flow::GOALS,
            ],
            'series' => array_values($series),
            'stages' => [
                ['label' => 'In the funnel', 'n' => $enrolled],
                ['label' => 'Got the first email', 'n' => $count(fn ($q) => $q->where('sentCount', '>', 0))],
                ['label' => 'Opened at least one', 'n' => $count(fn ($q) => $q->where('openCount', '>', 0))],
                ['label' => 'Clicked at least one', 'n' => $count(fn ($q) => $q->where('clickCount', '>', 0))],
                ['label' => 'Opened 5 or more', 'n' => $count(fn ($q) => $q->where('openCount', '>=', 5))],
                ['label' => 'Finished the flow', 'n' => (int) ($people['done'] ?? 0)],
            ],
            'activity' => self::activity(24),
            'news' => NewsGlimpse::latest(),
        ];
    }

    /** The latest things that happened: sent, opened, clicked, left. */
    public static function activity(int $limit = 24): array
    {
        $sends = DB::table('as_nl_funnel_sends')->where('status', '!=', 'test')
            ->where(fn ($q) => $q->whereNotNull('sentAt')->orWhereNotNull('openedAt')->orWhere('status', 'failed'))
            ->orderByDesc('updated_at')->limit($limit * 2)
            ->get(['id', 'personId', 'email', 'subject', 'status', 'nodeId', 'sentAt', 'openedAt', 'clickedAt', 'unsubscribedAt', 'updated_at']);
        $who = DB::table('as_nl_funnel_people')->whereIn('id', $sends->pluck('personId')->unique()->all())->pluck('name', 'id');
        $ev = [];
        foreach ($sends as $s) {
            $base = ['person' => (string) ($who[$s->personId] ?? '') ?: $s->email, 'personId' => $s->personId, 'email' => $s->email, 'subject' => $s->subject, 'nodeId' => $s->nodeId];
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

    /** A block's words for lists ("Week 1", "Wait 3 days", the email's title). */
    private static function nodeWords(array $g, ?string $id): string
    {
        $n = $id ? Flow::node($g, $id) : null;
        if (! $n) {
            return '';
        }
        if (! empty($n['title'])) {
            return $n['title'];
        }

        return match ($n['type']) {
            'start' => 'Start',
            'end' => 'End',
            'wait' => 'Wait ' . $n['amount'] . ' ' . ($n['unit'] === 'hours' ? 'hours' : 'days'),
            'condition' => 'If: ' . (Flow::CHECKS[$n['check']] ?? ''),
            'goal' => 'Until: ' . (Flow::GOALS[$n['check']] ?? ''),
            'email' => (string) (DB::table('as_nl_emails')->where('id', $n['emailId'])->value('title') ?: 'Email'),
            default => ucfirst($n['type']),
        };
    }

    public static function people(string $q = '', string $status = '', string $nodeId = '', int $page = 1): array
    {
        $g = Flow::live();
        $query = DB::table('as_nl_funnel_people')->where('funnel', self::NAME)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('email', 'like', '%' . $q . '%')->orWhere('name', 'like', '%' . $q . '%')))
            ->when(in_array($status, ['active', 'done', 'unsubscribed', 'stopped'], true), fn ($w) => $w->where('status', $status))
            ->when($nodeId !== '', fn ($w) => $w->where('nodeId', $nodeId)->where('status', 'active'));
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('joinedAt')->offset(max(0, $page - 1) * 50)->limit(50)->get();
        $words = [];

        return [
            'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50),
            'rows' => $rows->map(function ($p) use ($g, &$words) {
                $words[$p->nodeId] ??= self::nodeWords($g, $p->nodeId);

                return [
                    'id' => $p->id, 'name' => $p->name, 'email' => $p->email, 'member' => (bool) $p->userId, 'source' => $p->source,
                    'joinedAt' => substr((string) $p->joinedAt, 0, 16), 'status' => $p->status,
                    'daysIn' => (int) Carbon::parse((string) $p->joinedAt, 'Asia/Manila')->startOfDay()->diffInDays(self::now()->startOfDay()),
                    'nodeId' => $p->nodeId, 'where' => $words[$p->nodeId], 'nextAt' => $p->nextAt ? substr((string) $p->nextAt, 0, 16) : null,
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
        $g = Flow::live();
        $sends = DB::table('as_nl_funnel_sends')->where('personId', $id)->orderBy('id')
            ->get(['id', 'subject', 'status', 'error', 'nodeId', 'sentAt', 'openedAt', 'opens', 'clickedAt', 'clicks', 'unsubscribedAt', 'created_at']);
        $clicks = DB::table('as_nl_funnel_clicks')->whereIn('sendId', $sends->pluck('id'))->orderBy('at')->get(['sendId', 'url', 'at'])->groupBy('sendId');
        $moves = DB::table('as_nl_funnel_moves')->where('personId', $id)->whereIn('port', ['yes', 'no'])->orderBy('id')->get(['fromNode', 'port', 'at']);
        $words = fn ($nid) => self::nodeWords($g, $nid);
        $events = [];
        foreach ($sends as $s) {
            $events[] = ['kind' => 'email', 'at' => (string) ($s->sentAt ?: $s->created_at), 'block' => $words($s->nodeId), 'subject' => $s->subject, 'status' => $s->status, 'error' => $s->error,
                'sentAt' => $s->sentAt ? substr((string) $s->sentAt, 0, 16) : null, 'openedAt' => $s->openedAt ? substr((string) $s->openedAt, 0, 16) : null,
                'opens' => (int) $s->opens, 'clickedAt' => $s->clickedAt ? substr((string) $s->clickedAt, 0, 16) : null, 'clicks' => (int) $s->clicks,
                'unsubscribedAt' => $s->unsubscribedAt, 'links' => ($clicks[$s->id] ?? collect())->map(fn ($c) => ['url' => $c->url, 'at' => substr((string) $c->at, 0, 16)])->values()];
        }
        foreach ($moves as $m) {
            $events[] = ['kind' => 'branch', 'at' => (string) $m->at, 'block' => $words($m->fromNode), 'port' => $m->port];
        }
        usort($events, fn ($a, $b) => strcmp($a['at'], $b['at']));

        return [
            'person' => ['id' => $p->id, 'name' => $p->name, 'email' => $p->email, 'member' => (bool) $p->userId, 'joinedAt' => substr((string) $p->joinedAt, 0, 16),
                'status' => $p->status, 'source' => $p->source, 'sent' => (int) $p->sentCount, 'opened' => (int) $p->openCount, 'clicked' => (int) $p->clickCount, 'note' => $p->note,
                'nodeId' => $p->nodeId, 'where' => $words($p->nodeId), 'nextAt' => $p->nextAt ? substr((string) $p->nextAt, 0, 16) : null],
            'events' => $events,
        ];
    }

    /** Who is standing on a block now, and who got its emails (for the block's panel). */
    public static function nodePeople(string $nodeId, string $filter = '', string $itemId = ''): array
    {
        $q = DB::table('as_nl_funnel_sends as s')->leftJoin('as_nl_funnel_people as p', 'p.id', '=', 's.personId')
            ->where('s.nodeId', $nodeId)->where('s.status', '!=', 'test')
            ->when($itemId !== '', fn ($w) => $w->where('s.itemId', $itemId))
            ->when($filter === 'opened', fn ($w) => $w->whereNotNull('s.openedAt'))
            ->when($filter === 'clicked', fn ($w) => $w->whereNotNull('s.clickedAt'))
            ->when($filter === 'unopened', fn ($w) => $w->where('s.status', 'sent')->whereNull('s.openedAt'))
            ->when($filter === 'failed', fn ($w) => $w->where('s.status', 'failed'));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('s.id')->limit(200)->get(['s.personId', 's.email', 'p.name', 's.subject', 's.status', 's.error', 's.sentAt', 's.openedAt', 's.opens', 's.clickedAt', 's.clicks', 's.unsubscribedAt']);
        $here = DB::table('as_nl_funnel_people')->where('status', 'active')->where('nodeId', $nodeId)->orderBy('nextAt')->limit(100)->get(['id', 'name', 'email', 'nextAt', 'nodeAt']);

        return [
            'total' => $total,
            'rows' => $rows->map(fn ($r) => ['personId' => $r->personId, 'name' => $r->name, 'email' => $r->email, 'subject' => $r->subject, 'status' => $r->status, 'error' => $r->error,
                'sentAt' => $r->sentAt ? substr((string) $r->sentAt, 0, 16) : null, 'openedAt' => $r->openedAt ? substr((string) $r->openedAt, 0, 16) : null, 'opens' => (int) $r->opens,
                'clickedAt' => $r->clickedAt ? substr((string) $r->clickedAt, 0, 16) : null, 'clicks' => (int) $r->clicks, 'left' => (bool) $r->unsubscribedAt])->values(),
            'here' => $here->map(fn ($w) => ['personId' => $w->id, 'name' => $w->name, 'email' => $w->email, 'since' => substr((string) $w->nodeAt, 0, 16), 'next' => $w->nextAt ? substr((string) $w->nextAt, 0, 16) : null])->values(),
        ];
    }
}
