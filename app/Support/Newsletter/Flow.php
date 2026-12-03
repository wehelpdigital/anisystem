<?php

namespace App\Support\Newsletter;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * THE FUNNEL'S DRAWING (2026-12-03, the owner: "like keap or infusion where you
 * can create drag drop with arrows and connect them").
 *
 * A flow is blocks and arrows, kept as JSON in as_nl_flows: a draft the screen
 * edits (saved as you go) and the live copy people walk, which only changes when
 * the draft is published. The blocks:
 *
 *   start      where every new subscriber enters (who: everyone, members, visitors)
 *   email      one email of the library, sent when a person reaches it
 *   sequence   several emails, each on its day after the person enters the block
 *   wait       N days later at the send time, or N hours
 *   condition  if / else: opened or clicked, has an account, is on a plan
 *   goal       wait until something happens (a click, an account, a paid plan),
 *              for up to N days: "yes" when it happened, "no" when time ran out
 *   end        they leave the funnel
 *
 * An arrow goes from a block's way out (out, or yes / no) to another block; a
 * way out with no arrow ends the funnel for whoever takes it.
 */
final class Flow
{
    public const FUNNEL = 'general';

    public const TYPES = ['start', 'email', 'sequence', 'wait', 'condition', 'goal', 'end'];

    /** The checks an if / else asks. */
    public const CHECKS = [
        'opened_last' => 'Opened the last email',
        'clicked_last' => 'Clicked a link in the last email',
        'opened_any' => 'Opened any funnel email',
        'clicked_any' => 'Clicked any funnel link',
        'member' => 'Has an anee.io account',
        'paid' => 'Is on a paid plan',
        'plan' => 'Is on one of these plans',
    ];

    /** What a "wait until" waits for. */
    public const GOALS = [
        'clicked_any' => 'Clicks a link in a funnel email',
        'opened_any' => 'Opens a funnel email',
        'member' => 'Makes an anee.io account',
        'paid' => 'Goes on a paid plan',
        'plan' => 'Goes on one of these plans',
    ];

    public const PLANS = ['nonusers', 'free', 'libreplus', 'solo', 'owner'];

    /** The stages the archive's step list is cut into (first day, last day, name). */
    private const STAGES = [
        [0, 6, 'Week 1'], [7, 29, 'Weeks 2 to 4'], [30, 59, 'Month 2'], [60, 89, 'Month 3'],
        [90, 179, 'Months 4 to 6'], [180, 269, 'Months 7 to 9'], [270, 99999, 'Months 10 to 12'],
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('as_nl_flows');
    }

    public static function row(): ?object
    {
        return self::ready() ? DB::table('as_nl_flows')->where('funnel', self::FUNNEL)->first() : null;
    }

    /** The graph people walk (empty when never published). */
    public static function live(): array
    {
        $r = self::row();

        return $r && $r->live ? self::clean(json_decode((string) $r->live, true) ?: []) : ['nodes' => [], 'edges' => []];
    }

    public static function draft(): array
    {
        $r = self::row();
        $g = $r ? json_decode((string) ($r->draft ?: $r->live), true) : null;

        return self::clean(is_array($g) ? $g : self::blank());
    }

    public static function blank(): array
    {
        return ['nodes' => [['id' => 'start', 'type' => 'start', 'x' => 60, 'y' => 200, 'who' => 'everyone']], 'edges' => []];
    }

    /* ============================================================ the rules */

