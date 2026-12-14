<?php

namespace App\Http\Controllers;

use App\Models\AsNlEmail;
use App\Models\AsSiteSetting;
use App\Services\AcumbamailService;
use App\Services\ResendMailer;
use App\Support\MediaStore;
use App\Support\Newsletter\Audience;
use App\Support\Newsletter\Demo;
use App\Support\Newsletter\Flow;
use App\Support\Newsletter\Funnel;
use App\Support\Newsletter\NewsEmail;
use App\Support\Newsletter\NlSettings;
use App\Support\Newsletter\Onboard;
use App\Support\Newsletter\OnboardImport;
use App\Support\Newsletter\OnboardTemplates;
use App\Support\Newsletter\Planner;
use App\Support\Newsletter\Renderer;
use App\Support\Newsletter\Seg;
use App\Support\Newsletter\SequenceImport;
use App\Support\Newsletter\SpamCheck;
use App\Support\Newsletter\MergeTags;
use App\Support\Newsletter\Theme;
use App\Support\Newsletter\Voice;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * THE NEWSLETTER MODULE'S ONE DOOR (2026-10-17). The same screen runs in two
 * places (the owner: "the same module synced"): anee.io's admin panel
 * (/admin/newsletter, a signed-in admin) and the mother app's AniSystem >
 * Newsletter, whose server calls /mother-api/newsletter/* here with the
 * shared token. Both reach api(), so there is one set of rules for both.
 *
 * Nothing here sends to subscribers. The scheduler does (Planner); this only
 * edits the line, shows the plan, and sends tests to one address.
 */
class NewsletterController extends Controller
{
    /** anee.io's admin page. */
    public function page()
    {
        return view('admin.newsletter', ['kitVersion' => self::kitVersion()]);
    }

    /** The mother app's server, with the shared token. */
    public function mother(Request $request, string $path)
    {
        $token = (string) config('mother.media_token');
        if ($token === '' || ! hash_equals($token, (string) $request->header('X-Anee-Token'))) {
            return response()->json(['success' => false, 'message' => 'Not allowed.'], 403);
        }
        $who = 'mother: ' . (mb_substr(trim((string) $request->header('X-Anee-Actor', 'an admin')), 0, 80) ?: 'an admin');
        $email = trim((string) $request->header('X-Anee-Actor-Email', ''));

        return $this->api($request, $path, $who, filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '');
    }

    /** anee.io's admin panel. */
    public function admin(Request $request, string $path)
    {
        $u = Auth::user();

        return $this->api($request, $path, trim(($u->firstName ?? '') . ' ' . ($u->lastName ?? '')) ?: (string) $u->email, (string) $u->email);
    }

    /** The kit's files' version, so a deploy refreshes them in both apps. */
    public static function kitVersion(): string
    {
        $t = 0;
        foreach (['nl-kit/nl.js', 'nl-kit/nl.css'] as $f) {
            $t = max($t, (int) @filemtime(public_path($f)));
        }

        return substr(md5((string) $t), 0, 8);
    }