    /** A clean graph from whatever the screen sent. */
    public static function clean(array $g): array
    {
        $nodes = [];
        $ids = [];
        foreach (array_slice((array) ($g['nodes'] ?? []), 0, 300) as $n) {
            if (! is_array($n) || ! in_array($n['type'] ?? '', self::TYPES, true)) {
                continue;
            }
            $id = preg_match('~^[A-Za-z0-9_-]{1,40}$~', (string) ($n['id'] ?? '')) ? (string) $n['id'] : 'n' . Str::lower(Str::random(8));
            if (isset($ids[$id])) {
                continue;
            }
            $o = ['id' => $id, 'type' => $n['type'], 'x' => max(-50000, min(50000, (int) ($n['x'] ?? 0))), 'y' => max(-50000, min(50000, (int) ($n['y'] ?? 0)))];
            $title = mb_substr(trim(strip_tags((string) ($n['title'] ?? ''))), 0, 80);
            if ($title !== '') {
                $o['title'] = $title;
            }
            switch ($n['type']) {
                case 'start':
                    $o['who'] = in_array($n['who'] ?? '', ['everyone', 'members', 'leads'], true) ? $n['who'] : 'everyone';
                    break;
                case 'email':
                    $o['emailId'] = max(0, (int) ($n['emailId'] ?? 0));
                    $o['withNews'] = (bool) ($n['withNews'] ?? true);
                    break;
                case 'sequence':
                    $items = [];
                    $seen = [];
                    foreach (array_slice((array) ($n['items'] ?? []), 0, 400) as $it) {
                        if (! is_array($it) || (int) ($it['emailId'] ?? 0) <= 0) {
                            continue;
                        }
                        $iid = preg_match('~^[A-Za-z0-9_-]{1,40}$~', (string) ($it['id'] ?? '')) ? (string) $it['id'] : 'i' . Str::lower(Str::random(8));
                        if (isset($seen[$iid])) {
                            $iid = 'i' . Str::lower(Str::random(8));
                        }
                        $seen[$iid] = 1;
                        $items[] = ['id' => $iid, 'emailId' => (int) $it['emailId'], 'day' => max(0, min(3650, (int) ($it['day'] ?? 0))),
                            'withNews' => (bool) ($it['withNews'] ?? true), 'active' => (bool) ($it['active'] ?? true)];
                    }
                    // In day order; emails on the same day keep the order they were given.
                    $k = 0;
                    foreach ($items as &$it) {
                        $it['_k'] = $k++;
                    }
                    unset($it);
                    usort($items, fn ($a, $b) => [$a['day'], $a['_k']] <=> [$b['day'], $b['_k']]);
                    $o['items'] = array_map(fn ($it) => array_diff_key($it, ['_k' => 1]), $items);
                    break;
                case 'wait':
                    $o['unit'] = ($n['unit'] ?? '') === 'hours' ? 'hours' : 'days';
                    $o['amount'] = max(0, min($o['unit'] === 'hours' ? 720 : 365, (int) ($n['amount'] ?? 1)));
                    break;
                case 'condition':
                    $o['check'] = isset(self::CHECKS[$n['check'] ?? '']) ? $n['check'] : 'opened_last';
                    $o['plans'] = array_values(array_intersect(self::PLANS, (array) ($n['plans'] ?? [])));
                    break;
                case 'goal':
                    $o['check'] = isset(self::GOALS[$n['check'] ?? '']) ? $n['check'] : 'clicked_any';
                    $o['plans'] = array_values(array_intersect(self::PLANS, (array) ($n['plans'] ?? [])));
                    $o['days'] = max(1, min(365, (int) ($n['days'] ?? 7)));
                    break;
            }
            $ids[$id] = $n['type'];
            $nodes[] = $o;
        }
        // Exactly one start: the first one kept, or a new one.
        $starts = array_keys(array_filter($ids, fn ($t) => $t === 'start'));
        if (! $starts) {
            array_unshift($nodes, ['id' => 'start', 'type' => 'start', 'x' => 60, 'y' => 200, 'who' => 'everyone']);
            $ids = ['start' => 'start'] + $ids;
        } elseif (count($starts) > 1) {
            $drop = array_flip(array_slice($starts, 1));
            $nodes = array_values(array_filter($nodes, fn ($n) => ! isset($drop[$n['id']])));
            $ids = array_diff_key($ids, $drop);
        }
        $edges = [];
        foreach (array_slice((array) ($g['edges'] ?? []), 0, 600) as $e) {
            $from = (string) ($e['from'] ?? '');
            $to = (string) ($e['to'] ?? '');
            $port = (string) ($e['port'] ?? 'out');
            if (! isset($ids[$from], $ids[$to]) || $from === $to || $ids[$to] === 'start' || ! in_array($port, self::ports($ids[$from]), true)) {
                continue;
            }
            // One arrow per way out: the last one drawn wins.
            $edges[$from . ':' . $port] = ['id' => preg_match('~^[A-Za-z0-9_-]{1,40}$~', (string) ($e['id'] ?? '')) ? (string) $e['id'] : 'e' . Str::lower(Str::random(8)),
                'from' => $from, 'port' => $port, 'to' => $to];
        }

        return ['nodes' => array_values($nodes), 'edges' => array_values($edges)];
    }

    /** @return list<string> a block's ways out */
    public static function ports(string $type): array
    {
        return match ($type) {
            'condition', 'goal' => ['yes', 'no'],
            'end' => [],
            default => ['out'],
        };
    }

    public static function node(array $g, string $id): ?array
    {
        foreach ($g['nodes'] as $n) {
            if ($n['id'] === $id) {
                return $n;
            }
        }

        return null;
    }

    public static function start(array $g): ?array
    {
        foreach ($g['nodes'] as $n) {
            if ($n['type'] === 'start') {
                return $n;
            }
        }

        return null;
    }

    public static function next(array $g, string $from, string $port = 'out'): ?string
    {
        foreach ($g['edges'] as $e) {
            if ($e['from'] === $from && $e['port'] === $port) {
                return $e['to'];
            }
        }

        return null;
    }

    /**
     * What is wrong with a graph: blocking problems stop a publish, warnings only say so.
     *
     * @return array{blocking: list<string>, warnings: list<string>}
     */
    public static function problems(array $g): array
    {
        $blocking = [];
        $warnings = [];
        $start = self::start($g);
        $names = fn ($n) => ($n['title'] ?? null) ?: ucfirst($n['type'] === 'goal' ? 'wait until' : $n['type']);
        if ($start && ! self::next($g, $start['id'])) {
            $blocking[] = 'The Start block has no arrow: draw one to the first block people go to.';
        }
        $emails = [];
        foreach ($g['nodes'] as $n) {
            if ($n['type'] === 'email') {
                if ($n['emailId'] <= 0) {
                    $blocking[] = 'An Email block has no email picked.';
                } else {
                    $emails[] = $n['emailId'];
                }
            }
            if ($n['type'] === 'sequence') {
                if (! array_filter($n['items'], fn ($i) => $i['active'])) {
                    $warnings[] = '"' . $names($n) . '" has no email switched on: people pass straight through it.';
                }
                foreach ($n['items'] as $i) {
                    $emails[] = $i['emailId'];
                }
            }
            if (in_array($n['type'], ['condition', 'goal'], true) && $n['check'] === 'plan' && ! $n['plans']) {
                $blocking[] = 'A "' . $names($n) . '" block asks about plans but none is ticked.';
            }
        }
        $emails = array_values(array_unique($emails));
        if ($emails) {
            $alive = DB::table('as_nl_emails')->whereIn('id', $emails)->where('deleteStatus', 1)->pluck('id')->all();
            $gone = array_diff($emails, $alive);
            if ($gone) {
                $warnings[] = count($gone) . (count($gone) === 1 ? ' email used here was' : ' emails used here were') . ' removed from the library; those are skipped.';
            }
        }
        // Reachable from the start.
        $seen = [];
        $todo = $start ? [$start['id']] : [];
        while ($todo) {
            $id = array_pop($todo);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = 1;
            foreach ($g['edges'] as $e) {
                if ($e['from'] === $id) {
                    $todo[] = $e['to'];
                }
            }
        }
        $lost = array_filter($g['nodes'], fn ($n) => ! isset($seen[$n['id']]));
        if ($lost) {
            $warnings[] = count($lost) . (count($lost) === 1 ? ' block is' : ' blocks are') . ' not connected to the Start, so nobody reaches ' . (count($lost) === 1 ? 'it' : 'them') . '.';
        }
        // Ways out with no arrow end the funnel.
        $open = 0;
        foreach ($g['nodes'] as $n) {
            foreach (self::ports($n['type']) as $p) {
                if (isset($seen[$n['id']]) && ! self::next($g, $n['id'], $p)) {
                    $open++;
                }
            }
        }
        if ($open) {
            $warnings[] = $open . ($open === 1 ? ' way out has' : ' ways out have') . ' no arrow: people who take ' . ($open === 1 ? 'it' : 'them') . ' leave the funnel there.';
        }
        // A loop of if / else blocks only would spin forever.
        $instant = [];
        foreach ($g['nodes'] as $n) {
            if (in_array($n['type'], ['condition', 'start'], true)) {
                $instant[$n['id']] = 1;
            }
        }
        foreach (array_keys($instant) as $s) {
            $stack = [[$s, [$s => 1]]];
            while ($stack) {
                [$id, $path] = array_pop($stack);
                foreach ($g['edges'] as $e) {
                    if ($e['from'] !== $id || ! isset($instant[$e['to']])) {
                        continue;
                    }
                    if ($e['to'] === $s) {
                        $blocking[] = 'Some If / else blocks point back at each other in a loop with no wait or email between: add a Wait in the loop.';
                        break 3;
                    }
                    if (! isset($path[$e['to']]) && count($path) < 40) {
                        $stack[] = [$e['to'], $path + [$e['to'] => 1]];
                    }
                }
            }
        }

        return ['blocking' => array_values(array_unique($blocking)), 'warnings' => array_values(array_unique($warnings))];
    }