    private function api(Request $request, string $path, string $who, string $whoEmail)
    {
        if (! Schema::hasTable('as_nl_emails')) {
            return $this->fail('The newsletter tables are not on this database yet (the migration runs on deploy).', 503);
        }
        $path = trim($path, '/');
        $m = $request->method();
        try {
            return match (true) {
                $m === 'GET' && $path === 'boot' => $this->boot(),
                $m === 'GET' && $path === 'emails' => $this->emails($request),
                $m === 'GET' && (bool) preg_match('~^email/(\d+)$~', $path, $x) => $this->one((int) $x[1]),
                $m === 'POST' && $path === 'email' => $this->save($request, $who),
                $m === 'POST' && (bool) preg_match('~^email/(\d+)/(delete|duplicate|status|move|test)$~', $path, $x) => $this->act($request, (int) $x[1], $x[2], $who, $whoEmail),
                $m === 'POST' && $path === 'reorder' => $this->reorder($request),
                $m === 'POST' && $path === 'preview' => $this->preview($request),
                $m === 'POST' && $path === 'spamcheck' => $this->spamcheck($request),
                $m === 'GET' && $path === 'plan' => $this->ok($this->planData()),
                $m === 'GET' && $path === 'runs' => $this->runs($request),
                $m === 'POST' && $path === 'theme' => $this->ok(['theme' => Theme::save((array) $request->input('theme', []))], 'Theme saved. Every email not sent yet wears it.'),
                $m === 'POST' && $path === 'theme/reset' => $this->ok(['theme' => Theme::reset()], 'The anee.io look is back.'),
                $m === 'POST' && $path === 'settings' => $this->settings($request),
                $m === 'GET' && $path === 'audience' => $this->audience($request),
                $m === 'POST' && $path === 'audience/sync' => $this->sync(),
                $m === 'POST' && $path === 'import' => $this->import($who),
                $m === 'POST' && $path === 'demo' => $this->ok(['made' => Demo::run($who)], 'Samples added to the drafts.'),
                $m === 'POST' && $path === 'news-now' => $this->newsNow(),
                $m === 'POST' && $path === 'upload' => $this->upload($request),
                // The nurture funnel (2026-12-03): its charts, its steps, its people.
                str_starts_with($path, 'funnel') => $this->funnel($request, $m, $path, $who, $whoEmail),
                // The old list's slow onboarding (2026-12-14): its own sender, pace, sequence and people.
                str_starts_with($path, 'onboard') => $this->onboard($request, $m, $path, $who, $whoEmail),
                default => $this->fail('No such thing here.', 404),
            };
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    /* =============================================================== reads */

    private function boot()
    {
        $counts = Audience::counts();
        $lists = Seg::lists();
        $segs = [];
        foreach (Seg::LABELS as $k => [$name, $line]) {
            $segs[] = ['key' => $k, 'name' => $name, 'line' => $line, 'listId' => $lists[$k] ?? null, 'count' => $counts[$k] ?? 0,
                'group' => $k === Seg::ALL ? 'all' : (in_array($k, Seg::FLAGS, true) ? 'flag' : 'tier')];
        }
        $tabs = [];
        foreach (AsNlEmail::PRIORITIES as $p) {
            $tabs[$p] = [
                'line' => AsNlEmail::active()->where('priority', $p)->whereIn('status', array_merge(AsNlEmail::LIVE, ['draft']))->count(),
                'queued' => AsNlEmail::active()->where('priority', $p)->whereIn('status', AsNlEmail::LIVE)->count(),
            ];
        }
        $tick = AsSiteSetting::get('newsletter.tick');

        return $this->ok([
            'settings' => array_diff_key(NlSettings::all(), ['theme' => 1]) + ['newsAuto' => NewsEmail::auto(), 'newsEmails' => NewsEmail::emailing()],
            'funnel' => Funnel::ready() ? ['enabled' => Funnel::on()] : null,
            'onboard' => Onboard::ready() ? ['enabled' => Onboard::settings()['enabled']] : null,
            'theme' => Theme::get(),
            'themeDefaults' => Theme::DEFAULTS,
            'fonts' => array_map(fn ($f) => $f[0], Theme::FONTS),
            'faces' => Renderer::FACES,
            'voice' => Voice::forKit(),
            'mergeTags' => MergeTags::forKit(),
            'faceBase' => 'https://anee.io/images/anee/emoji/',
            'segments' => $segs,
            'tabs' => $tabs,
            'acumbamail' => app(AcumbamailService::class)->tokenSet(),
            'tick' => $tick,
            'tickAlive' => $tick && Carbon::parse($tick)->gt(now()->subMinutes(25)),
            'syncedAt' => AsSiteSetting::get('newsletter.synced_at'),
            'today' => Planner::now()->toDateString(),
            'plan' => $this->planData(),
        ]);
    }

    private function emails(Request $request)
    {
        $p = in_array($request->query('priority'), AsNlEmail::PRIORITIES, true) ? $request->query('priority') : 'regular';
        $scope = $request->query('scope') === 'done' ? 'done' : 'line';
        $q = trim((string) $request->query('q', ''));
        $rows = AsNlEmail::active()->where('priority', $p)
            ->whereIn('status', $scope === 'done' ? ['sent', 'expired'] : ['draft', 'queued', 'partial'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', "%{$q}%")->orWhere('subject', 'like', "%{$q}%")))
            ->when($scope === 'done', fn ($w) => $w->orderByDesc('lastSentAt')->orderByDesc('id')->limit(80), fn ($w) => $w->orderBy('position')->orderBy('id'))
            ->get();

        return $this->ok(['rows' => $rows->map(fn ($e) => $this->row($e))->values()]);
    }

    private function one(int $id)
    {
        $e = AsNlEmail::active()->findOrFail($id);
        $campaigns = DB::table('as_nl_campaigns')->where('emailId', $id)->orderByDesc('id')->limit(20)->get()
            ->map(fn ($c) => ['at' => (string) $c->created_at, 'cells' => Seg::words((array) json_decode((string) $c->cells, true)),
                'status' => $c->status, 'campaignId' => $c->acumbaCampaignId, 'error' => $c->error]);

        return $this->ok(['email' => $this->row($e) + ['content' => Renderer::clean($e->blocks ?? []), 'campaigns' => $campaigns]]);
    }

    private function row(AsNlEmail $e): array
    {
        $aud = $e->aud();

        return [
            'id' => $e->id, 'priority' => $e->priority, 'position' => $e->position, 'kind' => $e->kind,
            'title' => $e->title, 'subject' => $e->subject, 'preheader' => $e->preheader,
            'audience' => $aud, 'audienceWords' => Seg::words($aud),
            'sendOn' => $e->sendOn?->toDateString(), 'sendAt' => $e->sendAt?->format('Y-m-d H:i'),
            'newsDate' => $e->newsDate?->toDateString(),
            'status' => $e->status, 'sentCells' => $e->sent(), 'sentWords' => Seg::words($e->sent()),
            'lastSentAt' => $e->lastSentAt?->format('Y-m-d H:i'),
            'note' => $e->note, 'acumbaTemplateId' => $e->acumbaTemplateId,
            'acumbaName' => $e->meta['acumbaName'] ?? null, 'demo' => (bool) ($e->meta['demo'] ?? false),
            'updatedAt' => optional($e->updated_at)->format('Y-m-d H:i'), 'updatedBy' => $e->updatedBy ?: $e->createdBy,
            'spam' => SpamCheck::badge($e),
        ];
    }

    private function planData(): array
    {
        $now = Planner::now();
        $plan = Planner::plan($now, null, null, Planner::takenToday());
        $run = DB::table('as_nl_runs')->where('runDate', $now->toDateString())->where('kind', 'daily')->orderByDesc('id')->first();
        $timed = AsNlEmail::active()->where('priority', 'high')->whereIn('status', array_merge(AsNlEmail::LIVE, ['draft']))->whereNotNull('sendAt')
            ->where('sendAt', '>=', $now->copy()->subHours(6))->orderBy('sendAt')->limit(10)->get()
            ->map(fn ($e) => ['id' => $e->id, 'title' => $e->title, 'at' => $e->sendAt->format('Y-m-d H:i'), 'status' => $e->status, 'audienceWords' => Seg::words($e->aud())]);
        $send = Carbon::parse($now->toDateString() . ' ' . NlSettings::sendTime(), 'Asia/Manila');

        return [
            'date' => $now->toDateString(),
            'sendAt' => $send->format('g:i A'),
            'sendPassed' => $now->gte($send),
            'enabled' => NlSettings::enabled(),
            'today' => $plan,
            'run' => $run ? ['id' => $run->id, 'status' => $run->status, 'error' => $run->error, 'finishedAt' => $run->finishedAt,
                'campaigns' => DB::table('as_nl_campaigns')->where('runId', $run->id)->get(['emailId', 'cells', 'acumbaCampaignId', 'status', 'error'])
                    ->map(fn ($c) => ['emailId' => $c->emailId, 'cells' => (array) json_decode((string) $c->cells, true), 'campaignId' => $c->acumbaCampaignId, 'status' => $c->status, 'error' => $c->error])] : null,
            'timed' => $timed,
            'ahead' => Planner::forecast(6),
        ];
    }

    private function runs(Request $request)
    {
        $cursor = (int) $request->query('cursor', 0);
        $rows = DB::table('as_nl_runs')->when($cursor > 0, fn ($q) => $q->where('id', '<', $cursor))->orderByDesc('id')->limit(21)->get();
        $more = $rows->count() > 20;
        $rows = $rows->take(20);
        $camps = DB::table('as_nl_campaigns')->whereIn('runId', $rows->pluck('id'))->get()->groupBy('runId');
        $titles = AsNlEmail::whereIn('id', $camps->flatten()->pluck('emailId')->unique())->pluck('title', 'id');

        return $this->ok([
            'rows' => $rows->map(function ($r) use ($camps, $titles) {
                $plan = json_decode((string) $r->plan, true) ?: [];

                return [
                    'id' => $r->id, 'date' => $r->runDate, 'kind' => $r->kind, 'status' => $r->status, 'error' => $r->error,
                    'at' => (string) ($r->finishedAt ?: $r->updated_at),
                    'picks' => array_map(fn ($p) => ['title' => $p['title'] ?? '', 'priority' => $p['priority'] ?? '', 'cells' => Seg::words($p['send'] ?? []), 'people' => $p['people'] ?? null], $plan['picks'] ?? []),
                    'campaigns' => ($camps[$r->id] ?? collect())->map(fn ($c) => ['title' => $titles[$c->emailId] ?? ('#' . $c->emailId), 'cells' => Seg::words((array) json_decode((string) $c->cells, true)),
                        'campaignId' => $c->acumbaCampaignId, 'status' => $c->status, 'error' => $c->error])->values(),
                ];
            })->values(),
            'nextCursor' => $more ? $rows->last()->id : null,
        ]);
    }

    private function audience(Request $request)
    {
        $q = trim(strtolower((string) $request->query('q', '')));
        $seg = (string) $request->query('seg', '');
        $rows = DB::table('as_nl_audience')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")))
            ->when(isset(Seg::LABELS[$seg]), fn ($w) => $w->where('cells', 'like', '%"' . $seg . '"%'))
            ->orderByDesc('updated_at')->limit(60)->get();

        return $this->ok([
            'counts' => Audience::counts(),
            'total' => DB::table('as_nl_audience')->count(),
            'unsubscribed' => DB::table('as_nl_audience')->where('unsubscribed', 1)->count(),
            'withErrors' => DB::table('as_nl_audience')->whereNotNull('error')->where('unsubscribed', 0)->count(),
            'syncedAt' => AsSiteSetting::get('newsletter.synced_at'),
            'rows' => $rows->map(fn ($r) => [
                'email' => $r->email, 'name' => $r->name, 'member' => (bool) $r->userId,
                'cells' => Seg::words((array) json_decode((string) $r->cells, true)),
                'unsubscribed' => (bool) $r->unsubscribed, 'error' => $r->error, 'syncedAt' => $r->syncedAt,
            ]),
        ]);
    }

    /* ============================================================== writes */

    private function save(Request $request, string $who)
    {
        $in = (array) $request->input('email', []);
        $e = ! empty($in['id']) ? AsNlEmail::active()->findOrFail((int) $in['id']) : new AsNlEmail(['deleteStatus' => 1, 'createdBy' => $who, 'status' => 'draft']);
        $priority = in_array($in['priority'] ?? '', AsNlEmail::PRIORITIES, true) ? $in['priority'] : ($e->priority ?: 'regular');
        // The old list's emails (Onboard) stay theirs: never in the line, never another priority.
        $onboard = $e->exists ? $e->priority === Onboard::PRIORITY : ($in['priority'] ?? '') === Onboard::PRIORITY;
        if ($onboard) {
            $priority = Onboard::PRIORITY;
        } elseif ($priority === Onboard::PRIORITY) {
            $priority = 'regular';
        }
        if ($e->exists && $e->isTimed() && $e->status === 'sent') {
            throw new \RuntimeException('This one is already with Acumbamail for its time, so it can no longer change. Duplicate it to send something else.');
        }
        $kind = ($in['kind'] ?? $e->kind) === 'acumba' ? 'acumba' : 'builder';
        $subject = mb_substr(trim(strip_tags((string) ($in['subject'] ?? ''))), 0, 250);
        $title = mb_substr(trim(strip_tags((string) ($in['title'] ?? ''))), 0, 190) ?: ($subject ?: 'Untitled email');
        $today = Planner::now()->toDateString();

        $sendOn = $this->date($in['sendOn'] ?? null);
        $sendAt = $this->dateTime($in['sendAt'] ?? null);
        $newsDate = $this->date($in['newsDate'] ?? null);
        if ($onboard) {
            [$sendOn, $sendAt, $newsDate] = [null, null, null];
        } elseif ($priority === 'news') {
            $sendOn = null;
            $sendAt = null;
            $newsDate = $newsDate ?: $today;
        } elseif ($priority === 'regular') {
            $sendAt = null;
            $newsDate = null;
        } else {
            $newsDate = null;
            if ($sendAt) {
                $sendOn = null;
            }
        }
        $status = $onboard ? 'draft' : (in_array($in['status'] ?? '', ['draft', 'queued'], true) ? $in['status'] : ($e->status ?: 'draft'));
        if ($onboard && $kind !== 'builder') {
            throw new \RuntimeException('The old list\'s emails are written here, in the builder.');
        }
        if ($status === 'queued') {
            if ($kind === 'builder' && $subject === '') {
                throw new \RuntimeException('Give it a subject line before it joins the line.');
            }
            if ($sendOn && $sendOn < $today) {
                throw new \RuntimeException('Its day has passed. Pick a new day or clear it.');
            }
            if ($sendAt && Carbon::parse($sendAt, 'Asia/Manila')->lt(Planner::now())) {
                throw new \RuntimeException('Its time has passed. Pick a new time.');
            }
            if ($priority === 'news' && $newsDate !== $today) {
                throw new \RuntimeException('News goes only on its own day: set the day to today, or keep it as a draft.');
            }
        }
        // A partial email keeps going to the lists it has not reached; anything else starts over in the line.
        if ($status === 'queued' && $e->status === 'partial') {
            $status = 'partial';
        }

        $e->fill([
            'priority' => $priority, 'kind' => $kind, 'title' => $title, 'subject' => $subject,
            'preheader' => mb_substr(trim(strip_tags((string) ($in['preheader'] ?? ''))), 0, 250) ?: null,
            'audience' => Seg::normalize((array) ($in['audience'] ?? [])),
            'sendOn' => $sendOn, 'sendAt' => $sendAt, 'newsDate' => $newsDate,
            'status' => $status, 'updatedBy' => $who,
            'note' => array_key_exists('note', $in) ? (mb_substr(trim(strip_tags((string) $in['note'])), 0, 600) ?: null) : $e->note,
        ]);
        if ($kind === 'acumba') {
            $tid = (int) ($in['acumbaTemplateId'] ?? $e->acumbaTemplateId);
            if ($tid <= 0) {
                throw new \RuntimeException('An Acumbamail template needs its id.');
            }
            $e->acumbaTemplateId = $tid;
        } else {
            $e->blocks = Renderer::clean($in['content'] ?? []);
        }
        if (! $e->exists || $e->isDirty('priority')) {
            $e->position = $priority === 'news' ? 0
                : (int) AsNlEmail::active()->where('priority', $priority)->max('position') + 10;
        }
        $e->save();
        // The list's spam badge follows the words just saved (SpamAssassin's answer is
        // usually kept already from the builder's live check, so this is quick).
        try {
            SpamCheck::forSaved($e->fresh());
        } catch (\Throwable $x) {
            // A check that cannot run never stops a save; the list checks it later.
        }

        return $this->ok(['email' => $this->row($e->fresh()) + ['content' => Renderer::clean($e->blocks ?? [])]], $onboard ? 'Saved.' : ($status === 'draft' ? 'Saved as a draft.' : 'Saved. It is in the line.'));
    }

    private function act(Request $request, int $id, string $what, string $who, string $whoEmail)
    {
        $e = AsNlEmail::active()->findOrFail($id);
        if ($e->priority === Onboard::PRIORITY && $what !== 'test') {
            throw new \RuntimeException('This email belongs to the old list\'s onboarding: change it there (remove its step to remove it).');
        }
        switch ($what) {
            case 'delete':
                $e->update(['deleteStatus' => 0, 'updatedBy' => $who]);

                return $this->ok([], 'Removed.');
            case 'duplicate':
                $c = $e->replicate(['sentCells', 'lastSentAt', 'newsPageId']);
                $c->fill(['title' => mb_substr('Copy of ' . $e->title, 0, 190), 'status' => 'draft', 'createdBy' => $who, 'updatedBy' => $who,
                    'position' => (int) AsNlEmail::active()->where('priority', $e->priority)->max('position') + 10,
                    'meta' => array_diff_key((array) $e->meta, ['demo' => 1])]);
                $c->save();

                return $this->ok(['email' => $this->row($c)], 'Copied as a draft.');
            case 'status':
                $to = (string) $request->input('status');
                if (! in_array($to, ['draft', 'queued'], true)) {
                    throw new \RuntimeException('Only "in line" or "draft".');
                }
                if ($to === 'queued') {
                    return $this->save(new Request(['email' => array_merge($this->row($e), ['content' => $e->blocks, 'status' => 'queued'])]), $who);
                }
                $e->update(['status' => 'draft', 'updatedBy' => $who]);

                return $this->ok(['email' => $this->row($e)], 'Out of the line, kept as a draft.');
            case 'move':
                $to = (string) $request->input('priority');
                if (! in_array($to, AsNlEmail::PRIORITIES, true) || $to === $e->priority) {
                    throw new \RuntimeException('Pick another priority.');
                }
                $fields = ['priority' => $to, 'status' => 'draft', 'updatedBy' => $who,
                    'position' => $to === 'news' ? 0 : (int) AsNlEmail::active()->where('priority', $to)->max('position') + 10];
                if ($to === 'news') {
                    $fields += ['sendOn' => null, 'sendAt' => null, 'newsDate' => Planner::now()->toDateString()];
                } elseif ($to === 'regular') {
                    $fields += ['sendAt' => null, 'newsDate' => null];
                } else {
                    $fields += ['newsDate' => null];
                }
                $e->update($fields);

                return $this->ok(['email' => $this->row($e)], 'Moved, as a draft: check it and put it in the line.');
            case 'test':
                return $this->test($e, (string) $request->input('to', ''), $whoEmail, $request->input('content'), $who);
        }

        return $this->fail('No such thing here.', 404);
    }

    /** A test send of one email to one address: Resend for the builder's, Acumbamail's test list for its own templates. */
    private function test(AsNlEmail $e, string $to, string $whoEmail, $content = null, string $who = '')
    {
        $to = trim($to) ?: (NlSettings::testTo() ?: $whoEmail);
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Type the address the test should go to.');
        }
        // The merge fields as this tester would see them: their own first name, their address.
        $first = trim((string) strtok(trim(preg_replace('~^mother:\s*~', '', $who) ?? ''), ' ')) ?: 'Juan';
        if ($e->priority === Onboard::PRIORITY) {
            // From the old list's own sender, with its footer and consent line, exactly as a person gets it.
            Onboard::test($e, $to, $first, $content);

            return $this->ok(['to' => $to], 'Test sent to ' . $to . ' from ' . Onboard::settings()['fromEmail'] . '.');
        }
        $sample = ['NAME' => $first, 'GREET' => $first, 'EMAIL' => $to];
        $subject = '[Test] ' . MergeTags::fillText(trim((string) $e->subject) ?: $e->title, $sample);

        if ($e->kind === 'acumba') {
            $am = app(AcumbamailService::class);
            $list = $this->testList($am, $to);
            $res = $am->sendTemplateCampaign('anee.io test · ' . mb_substr($e->title, 0, 80), NlSettings::fromName(), NlSettings::fromEmail(), $subject, (int) $e->acumbaTemplateId, [$list]);
            if (! $res['id']) {
                throw new \RuntimeException('Acumbamail did not send the test: ' . $res['error']);
            }

            return $this->ok(['to' => $to], 'Test sent through Acumbamail to ' . $to . '. It can take a few minutes.');
        }

        $html = Renderer::html(['subject' => $subject, 'preheader' => MergeTags::fillText((string) $e->preheader, $sample), 'content' => $content !== null ? $content : $e->blocks], Theme::get(), 'test', '', 'auto', $sample);
        $mailer = app(ResendMailer::class);
        if (! $mailer->send($to, '', $subject, $html)) {
            throw new \RuntimeException('The test did not go: ' . ($mailer->lastError() ?: 'the mail service refused it.'));
        }

        return $this->ok(['to' => $to], 'Test sent to ' . $to . '.');
    }

    /**
     * Acumbamail's own test list, holding only the test address: an Acumbamail
     * template can only be sent by Acumbamail, and only to a list.
     */
    private function testList(AcumbamailService $am, string $to): int
    {
        $id = (int) AsSiteSetting::get('newsletter.test_list', 0);
        if ($id <= 0) {
            $id = (int) $am->createList('anee_io_test_sends', NlSettings::fromEmail());
            if ($id <= 0) {
                throw new \RuntimeException('Acumbamail would not make the test list: ' . $am->lastError());
            }
            AsSiteSetting::put('newsletter.test_list', (string) $id);
        }
        $people = (array) json_decode((string) AsSiteSetting::get('newsletter.test_list_people', '[]'), true);
        foreach ($people as $old) {
            if (strcasecmp($old, $to) !== 0) {
                $am->listRemove($id, $old);
            }
        }
        if (! $am->listAdd($id, $to)) {
            throw new \RuntimeException('Acumbamail would not take the test address: ' . $am->lastError());
        }
        AsSiteSetting::put('newsletter.test_list_people', json_encode([$to]));

        return $id;
    }

    private function reorder(Request $request)
    {
        $p = (string) $request->input('priority');
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        if (! in_array($p, AsNlEmail::PRIORITIES, true) || ! $ids) {
            throw new \RuntimeException('Nothing to order.');
        }
        $known = AsNlEmail::active()->where('priority', $p)->whereIn('id', $ids)->pluck('id')->all();
        DB::transaction(function () use ($ids, $known) {
            $pos = 10;
            foreach ($ids as $id) {
                if (in_array($id, $known, true)) {
                    AsNlEmail::whereKey($id)->update(['position' => $pos]);
                    $pos += 10;
                }
            }
        });

        return $this->ok(['plan' => $this->planData()], 'Order saved.');
    }

    private function preview(Request $request)
    {
        $in = (array) $request->input('email', []);
        if ($request->input('context') === Onboard::PRIORITY && Onboard::ready()) {
            $html = Onboard::preview(['subject' => (string) ($in['subject'] ?? ''), 'preheader' => (string) ($in['preheader'] ?? ''), 'content' => $in['content'] ?? []],
                (string) $request->input('scheme', 'light'));

            return $this->ok(['html' => $html, 'text' => $request->boolean('withText') ? Renderer::text($html) : null]);
        }
        $theme = $request->has('theme') ? Theme::clean(array_merge(Theme::get(), (array) $request->input('theme'))) : Theme::get();
        $html = Renderer::html([
            'subject' => (string) ($in['subject'] ?? ''),
            'preheader' => (string) ($in['preheader'] ?? ''),
            'content' => $in['content'] ?? [],
        ], $theme, $request->input('mode') === 'test' ? 'test' : 'preview', '', (string) $request->input('scheme', 'light'));

        return $this->ok(['html' => $html, 'text' => $request->boolean('withText') ? Renderer::text($html) : null]);
    }

    /**
     * The spam check (SpamCheck): of the builder's unsaved words when they come
     * with the call, or of a saved email by its id (its badge is kept on it).
     */
    private function spamcheck(Request $request)
    {
        if ($request->filled('id') && ! $request->has('email')) {
            $e = AsNlEmail::active()->findOrFail((int) $request->input('id'));
            $report = SpamCheck::forSaved($e);

            return $this->ok(['report' => $report, 'badge' => SpamCheck::badge($e->fresh())]);
        }
        $in = (array) $request->input('email', []);

        return $this->ok(['report' => SpamCheck::check([
            'subject' => mb_substr(trim(strip_tags((string) ($in['subject'] ?? ''))), 0, 250),
            'preheader' => mb_substr(trim(strip_tags((string) ($in['preheader'] ?? ''))), 0, 250),
            'content' => $in['content'] ?? [],
            'kind' => ($in['kind'] ?? '') === 'acumba' ? 'acumba' : 'builder',
        ], $request->input('context') === Onboard::PRIORITY && Onboard::ready() ? Onboard::spamContext() : null)]);
    }

    private function settings(Request $request)
    {
        $in = (array) $request->input('settings', []);
        $before = NlSettings::enabled();
        NlSettings::save($in);
        if (array_key_exists('newsAuto', $in)) {
            AsSiteSetting::put('newsletter.news_auto', $in['newsAuto'] ? '1' : '0');
        }
        if (array_key_exists('newsEmails', $in)) {
            AsSiteSetting::put('newsletter.news_emails', $in['newsEmails'] ? '1' : '0');
        }
        $now = NlSettings::enabled();
        $say = $now === $before ? 'Settings saved.' : ($now ? 'Sending is ON: the next daily send makes real campaigns.' : 'Sending is OFF: the days are planned and shown, nothing goes.');

        return $this->ok(['settings' => array_diff_key(NlSettings::all(), ['theme' => 1]) + ['newsAuto' => NewsEmail::auto(), 'newsEmails' => NewsEmail::emailing()]], $say);
    }

    private function sync()
    {
        $s = Audience::sync(null, 50);
        $say = "Lists checked: {$s['added']} added, {$s['removed']} moved off" . ($s['failed'] ? ", {$s['failed']} refused" : '') . '.';

        return $this->ok(['sync' => $s, 'counts' => Audience::counts()], $s['errors'] ? $say . ' ' . $s['errors'][0] : $say);
    }

    private function import(string $who)
    {
        $r = SequenceImport::run(false, $who);
        if ($r['error']) {
            throw new \RuntimeException('Acumbamail did not list its templates: ' . $r['error']);
        }

        return $this->ok(['added' => $r['added'], 'found' => $r['found']], $r['added'] ? $r['added'] . ' templates added to the regular line.' : 'Every template is already here.');
    }

    /**
     * The nurture funnel's door (2026-12-03): the charts and the people (GET), the steps and the switch (POST).
     * The mother app reaches it through its generic proxy, so nothing there changes for a new endpoint.
     */
    private function funnel(Request $request, string $m, string $path, string $who, string $whoEmail)
    {
        if (! Funnel::ready()) {
            return $this->fail('The funnel tables are not on this database yet (the migration runs on deploy).', 503);
        }
        $node = preg_match('~^funnel/node/([A-Za-z0-9_-]{1,40})/people$~', $path, $x) ? $x[1] : '';
        $pid = preg_match('~^funnel/person/(\d+)$~', $path, $y) ? (int) $y[1] : 0;
        $tester = trim((string) strtok(trim(preg_replace('~^mother:\s*~', '', $who) ?? ''), ' ')) ?: 'Juan';

        return match (true) {
            $m === 'GET' && $path === 'funnel' => $this->ok(Funnel::dashboard()),
            $m === 'GET' && $path === 'funnel/people' => $this->ok(Funnel::people(trim((string) $request->query('q', '')), (string) $request->query('status', ''),
                (string) $request->query('node', ''), max(1, (int) $request->query('page', 1)))),
            $m === 'GET' && $pid > 0 => $this->ok(Funnel::person($pid)),
            $m === 'GET' && $node !== '' => $this->ok(Funnel::nodePeople($node, (string) $request->query('filter', ''), (string) $request->query('item', ''))),
            // The drawing: saved as it is edited, live only when published.
            $m === 'POST' && $path === 'funnel/flow' => $this->ok(Flow::saveDraft((array) $request->input('graph', []), $who), 'Draft saved.'),
            $m === 'POST' && $path === 'funnel/flow/publish' => (function () use ($who) {
                $r = Flow::publish($who);
                $say = 'Published as version ' . $r['version'] . '. People walk the new flow from their next step.';
                if ($r['moved'] || $r['finished']) {
                    $say .= ' ' . ($r['moved'] ? $r['moved'] . ' on removed blocks moved on to the next block' : '') . ($r['moved'] && $r['finished'] ? ', ' : '') . ($r['finished'] ? $r['finished'] . ' finished' : '') . '.';
                }

                return $this->ok(['publish' => $r, 'dashboard' => Funnel::dashboard()], $say);
            })(),
            $m === 'POST' && $path === 'funnel/flow/discard' => $this->ok(['draft' => Flow::discard(), 'dashboard' => Funnel::dashboard()], 'Changes thrown away: the draft is the live flow again.'),
            $m === 'POST' && $path === 'funnel/settings' => $this->ok(['dashboard' => Funnel::dashboard()], Funnel::saveSettings((array) $request->input('settings', []))),
            $m === 'POST' && $path === 'funnel/preview' => $this->ok(['html' => Funnel::preview((int) $request->input('emailId'), $request->boolean('withNews', true))]),
            $m === 'POST' && $path === 'funnel/test' => (function () use ($request, $whoEmail, $tester) {
                $to = trim((string) $request->input('to', '')) ?: (NlSettings::testTo() ?: $whoEmail);
                if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    throw new \RuntimeException('Type the address the test should go to.');
                }
                Funnel::test((int) $request->input('emailId'), $request->boolean('withNews', true), $to, $tester);

                return $this->ok(['to' => $to], 'Test sent to ' . $to . ', with the news card as a subscriber sees it.');
            })(),
            $m === 'POST' && $path === 'funnel/enroll-existing' => (function () {
                $n = Funnel::enrollExisting();

                return $this->ok(['added' => $n, 'dashboard' => Funnel::dashboard()], $n ? $n . ' people put in the funnel. They start at the Start block today.' : 'Everyone on the lists is in the funnel already.');
            })(),
            $m === 'POST' && $path === 'funnel/run' => $this->ok(['run' => Funnel::run(40), 'dashboard' => Funnel::dashboard()], 'Checked: whoever was due moved on.'),
            default => $this->fail('No such thing here.', 404),
        };
    }

    /**
     * The old list's door (2026-12-14): the page (GET onboard), its people, the import, the settings and the switch,
     * the steps of its sequence, a test and a pass of the clock. Reached from the mother app through its generic proxy.
     */
    private function onboard(Request $request, string $m, string $path, string $who, string $whoEmail)
    {
        if (! Onboard::ready()) {
            return $this->fail('The old list\'s tables are not on this database yet (the migration runs on deploy).', 503);
        }
        $pid = preg_match('~^onboard/person/(\d+)/(replied|stop)$~', $path, $x) ? (int) $x[1] : 0;
        $sid = preg_match('~^onboard/step/(\d+)/delete$~', $path, $y) ? (int) $y[1] : 0;
        $tester = trim((string) strtok(trim(preg_replace('~^mother:\s*~', '', $who) ?? ''), ' ')) ?: 'Juan';
        $page = fn (string $say = 'ok', array $more = []) => $this->ok($more + ['dashboard' => Onboard::dashboard()], $say);

        return match (true) {
            $m === 'GET' && $path === 'onboard' => $this->ok(Onboard::dashboard()),
            $m === 'GET' && $path === 'onboard/people' => $this->ok(Onboard::people(mb_substr(trim((string) $request->query('q', '')), 0, 120),
                (string) $request->query('status', ''), max(1, (int) $request->query('page', 1)))),
            $m === 'POST' && $path === 'onboard/import' => (function () use ($request, $who, $page) {
                $r = OnboardImport::run((string) $request->input('text', ''), $who);
                $say = $r['added'] . ' ready for the emails' . ($r['skipped'] ? ', ' . $r['skipped'] . ' skipped' : '')
                    . ($r['duplicates'] ? ', ' . $r['duplicates'] . ' repeated in the list' : '') . ($r['already'] ? ', ' . $r['already'] . ' imported before' : '') . '.';

                return $page($say, ['import' => $r + ['reasonWords' => OnboardImport::REASONS]]);
            })(),
            $m === 'POST' && $path === 'onboard/settings' => $page(Onboard::saveSettings((array) $request->input('settings', []))),
            $m === 'POST' && $path === 'onboard/start' => $page(Onboard::start()),
            $m === 'POST' && $path === 'onboard/pause' => (function () use ($page) {
                Onboard::pause('');

                return $page('Paused. Nobody gets an email until you start it again; everyone keeps their place.');
            })(),
            $m === 'POST' && $path === 'onboard/step' => (function () use ($request, $who, $page) {
                $r = Onboard::addStep($request->filled('emailId') ? (int) $request->input('emailId') : null, (int) $request->input('waitDays', 3), $who);

                return $page('Email added.', $r);
            })(),
            $m === 'POST' && $path === 'onboard/steps' => (function () use ($request, $who, $page) {
                Onboard::saveSteps(array_values(array_filter((array) $request->input('steps', []), 'is_array')), $who);

                return $page('Saved.');
            })(),
            $m === 'POST' && $sid > 0 => (function () use ($sid, $who, $page) {
                Onboard::deleteStep($sid, $who);

                return $page('Removed from the sequence.');
            })(),
            $m === 'POST' && $path === 'onboard/templates' => (function () use ($who, $page) {
                $n = OnboardTemplates::add($who);

                return $page($n . ' starter emails added. Read each one and make it yours before you start.');
            })(),
            $m === 'POST' && $pid > 0 && $x[2] === 'replied' => (function () use ($pid, $page) {
                return $page(Onboard::markReplied([$pid]) ? 'Marked as replied: no more emails for them from here.' : 'They are not getting these emails anyway.');
            })(),
            $m === 'POST' && $pid > 0 && $x[2] === 'stop' => (function () use ($pid, $page) {
                Onboard::stop($pid);

                return $page('Stopped: no more emails for them from here.');
            })(),
            $m === 'POST' && $path === 'onboard/replied' => (function () use ($request, $page) {
                $n = Onboard::markReplied([], mb_substr((string) $request->input('text', ''), 0, 200000));

                return $page($n ? $n . ' marked as replied.' : 'None of those addresses is getting these emails.');
            })(),
            $m === 'POST' && $path === 'onboard/remove' => (function () use ($request, $page) {
                $n = Onboard::removeUnsent((string) $request->input('which', 'both'));

                return $page($n . ' taken out of the list.');
            })(),
            $m === 'POST' && $path === 'onboard/preview' => (function () use ($request) {
                $e = AsNlEmail::active()->where('priority', Onboard::PRIORITY)->findOrFail((int) $request->input('emailId'));

                return $this->ok(['html' => Onboard::preview(['subject' => $e->subject, 'preheader' => $e->preheader, 'content' => $e->blocks ?? []])]);
            })(),
            $m === 'POST' && $path === 'onboard/test' => (function () use ($request, $whoEmail, $tester) {
                $e = AsNlEmail::active()->where('priority', Onboard::PRIORITY)->findOrFail((int) $request->input('emailId'));
                $to = trim((string) $request->input('to', '')) ?: (NlSettings::testTo() ?: $whoEmail);
                if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    throw new \RuntimeException('Type the address the test should go to.');
                }
                Onboard::test($e, $to, $tester);

                return $this->ok(['to' => $to], 'Test sent to ' . $to . '.');
            })(),
            $m === 'POST' && $path === 'onboard/run' => (function () use ($page) {
                $r = Onboard::run();
                $say = match ($r['status']) {
                    'done' => ($r['sent'] ? $r['sent'] . ' sent' : 'Nothing sent') . ($r['failed'] ? ', ' . $r['failed'] . ' refused' : '') . '.',
                    'nothing due' => 'Nothing is due this minute: the next email waits for its time.',
                    'paused' => 'It is paused. See why at the top.',
                    'busy' => 'Another pass is sending right now.',
                    default => 'It is off. Start it first.',
                };

                return $page($say, ['run' => $r]);
            })(),
            default => $this->fail('No such thing here.', 404),
        };
    }

    private function newsNow()
    {
        $e = NewsEmail::ensure();
        if (! $e) {
            throw new \RuntimeException('There is no farm news page from today yet. The news roundup writes one at 5:00 AM when the feeds have new stories.');
        }

        return $this->ok(['email' => $this->row($e)], 'Today\'s news email is ready.');
    }

    private function upload(Request $request)
    {
        $file = $request->file('file');
        if (! $file || ! $file->isValid()) {
            throw new \RuntimeException('No picture came with that upload.');
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
            throw new \RuntimeException('JPG, PNG or GIF: those show in every inbox.');
        }
        if ($file->getSize() > 6_000_000) {
            throw new \RuntimeException('Under 6 MB, please. Big pictures load slowly in an inbox.');
        }
        $path = MediaStore::putFile($file, 'newsletter');
        $url = $path ? MediaStore::url($path) : null;
        if (! $url) {
            throw new \RuntimeException('The picture could not be stored.');
        }
        if (! Str::startsWith($url, ['http://', 'https://'])) {
            $url = rtrim((string) config('app.url'), '/') . '/' . ltrim($url, '/');
        }

        return $this->ok(['url' => $url]);
    }

    /* ============================================================= helpers */

    private function date($v): ?string
    {
        $v = trim((string) $v);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    private function dateTime($v): ?string
    {
        $v = str_replace('T', ' ', trim((string) $v));

        return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', substr($v, 0, 16)) ? substr($v, 0, 16) . ':00' : null;
    }

    private function ok(array $data, string $message = 'ok')
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data]);
    }

    private function fail(string $message, int $status)
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