    /* ============================================================ saving */

    /** @return array{draft: array, problems: array, dirty: bool} */
    public static function saveDraft(array $g, string $who): array
    {
        $g = self::clean($g);
        $json = json_encode($g, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $row = self::row();
        if ($row) {
            DB::table('as_nl_flows')->where('id', $row->id)->update(['draft' => $json, 'updatedBy' => $who, 'updated_at' => now()]);
        } else {
            DB::table('as_nl_flows')->insert(['funnel' => self::FUNNEL, 'draft' => $json, 'version' => 0, 'updatedBy' => $who, 'created_at' => now(), 'updated_at' => now()]);
        }

        return ['draft' => $g, 'problems' => self::problems($g), 'dirty' => self::dirty()];
    }

    public static function dirty(): bool
    {
        $r = self::row();
        if (! $r) {
            return false;
        }

        return json_encode(self::clean(json_decode((string) $r->draft, true) ?: [])) !== json_encode(self::clean(json_decode((string) $r->live, true) ?: []));
    }

    /**
     * The draft goes live. Anyone standing on a block the new flow no longer has follows the old arrows on
     * to the first block that is still there (or leaves the funnel).
     *
     * @return array{version: int, moved: int, finished: int}
     */
    public static function publish(string $who): array
    {
        $row = self::row();
        if (! $row) {
            throw new \RuntimeException('There is nothing to publish yet.');
        }
        $new = self::clean(json_decode((string) $row->draft, true) ?: []);
        $p = self::problems($new);
        if ($p['blocking']) {
            throw new \RuntimeException('Fix this first: ' . $p['blocking'][0]);
        }
        $old = $row->live ? self::clean(json_decode((string) $row->live, true) ?: []) : ['nodes' => [], 'edges' => []];
        $has = array_flip(array_column($new['nodes'], 'id'));
        $moved = 0;
        $finished = 0;
        DB::transaction(function () use ($row, $new, $old, $has, $who, &$moved, &$finished) {
            DB::table('as_nl_flows')->where('id', $row->id)->update([
                'live' => json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'version' => (int) $row->version + 1,
                'publishedAt' => now(), 'publishedBy' => $who, 'updated_at' => now(),
            ]);
            if (! Schema::hasColumn('as_nl_funnel_people', 'nodeId')) {
                return;
            }
            $stranded = DB::table('as_nl_funnel_people')->where('status', 'active')->whereNotNull('nodeId')
                ->whereNotIn('nodeId', array_keys($has))->get(['id', 'nodeId']);
            foreach ($stranded as $person) {
                $to = null;
                $at = (string) $person->nodeId;
                for ($i = 0; $i < 40 && $at !== ''; $i++) {
                    $n = self::node($old, $at);
                    $nx = $n ? (self::next($old, $at, 'out') ?? self::next($old, $at, 'no') ?? self::next($old, $at, 'yes')) : null;
                    if ($nx === null) {
                        break;
                    }
                    if (isset($has[$nx])) {
                        $to = $nx;
                        break;
                    }
                    $at = $nx;
                }
                $to ? $moved++ : $finished++;
                DB::table('as_nl_funnel_people')->where('id', $person->id)->update($to
                    ? ['nodeId' => $to, 'nodeState' => null, 'nodeAt' => now(), 'nextAt' => now(), 'updated_at' => now()]
                    : ['status' => 'done', 'nodeId' => null, 'nextAt' => null, 'note' => 'The block they were on was removed', 'updated_at' => now()]);
            }
            // People waiting on a block that changed have their time worked out again.
            // (The engine works each due time out again from where they stand, so "now" is always safe.)
            DB::table('as_nl_funnel_people')->where('status', 'active')->update(['nextAt' => now()]);
            // Finished people go on when blocks were added after the place they ended.
            DB::table('as_nl_funnel_people')->where('status', 'done')->whereNotNull('nodeId')->whereIn('nodeId', array_keys($has))
                ->update(['status' => 'active', 'nextAt' => now(), 'updated_at' => now()]);
        });

        return ['version' => (int) $row->version + 1, 'moved' => $moved, 'finished' => $finished];
    }

    public static function discard(): array
    {
        $row = self::row();
        if ($row && $row->live) {
            DB::table('as_nl_flows')->where('id', $row->id)->update(['draft' => $row->live, 'updated_at' => now()]);
        }

        return self::draft();
    }

    /* ======================================================= the first flow */

    /**
     * The step list as a flow: Start, then one sequence per stage with each email on its day counted from
     * when the person enters that sequence (which is the day of the previous sequence's last email), then End.
     */
    public static function fromSteps(): array
    {
        $steps = Schema::hasTable('as_nl_funnel_steps')
            ? DB::table('as_nl_funnel_steps')->where('funnel', 'general')->where('deleteStatus', 1)->orderBy('day')->orderBy('position')->orderBy('id')->get()
            : collect();
        $nodes = [['id' => 'start', 'type' => 'start', 'x' => 40, 'y' => 240, 'who' => 'everyone']];
        $edges = [];
        $prev = 'start';
        $prevLast = 0;
        $x = 330;
        $row = 0;
        foreach (self::STAGES as $k => [$a, $b, $name]) {
            $in = $steps->filter(fn ($s) => (int) $s->day >= $a && (int) $s->day <= $b)->values();
            if ($in->isEmpty()) {
                continue;
            }
            $id = 'seq' . ($k + 1);
            $items = $in->map(fn ($s) => ['id' => 'i' . $s->id, 'emailId' => (int) $s->emailId, 'day' => (int) $s->day - $prevLast,
                'withNews' => (bool) $s->withNews, 'active' => (bool) $s->active])->all();
            // Two rows, so the chain fits a screen: left to right on top, then on below.
            $nodes[] = ['id' => $id, 'type' => 'sequence', 'title' => $name, 'x' => $x, 'y' => $row ? 470 : 240, 'items' => $items];
            $edges[] = ['id' => 'e' . $id, 'from' => $prev, 'port' => 'out', 'to' => $id];
            $prev = $id;
            $prevLast = (int) $in->last()->day;
            $x += 290;
            if ($x > 1300 && ! $row) {
                $row = 1;
                $x = 330;
            }
        }
        $nodes[] = ['id' => 'end', 'type' => 'end', 'x' => $x, 'y' => $row ? 470 : 240];
        $edges[] = ['id' => 'eend', 'from' => $prev, 'port' => 'out', 'to' => 'end'];

        return self::clean(['nodes' => $nodes, 'edges' => $edges]);
    }
}
