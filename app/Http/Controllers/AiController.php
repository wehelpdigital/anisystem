<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiSetting;
use App\Models\AsCroppingSchedule;
use App\Services\AiClient;
use App\Services\AiCreditService;
use App\Support\UploadHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The Agricultural AI Technician: a crop-only assistant, metered in AI Credits.
 */
class AiController extends Controller
{
    /** How many activities an attached plan may carry into one question. */
    private const PLAN_MAX_ROWS = 80;

    /** How many previous turns to send back as context. */
    private const HISTORY_TURNS = 10;

    public function __construct(
        private readonly AiClient $ai,
        private readonly AiCreditService $credits,
    ) {
    }

    /**
     * Whose plan and whose credits this request rides on.
     *
     * A worker the owner has given the Technician to is asking about the
     * owner's farm; the answer comes off the owner's balance, the same way
     * the Collab Room has always charged it. Standing on your own farm this
     * is simply you.
     */
    private function aiPayer(): \App\Models\User
    {
        $payerId = \App\Support\WorkerContext::effectiveOwnerId();

        return $payerId === (int) Auth::id()
            ? Auth::user()
            : (\App\Models\User::find($payerId) ?? Auth::user());
    }

    public function index(Request $request)
    {
        return $this->page($request, 'full');
    }

    /**
     * The same technician, opened from the homepage.
     *
     * One view, two dresses. The homepage is not standing in a season, so
     * there is no plan to attach and no plan to tie a thread to — and the
     * chat it keeps goes to Global Notes, which is where everything that
     * belongs to the farmer rather than to one season already lives.
     *
     * Not a second chat page. A second chat page would be a second copy of
     * the composer, the history rail, the photo chips and the markdown
     * renderer, and this app already knows what happens to a thing it keeps
     * two of.
     */
    public function home(Request $request)
    {
        return $this->page($request, 'home');
    }

    /**
     * Which of a thread's photos have been taken out of the Gallery.
     *
     * One file serves the chat and the Gallery, so retiring the gallery row
     * is how a photo gets deleted — and the chat has to say so rather than
     * showing a broken frame or, worse, a picture somebody believes they
     * removed.
     *
     * One query for the whole thread: a season of daily questions is a lot of
     * photos and none of this is worth a round trip each.
     *
     * @return array<string, true>
     */
    private function goneShots($messages): array
    {
        $paths = [];
        foreach ($messages as $m) {
            foreach ((array) ($m->imagePaths ?: ($m->imagePath ? [$m->imagePath] : [])) as $p) {
                if (filled($p)) {
                    $paths[] = (string) $p;
                }
            }
        }
        if (! $paths) {
            return [];
        }

        $live = \App\Models\AsGalleryImage::whereIn('path', $paths)
            ->where('deleteStatus', 1)
            ->pluck('path')
            ->all();
        $known = \App\Models\AsGalleryImage::whereIn('path', $paths)
            ->pluck('path')
            ->all();

        // Only a photo the Gallery has HEARD of can have been deleted from
        // it: everything older than this feature was never filed, and is
        // still perfectly good.
        $gone = array_diff(array_unique($known), $live);

        return array_fill_keys($gone, true);
    }

    private function page(Request $request, string $chrome)
    {
        // Anee comes with Libre + Anee and every plan above it; Libre alone has no chat.
        if (! $this->aiPayer()->canUseAi()) {
            if (\App\Support\Mobile\Mobile::on($request)) {
                return \App\Support\Mobile\MobileScreens::chatLocked();
            }

            return view('ai.locked', ['tier' => $request->user()->planTier()]);
        }

        $userId = Auth::id();
        // Whose wallet this page is about. A worker standing in a boss's farm
        // spends the BOSS's credits (see aiPayer), so showing them their own
        // balance told them they had nothing and the chat was shut — when in
        // fact the farm they were standing in could pay perfectly well.
        $payerId = (int) $this->aiPayer()->id;
        $settings = AiSetting::current();

        // The chat named, or the one still going on (see liveConversation);
        // an older one waits under "Recent chats" and ?new=1 starts clean. So
        // does a door that brings something to ask about ("Ask Anee about
        // this reading"): the thing brought is the new topic.
        $fresh = $request->boolean('new') || $request->hasAny(['analysis', 'freport', 'realign', 'pbreview']);
        $conversation = $request->filled('c')
            ? $this->resolveConversation($request, $userId)
            : ($fresh ? null : self::liveConversation((int) $userId, null));

        $view = [
            'settings' => $settings,
            'balance' => $this->credits->balance($payerId),
            'aiUnlimited' => $this->credits->unlimited($payerId),
            // True when the credits belong to somebody else's farm, so the
            // page can say whose they are rather than implying they are ours.
            'aiPayerIsMe' => $payerId === (int) $userId,
            'conversation' => $conversation,
            'messages' => $conversation
                // Newest sixty, oldest first. The relation is every turn the
                // thread has ever had, markdown-rendered — a season of daily
                // questions was arriving as one document. Sixty covers what a
                // person scrolls back through; the full history is still in
                // the row for anything that ever needs it.
                ? $conversation->messages()->reorder('id', 'desc')->limit(60)->get()->reverse()->values()
                : collect(),
            'conversations' => AiConversation::active()
                ->where('userId', $userId)
                ->with('linkedActivity')
                ->orderByDesc('updated_at')
                ->limit(20)
                ->get(),
            'aiChrome' => $chrome,
            /* Where Back goes. Only a path on this site is honoured — a
             * `from` that can be anything is an open redirect wearing a back
             * arrow. The homepage is the default because that is where both
             * doors into this page are. */
            'backTo' => (function () use ($request) {
                $from = (string) $request->query('from', '');

                return (str_starts_with($from, '/') && ! str_starts_with($from, '//'))
                    ? $from
                    : route('app.dashboard');
            })(),
            'aiGone' => $this->goneShots($conversation
                ? $conversation->messages()->reorder('id', 'desc')->limit(60)->get()
                : collect()),
            // Offered nowhere in the home dress: the plan button already only
            // draws when there is something to offer, so an empty list is the
            // whole of "no season here".
            'schedules' => $chrome === 'home'
                ? collect()
                : AsCroppingSchedule::active()->forClient($userId)->orderByDesc('id')->get(),
        ];

        return \App\Support\Mobile\Mobile::on($request) ? \App\Support\Mobile\MobileScreens::chat($view) : view('ai.index', $view);
    }

    /** Ask a question. Charges credits based on the tokens actually used. */
    public function ask(Request $request)
    {
        $payer = $this->aiPayer();
        if (! $payer->canUseAi()) {
            if ((int) $payer->id === (int) Auth::id()) {
                \App\Support\Tier::denyFor('ai', 'Anee comes with {plan} and every plan above it. Add Anee to unlock the chat, the analyses and credits.', $payer->planTier());
            }

            return $this->json(false, 'Anee is not part of the plan the farm owner\'s account is on.', [], 403);
        }

        $userId = Auth::id();
        // Whose balance the question is drawn from — see aiPayer().
        $payerId = (int) $payer->id;
        $settings = AiSetting::current();

        if (! $settings->isUsable()) {
            return $this->json(false, 'Anee is not switched on yet. Please check back soon.', [], 503);
        }

        $validator = Validator::make($request->all(), [
            'message' => 'required|string|max:4000',
            'conversationId' => 'nullable|integer',
            'imagePath' => 'nullable|string|max:500',
            // Several pictures of the same problem is one question, not six.
            // Capped, because each one is a whole image sent to the model.
            'imagePaths' => 'nullable|array|max:6',
            'imagePaths.*' => 'string|max:500',
            // Index-aligned with imagePaths: which season's gallery a picture
            // was referenced from, null for the asker's own uploads.
            'imageScheduleIds' => 'nullable|array|max:6',
            'imageScheduleIds.*' => 'nullable|integer',
            'scheduleId' => 'nullable|integer',
            // A saved when-to-plant analysis, riding as context.
            'attachAnalysisId' => 'nullable|integer',
            'attachReportId' => 'nullable|integer',
            'attachRealignId' => 'nullable|integer',
            'attachProtocolReviewId' => 'nullable|integer',
        ]);
        if ($validator->fails()) {
            return $this->json(false, $validator->errors()->first(), ['errors' => $validator->errors()], 422);
        }

        $prompt = trim($request->input('message'));

        /* One picture or several.
         *
         * imagePath is what every existing caller sends; imagePaths is the
         * newer list. Both are read so nothing that already worked has to
         * change. Every path must load — a path the ownership check throws
         * out is refused loudly rather than quietly answering a question
         * about fewer photos than the farmer attached. */
        $scheds = (array) $request->input('imageScheduleIds', []);
        $wanted = [];
        if (filled($request->input('imagePath'))) {
            $wanted[(string) $request->input('imagePath')] = null;
        }
        foreach (array_values((array) $request->input('imagePaths', [])) as $i => $p) {
            // First mention wins on a duplicate — same photo, same rights.
            $wanted[(string) $p] = $wanted[(string) $p] ?? ($scheds[$i] ?? null ? (int) $scheds[$i] : null);
        }
        // Read in the job below, not here: fetching and fitting six photos
        // is seconds this request does not have (see askJob).
        $imagePaths = array_map('strval', array_keys($wanted));
        $imagePath = $imagePaths[0] ?? null;
        $imageCount = count($imagePaths);

        // Refuse before spending anything the client does not have.
        $balance = $this->credits->balance($payerId);
        // Priced with the plan in it when one is attached — the composer
        // quotes that number, and a wall that disagreed with the quote would
        // refuse a question the farmer was told they could afford.
        $priced = $request->boolean('attachPlan')
            ? $prompt . $this->planContext($request->input('scheduleId'), $userId)
            : $prompt;
        /* The attached analysis weighs what the composer said it would —
         * refused loudly when it cannot be read, not silently dropped. */
        $analysisCtx = '';
        if ($request->filled('attachAnalysisId')) {
            $found = \App\Http\Controllers\WhenToPlantController::contextFor((int) $request->input('attachAnalysisId'), (int) $userId)
                ?? \App\Http\Controllers\WhatToPlantController::contextFor((int) $request->input('attachAnalysisId'), (int) $userId)
                ?? \App\Http\Controllers\VarietyAnalysisController::contextFor((int) $request->input('attachAnalysisId'), (int) $userId)
                ?? \App\Http\Controllers\CropProtocolController::contextFor((int) $request->input('attachAnalysisId'), (int) $userId);
            if (! $found) {
                return $this->json(false, 'That analysis could not be attached. Remove it and try again.', [], 422);
            }
            $analysisCtx = $found['text'];
            $priced .= $analysisCtx;
        }
        /* A frozen farm report rides the same way the analysis does. */
        if ($request->filled('attachReportId')) {
            $foundR = \App\Http\Controllers\Manager\FarmReportController::contextFor((int) $request->input('attachReportId'), (int) $userId);
            if (! $foundR) {
                return $this->json(false, 'That report could not be attached. Remove it and try again.', [], 422);
            }
            $analysisCtx .= $foundR['text'];
            $priced .= $foundR['text'];
        }
        /* And a Realign by Anee reading, for the questions it raises. */
        if ($request->filled('attachRealignId')) {
            $foundG = \App\Http\Controllers\Manager\GrowthRealignController::contextFor((int) $request->input('attachRealignId'), (int) $userId);
            if (! $foundG) {
                return $this->json(false, 'That reading could not be attached. Remove it and try again.', [], 422);
            }
            $analysisCtx .= $foundG['text'];
            $priced .= $foundG['text'];
        }
        /* And a Protocol Builder review. */
        if ($request->filled('attachProtocolReviewId')) {
            $foundP = \App\Http\Controllers\ProtocolBuilderController::contextFor((int) $request->input('attachProtocolReviewId'), (int) $userId);
            if (! $foundP) {
                return $this->json(false, 'That review could not be attached. Remove it and try again.', [], 422);
            }
            $analysisCtx .= $foundP['text'];
            $priced .= $foundP['text'];
        }
        $estimate = $this->credits->estimate($settings, $priced, $imageCount);
        if ($balance < $estimate && ! $this->credits->unlimited($payerId)) {
            $whose = $payerId === (int) Auth::id() ? 'You have' : 'This farm has';
            return $this->json(false, $balance <= 0
                ? $whose . ' no credits left. Top up to keep asking.'
                : 'You need about ' . ceil($estimate) . ' credits for this question and have ' . number_format((int) floor($balance)) . '.',
                ['balance' => $balance, 'needed' => $estimate, 'outOfCredits' => true], 402);
        }

        $conversation = $this->resolveConversation($request, $userId, true);

        /* The one invariant this endpoint has.
         *
         * Every turn sent to the model below is read off this conversation, so
         * whose it is decides whose words the model sees. resolveConversation
         * scopes by account and always has -- this is the assertion that says
         * so out loud, immediately before the history is read, where a future
         * refactor of that query would have to trip over it.
         */
        if ((int) $conversation->userId !== (int) $userId) {
            report(new \RuntimeException(
                'AI conversation ' . $conversation->id . ' belongs to user '
                . $conversation->userId . ', asked by ' . $userId
            ));

            return $this->json(false, 'That chat could not be opened. Start a new one.', [], 403);
        }

        /* What the question is allowed to carry with it.
         *
         * Nothing, unless the farmer said so. A chat opened inside a season
         * used to hand over that season's crop, variety and lots with every
         * single question, purely because the chat belonged to the season —
         * and it changed the answers. Asked what a beetle was, Anee talked
         * about their rice. Asked a general fertiliser question, she answered
         * for the one variety she had been told about. The farmer never asked
         * for any of that and could not see it happening.
         *
         * So the season is now a place the chat LIVES, not a premise it
         * argues from. Two levels, both asked for out loud:
         *   attachPlan — the whole plan, priced and shown as an attachment
         *   usePlan    — the light label: crop, variety, lots
         * With neither, the question goes over on its own. */
        $context = '';
        if ($request->boolean('attachPlan')) {
            $context = $this->planContext($request->input('scheduleId'), $userId);
        } elseif ($request->boolean('usePlan')) {
            $context = $this->scheduleContext($request->input('scheduleId'), $userId);
        }
        $context = $this->applyLinkContext($context, $conversation);
        // A question about the weather or timing gets the forecast data the chat rules need (2026-10-19): the ENSO line,
        // and inside a season the week ahead at its places, from what the app keeps. Other questions go without.
        $season = $request->boolean('attachPlan') || $request->boolean('usePlan') ? $this->planFor($request->input('scheduleId'), $userId) : null;
        $context = \App\Support\SkyLines::into($context, \App\Support\SkyLines::forQuestion((string) $prompt, $season));
        // A question about prices, selling or imports gets the app's own price records (2026-10-27): what the crop has
        // sold for at the farmer's place and the months that usually pay, never a forecast (the chat rules).
        $context = \App\Support\SkyLines::into($context, \App\Support\MarketLines::forQuestion((string) $prompt, $season, (int) $userId));
        // An attached analysis goes before the plan's closing "Question: " (2026-10-19): appended after it, it sat between
        // the label and the farmer's own question.
        $tail = 'Question: ';
        $context = $analysisCtx !== '' && str_ends_with($context, $tail)
            ? substr($context, 0, -strlen($tail)) . rtrim($analysisCtx) . "\n\n" . $tail
            : $context . $analysisCtx;

        $userMessage = AiMessage::create([
            'conversationId' => $conversation->id,
            'role' => 'user',
            'content' => $prompt,
            // Both columns on purpose: the first photo where old renderers
            // look, the whole set where the new ones do. Schema-guarded so a
            // deploy whose release step skipped the migration degrades to
            // first-photo transcripts instead of a column-not-found 500 —
            // every photo still reaches the model either way.
            'imagePath' => $imagePath,
        ] + (\Illuminate\Support\Facades\Schema::hasColumn((new AiMessage)->getTable(), 'imagePaths')
            ? ['imagePaths' => $imagePaths ?: null] : [])
            // What was attached, kept with the question: the composer clears its
            // chips once it is sent, and the questions after it still need it.
            + ($analysisCtx !== '' && \Illuminate\Support\Facades\Schema::hasColumn((new AiMessage)->getTable(), 'attachedContext')
            ? ['attachedContext' => $analysisCtx] : []) + [
            'deleteStatus' => 1,
        ]);

        /* THE ANSWER IS A JOB (2026-09-30).
         *
         * anee.io's edge gives a request about twenty seconds, and a question
         * with six photos and a Realign reading takes longer to answer. The
         * farmer saw a 504 while this went on, answered, and charged for an
         * answer nobody was shown. So the question is taken, the request ends
         * here, and the page asks after the answer (askJob) -- the job walk
         * the analyses and reports already use. Where the server cannot end a
         * request early (local Apache) it simply answers in line. */
        $job = \App\Models\AsAiAskJob::create([
            'userId' => $userId,
            'conversationId' => $conversation->id,
            'messageId' => $userMessage->id,
            'status' => 'pending',
        ]);
        $work = fn () => $this->answerTurn($request, $settings, $conversation, $userMessage, $wanted, $context, $prompt, $analysisCtx, $payerId, (int) $userId);
        if (function_exists('fastcgi_finish_request')) {
            ignore_user_abort(true);
            @set_time_limit(300);
            $taken = $this->json(true, 'Anee is thinking…', [
                'pending' => true,
                'job' => $job->id,
                'poll' => route('ai.ask.job', ['id' => $job->id]),
                'conversationId' => $conversation->id,
            ]);
            \App\Support\Mobile\Mobile::sentEarly($request, $taken);
            $taken->send();
            fastcgi_finish_request();
            $this->finishAskJob($job, $work);
            exit;
        }
        $this->finishAskJob($job, $work);

        return $this->askJob($job->id);
    }

    /**
     * The conversation still going on, to be picked up where it was left.
     *
     * Opening the chat used to start a clean one every time (the owner's
     * clean desk). A chat in the middle of a question is not a desk: asked
     * about his Realign reading, told to look at photos, the owner came back
     * a minute later to a stranger who remembered nothing (2026-09-30). So a
     * conversation with a turn in the last three hours is picked up; older
     * ones wait in the list, and the "New chat" button (?new=1) starts clean.
     * $scheduleId null means the personal page, which picks up any.
     */
    public static function liveConversation(int $userId, ?int $scheduleId): ?AiConversation
    {
        return AiConversation::active()
            ->where('userId', $userId)
            ->when($scheduleId, fn ($q) => $q->where('croppingScheduleId', $scheduleId))
            ->where('updated_at', '>=', now()->subHours(3))
            ->whereHas('messages', fn ($q) => $q->where('deleteStatus', 1))
            ->orderByDesc('updated_at')
            ->first();
    }

    /**
     * Where a question stands: still being answered, answered (the answer,
     * shaped exactly as ask() used to return it), or refused with why. A
     * refusal answers 200 with success false, so a page polling this can
     * tell "no" from a dropped line.
     */
    public function askJob(int $id)
    {
        $job = \App\Models\AsAiAskJob::where('id', $id)->where('userId', (int) Auth::id())->first();
        if (! $job) {
            return $this->json(false, 'That question is gone.', [], 404);
        }
        if ($job->status === 'pending') {
            // A job that has sat for ten minutes died with its worker.
            if ($job->created_at && $job->created_at->lt(now()->subMinutes(10))) {
                $job->update(['status' => 'failed', 'error' => 'Anee could not finish that one. Nothing was charged. Please ask again.']);
            } else {
                return $this->json(true, 'Anee is thinking…', ['pending' => true, 'job' => $job->id, 'conversationId' => $job->conversationId]);
            }
        }
        $payload = json_decode((string) $job->payload, true) ?: [];
        if ($job->status === 'failed') {
            return $this->json(false, $job->error ?: 'Anee could not answer that. Nothing was charged.', $payload + ['jobFailed' => true]);
        }

        return $this->json(true, 'Answered.', $payload);
    }

    /** Runs a question's answer and writes where it landed onto its job. */
    private function finishAskJob(\App\Models\AsAiAskJob $job, \Closure $work): void
    {
        try {
            $out = $work();
            $job->update($out['ok']
                ? ['status' => 'ready', 'payload' => json_encode($out['data'])]
                : ['status' => 'failed', 'error' => mb_substr((string) $out['message'], 0, 500), 'payload' => json_encode($out['data'] ?? [])]);
        } catch (\Throwable $e) {
            report($e);
            AiMessage::where('id', $job->messageId)->update(['deleteStatus' => 0]);
            $job->update(['status' => 'failed', 'error' => 'Something went wrong while Anee was answering. Nothing was charged. Please ask again.']);
        }
    }

    /**
     * The answer to one question: its photos read, the chat so far, the
     * model, the charge. Returns ['ok' => bool, 'message' => ..., 'data' => ...].
     */
    /** The crop the chat's season grows (its first lot's, else the season's), for reading a photo. */
    private function seasonCrop(AiConversation $conversation): ?string
    {
        $id = (int) ($conversation->croppingScheduleId ?? 0);
        if ($id < 1) {
            return null;
        }
        try {
            $lot = \App\Models\AsScheduleLot::where('croppingScheduleId', $id)->where('deleteStatus', 1)
                ->whereNotNull('crop')->where('crop', '!=', '')->orderBy('id')->value('crop');

            return $lot ?: (\App\Models\AsCroppingSchedule::whereKey($id)->value('cropType') ?: null);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function answerTurn(Request $request, AiSetting $settings, AiConversation $conversation, AiMessage $userMessage, array $wanted, string $context, string $prompt, string $analysisCtx, int $payerId, int $userId): array
    {
        $images = [];
        foreach ($wanted as $path => $gallerySid) {
            $loaded = $this->loadImage($userId, (string) $path, $gallerySid);
            if ($loaded === null) {
                $userMessage->update(['deleteStatus' => 0]);

                return ['ok' => false, 'message' => 'One of the attached photos could not be read. Remove it and try again.'];
            }
            $images[] = $loaded;
        }
        $image = $images ?: null;

        /* The rest of this chat, unless the farmer asked for a clean read.
         *
         * Memory inside one chat is what makes a chat a chat — "and for
         * corn?" has to mean something. But it is also the other thing that
         * quietly moves an answer, so it is a switch the farmer can see and
         * turn off for a question that should be judged on its own. */
        $history = $request->boolean('forget')
            ? []
            : $conversation->messages()
            ->where('id', '<', $userMessage->id)
            // reorder(), not orderByDesc(): the relation bakes ASC, and a
            // stacked DESC loses - the model was being briefed with the
            // conversation's OLDEST turns instead of its latest.
            ->reorder('id', 'desc')
            ->limit(self::HISTORY_TURNS)
            ->get()
            ->reverse()
            ->values();
        /* Everything the farmer attached in this chat keeps riding with it
         * (2026-09-30; it was only the newest, and only until a new one
         * came): a follow up ("and next to the report?") is read against all
         * of it. On its own turn while that turn is in the window, in a block
         * once it has scrolled out, and by name when too long to carry again
         * (AneeMemory::carried). Nothing, for a clean read. */
        $history = collect($history);
        $carry = $request->boolean('forget')
            ? ['turns' => [], 'block' => '']
            : \App\Support\AneeMemory::carried(
                $conversation->messages()->where('id', '<', $userMessage->id)->where('role', 'user')
                    ->whereNotNull('attachedContext')->where('attachedContext', '!=', '')
                    ->reorder('id', 'desc')->limit(12)->get(['id', 'attachedContext']),
                $history->map(fn ($m) => (int) $m->id)->all(),
                $analysisCtx
            );
        $history = $history
            ->map(fn ($m) => ['role' => $m->role, 'text' => (string) $m->content
                // An earlier question's photos, remembered as having been seen.
                . ($m->role === 'user' ? \App\Support\ModelImage::sawLine(count(is_array($m->imagePaths) ? $m->imagePaths : ($m->imagePath ? [$m->imagePath] : []))) : '')
                . (isset($carry['turns'][(int) $m->id]) ? "\n" . $carry['turns'][(int) $m->id] : '')])
            ->all();

        // A season's chat knows what Anee has already worked out for the
        // season: readings, reports, reviews, analyses (AneeMemory::season).
        $memory = $request->boolean('forget') ? '' : \App\Support\AneeMemory::seasonById($request->input('scheduleId'), $userId);

        /* This question's photos: looked at first by a reader told no causes, with the field catalogue's
         * causes that fit beside it (App\Support\PhotoLook, 2026-12-15), then said and weighed with the rest. */
        $look = \App\Support\PhotoLook::brief($this->ai, $settings, $images, $prompt, $this->seasonCrop($conversation), $userId, $payerId);
        $result = $this->ai->ask($settings, $history, $memory . $carry['block'] . $context . $look['block'] . \App\Support\ModelImage::lookLine(count($images)) . $prompt, $image);
        if ($result['ok'] ?? false) {
            // The look is part of the answer: its tokens are metered with it.
            $result['tokensIn'] = (int) $result['tokensIn'] + (int) $look['tokensIn'];
            $result['tokensOut'] = (int) $result['tokensOut'] + (int) $look['tokensOut'];
        }

        if (! $result['ok']) {
            // Nothing was produced, so nothing is charged.
            $userMessage->update(['deleteStatus' => 0]);

            return ['ok' => false, 'message' => $result['error']];
        }

        $charged = $this->credits->priceFor($settings, $result['tokensIn'], $result['tokensOut'], count($images));

        $answer = AiMessage::create([
            'conversationId' => $conversation->id,
            'role' => 'assistant',
            'content' => $result['text'],
            'tokensIn' => $result['tokensIn'],
            'tokensOut' => $result['tokensOut'],
            'creditsCharged' => $charged,
            'deleteStatus' => 1,
        ]);

        // The work is already done, so the charge lands even if it runs the
        // balance to zero — the pre-flight check above keeps that within a
        // credit or two of the estimate.
        $newBalance = $this->credits->chargeAllowingNegative(
            $payerId,
            $charged,
            'Question in "' . Str::limit($conversation->title, 60) . '"',
            $answer->id
        );

        // The first question names the conversation.
        if ($conversation->messages()->count() <= 2) {
            $conversation->update(['title' => Str::limit($prompt, 60)]);
        }
        $conversation->touch();

        return ['ok' => true, 'data' => [
            'conversationId' => $conversation->id,
            'conversationTitle' => $conversation->fresh()->title,
            // First answer in this session: the page adds it to its list of
            // chats there and then, rather than at the next page load.
            'conversationIsNew' => $conversation->messages()->count() <= 2,
            'answer' => [
                'id' => $answer->id,
                'content' => $result['text'],
                'creditsCharged' => $charged,
                'tokensIn' => $result['tokensIn'],
                'tokensOut' => $result['tokensOut'],
            ],
            'balance' => $newBalance,
        ]];
    }

    public function uploadImage(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:8192',
        ], [
            'image.required' => 'Pick a photo first.',
            'image.mimes' => 'Use a JPG, PNG or WebP photo.',
            'image.max' => 'That photo is too big. The limit is 8 MB.',
        ]);
        if ($validator->fails()) {
            return $this->json(false, $validator->errors()->first(), ['errors' => $validator->errors()], 422);
        }

        // Shrunk on arrival as well as in the browser: see ModelImage::shrinkUpload.
        $file = \App\Support\ModelImage::shrinkUpload($request->file('image'));
        $ext = UploadHelper::safeExtension($file, ['jpg', 'jpeg', 'png', 'webp']);
        $stem = Str::uuid()->toString();
        // Namespaced per client, which is also what stops one client reading
        // another's photo back through `imagePath`.
        $dir = 'ai-photos/' . Auth::id();

        try {
            // Through MediaStore so a photo the AI was asked about is still
            // there tomorrow — and visible in the mother app with the rest.
            $stored = \App\Support\MediaStore::putFile($file, 'ai-photos', Auth::id());
            if ($stored === null) {
                throw new \RuntimeException('Upload failed.');
            }
        } catch (\Throwable $e) {
            return $this->json(false, 'Photo upload failed: ' . $e->getMessage(), [], 500);
        }

        /* And into the Gallery, where a photograph of this farm belongs.
         *
         * By reference: the row points at the file the chat is already
         * holding, so the picture exists once on disk however many places
         * show it. Into the season's gallery when the question was asked
         * inside one, and into the global gallery when it was not. */
        $this->fileInGallery($stored, (int) $request->input('scheduleId'));

        return $this->json(true, 'Photo attached.', [
            'path' => $stored,
            'url' => \App\Support\MediaStore::url($stored),
        ]);
    }

    /**
     * Put a chat's photo in the Gallery, once.
     *
     * Quiet on failure by design: a gallery row is a convenience, and a
     * farmer standing in a field waiting to ask a question should not be
     * told their photo failed because a second table was busy.
     */
    private function fileInGallery(string $path, int $scheduleId = 0): void
    {
        try {
            $userId = (int) Auth::id();
            // The season's gallery when the question was asked inside one and
            // the farm actually owns it; the global gallery otherwise.
            $sid = 0;
            if ($scheduleId > 0) {
                $sid = (int) (AsCroppingSchedule::active()->forClient($userId)
                    ->where('id', $scheduleId)->value('id') ?? 0);
            }

            $exists = \App\Models\AsGalleryImage::where('path', $path)
                ->where('userId', $userId)
                ->exists();
            if ($exists) {
                return;
            }

            \App\Models\AsGalleryImage::create([
                // Loose in the gallery rather than in an album: the column has
                // no default, and a photo taken to ask a question has not been
                // filed anywhere yet by definition.
                'albumId' => 0,
                'croppingScheduleId' => $sid,
                'userId' => $userId,
                'path' => $path,
                // Whose errand this picture was on. The caption is what a
                // person reads in the Gallery under a photo they may not
                // remember taking.
                'caption' => 'Asked ' . (AiSetting::current()?->assistantName ?: 'Anee'),
                'deleteStatus' => 1,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Attach a picture the app is already showing.
     *
     * "Ask the AI about this" needs the photo in the asker's own ai-photos
     * folder, because that prefix is the only thing stopping one account
     * reading another's attachments back through imagePath. A gallery photo
     * lives under the schedule instead, so it is copied rather than pointed
     * at — the copy is what makes the permission check meaningful.
     *
     * Only from the two hosts this app publishes from, for the same reason
     * the save route is fussy: an open fetcher is a way to make the server
     * read things on somebody else's behalf.
     */
    public function attachExisting(Request $request)
    {
        $url = (string) $request->input('url');
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return $this->json(false, 'Nothing to attach.', [], 422);
        }

        // Both from configuration, and deliberately NOT from the request. We
        // trust every proxy (the platform's address is not knowable in
        // advance) and set no trusted-host list, so getHost() is whatever the
        // caller put in Host or X-Forwarded-Host — an allowlist that asks the
        // caller which hosts are allowed is a fetcher that will read any URL
        // on the server's behalf. Every URL this app hands out is built from
        // one of these two anyway: the public disk's is APP_URL + /storage,
        // and the mother app's is MOTHER_APP_URL + /storage.
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $ours = array_filter([
            strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
            strtolower((string) parse_url((string) config('mother.url'), PHP_URL_HOST)),
        ]);
        if (! $ours || ! in_array($host, $ours, true)) {
            return $this->json(false, 'That file cannot be attached.', [], 403);
        }

        // The models take stills. A clip has to be asked about in words.
        // Asked of the shared list, off the path alone so a `?v=2` on the end
        // does not hide the extension — a private copy of this regex is how
        // .avi got treated as a photo everywhere it was written out.
        if (\App\Support\SeasonMedia::kindOf((string) parse_url($url, PHP_URL_PATH)) === 'video') {
            return $this->json(false, 'Anee reads photos, not videos. Take a screenshot of the video and ask about that.', [], 422);
        }

        try {
            $res = \Illuminate\Support\Facades\Http::timeout(30)->get($url);
            if (! $res->successful()) {
                throw new \RuntimeException('Could not read that file.');
            }
            $tmp = tempnam(sys_get_temp_dir(), 'aiimg');
            file_put_contents($tmp, $res->body());

            $mime = mime_content_type($tmp) ?: '';
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                @unlink($tmp);

                return $this->json(false, 'That is not a photo Anee can read.', [], 422);
            }

            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
            $file = new \Illuminate\Http\UploadedFile($tmp, 'attached.' . $ext, $mime, null, true);
            $stored = \App\Support\MediaStore::putFile($file, 'ai-photos', Auth::id());
            @unlink($tmp);

            if ($stored === null) {
                throw new \RuntimeException('Could not save a copy of that photo.');
            }
        } catch (\Throwable $e) {
            return $this->json(false, $e->getMessage() ?: 'Could not attach that photo.', [], 500);
        }

        return $this->json(true, 'Photo attached.', [
            'path' => $stored,
            'url' => \App\Support\MediaStore::url($stored),
        ]);
    }

    public function newConversation(Request $request)
    {
        $conversation = AiConversation::create([
            'userId' => Auth::id(),
            'croppingScheduleId' => $request->input('scheduleId') ?: null,
            'title' => 'New question',
            'deleteStatus' => 1,
        ]);

        return $this->json(true, 'New chat started.', ['conversationId' => $conversation->id]);
    }

    /** Rename a chat session (titles otherwise come from the first question). */
    public function renameConversation(Request $request)
    {
        $conversation = AiConversation::active()
            ->where('userId', Auth::id())
            ->where('id', $request->input('id'))
            ->first();

        if (! $conversation) {
            return $this->json(false, 'That chat was not found.', [], 404);
        }

        $title = trim((string) $request->input('title', ''));
        if ($title === '') {
            return $this->json(false, 'Give the chat a name.', [], 422);
        }

        $conversation->update(['title' => \Illuminate\Support\Str::limit($title, 60, '')]);

        return $this->json(true, 'Renamed.', ['title' => $conversation->fresh()->title]);
    }

    /**
     * The floating chat's doorway into the past: recent conversations as
     * JSON, because the float lives on pages that never render the AI
     * page's server-side history rail.
     */
    public function conversations()
    {
        $rows = AiConversation::active()
            ->where('userId', Auth::id())
            ->orderByDesc('updated_at')
            ->limit(20)
            ->get()
            ->map(fn ($c) => [
                'id' => (int) $c->id,
                'title' => $c->title ?: 'New question',
                'when' => $c->updated_at?->diffForHumans(),
            ])
            ->values();

        return $this->json(true, 'Conversations.', ['conversations' => $rows]);
    }

    /** One conversation replayed for the float — newest 60 turns, oldest first. */
    public function transcript(Request $request)
    {
        $conversation = AiConversation::active()
            ->where('userId', Auth::id())
            ->find((int) $request->query('conversationId'));
        if (! $conversation) {
            return $this->json(false, 'That chat is gone.', [], 404);
        }

        $messages = $conversation->messages()
            ->reorder('id', 'desc')
            ->limit(60)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($m) => [
                'role' => $m->role,
                'content' => (string) $m->content,
                'images' => collect((array) ($m->imagePaths ?: ($m->imagePath ? [$m->imagePath] : [])))
                    ->map(fn ($p) => \App\Support\MediaStore::url($p))
                    ->filter()
                    ->values(),
                'at' => $m->created_at?->format('g:i A'),
            ]);

        return $this->json(true, 'Transcript.', [
            'conversationId' => (int) $conversation->id,
            'title' => $conversation->title ?: 'New question',
            'messages' => $messages,
        ]);
    }

    /**
     * File a conversation into the schedule's notebook — on its own, or
     * titled onto one of the schedule's tasks. The transcript becomes a
     * note because that is where everything a season keeps ends up; the
     * task variant names the activity so the note reads as its record.
     */
    public function saveToNote(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'conversationId' => 'required|integer',
            'scheduleId' => 'required|integer',
            'activityId' => 'nullable|integer',
            // A day, when the chat belongs to one rather than to a job on it.
            'noteDate' => 'nullable|date',
            // The farmer names the note and may say why it was kept — the
            // transcript is the attachment, not the whole story.
            'title' => 'nullable|string|max:180',
            'description' => 'nullable|string|max:2000',
        ]);
        if ($validator->fails()) {
            return $this->json(false, $validator->errors()->first(), ['errors' => $validator->errors()], 422);
        }

        $conversation = AiConversation::active()
            ->where('userId', Auth::id())
            ->find((int) $request->input('conversationId'));
        if (! $conversation) {
            return $this->json(false, 'That chat is gone.', [], 404);
        }

        $schedule = AsCroppingSchedule::active()
            ->forClient(\App\Support\WorkerContext::effectiveOwnerId())
            ->where('id', (int) $request->input('scheduleId'))
            ->first();
        if (! $schedule) {
            return $this->json(false, 'That season is not yours to write to.', [], 404);
        }
        \App\Support\WorkerContext::enterSeason((int) $schedule->id);
        // Writing the notebook is the note right — the same line every other
        // door into the schedule's records draws for a worker.
        if (\App\Support\WorkerContext::activeGrant() && ! \App\Support\WorkerContext::canAddNotes()) {
            return $this->json(false, 'You are not allowed to add notes to this season.', [], 403);
        }

        $activity = null;
        if ($request->filled('activityId')) {
            $activity = \App\Models\AsScheduleActivity::query()
                ->where('croppingScheduleId', $schedule->id)
                ->find((int) $request->input('activityId'));
            if (! $activity) {
                return $this->json(false, 'That task is not in this season.', [], 404);
            }
        }

        $messages = $conversation->messages()->orderBy('id')->limit(120)->get();
        if ($messages->isEmpty()) {
            return $this->json(false, 'This chat is empty. Ask a question first.', [], 422);
        }

        $tech = AiSetting::current()?->assistantName ?: 'AI Technician';
        $html = '';
        if (filled($request->input('description'))) {
            $html .= '<p>' . nl2br(e(trim((string) $request->input('description')))) . '</p>';
        }
        if ($activity) {
            $when = $activity->targetDate
                ? \Illuminate\Support\Carbon::parse($activity->targetDate)->format('M j, Y')
                : 'no set date';
            $html .= '<p><em>Attached to the task "' . e($activity->activityTitle ?: 'Task') . '" (' . e($when) . ').</em></p>';
        } elseif ($request->filled('noteDate')) {
            // No task, but a day: said in the note, because a note filed
            // under a date and not saying so is a note about nothing.
            $html .= '<p><em>Kept for '
                . e(\Illuminate\Support\Carbon::parse($request->input('noteDate'))->format('M j, Y'))
                . '.</em></p>';
        }
        foreach ($messages as $m) {
            $who = $m->role === 'assistant' ? $tech : 'You';
            $cls = $m->role === 'assistant' ? 'color:#3d6823' : 'color:#1f2937';
            $html .= '<p><strong style="' . $cls . '">' . e($who) . ':</strong> '
                . nl2br(e((string) $m->content)) . '</p>';
        }

        $title = trim((string) $request->input('title'))
            ?: ('AI · ' . ($conversation->title ?: 'Conversation')
                . ($activity ? ' · ' . ($activity->activityTitle ?: 'Task') : ''));
        $note = \App\Models\AsScheduleNote::create([
            'croppingScheduleId' => $schedule->id,
            'userId' => (int) Auth::id(),
            'title' => mb_substr($title, 0, 180),
            'body' => \App\Support\HtmlSanitizer::rich($html),
            'media' => [],
            'deleteStatus' => 1,
        ]);

        return $this->json(true, $activity
            ? 'Saved this chat to the task, in the season notes.'
            : 'Saved this chat to the season notes.', ['noteId' => (int) $note->id]);
    }

    /**
     * File a conversation into Global Notes.
     *
     * The same act as saveToNote, without a season: a chat opened from the
     * homepage is not about one, and asking which notebook to put it in would
     * be asking the farmer to invent an answer. Global Notes is where the
     * things that belong to the farm rather than to one season already live.
     */
    public function saveToGlobalNote(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'conversationId' => 'required|integer',
            'title' => 'nullable|string|max:180',
            'description' => 'nullable|string|max:2000',
        ]);
        if ($validator->fails()) {
            return $this->json(false, $validator->errors()->first(), ['errors' => $validator->errors()], 422);
        }

        $conversation = AiConversation::active()
            ->where('userId', Auth::id())
            ->find((int) $request->input('conversationId'));
        if (! $conversation) {
            return $this->json(false, 'That chat is gone.', [], 404);
        }

        $messages = $conversation->messages()->orderBy('id')->limit(120)->get();
        if ($messages->isEmpty()) {
            return $this->json(false, 'This chat is empty. Ask a question first.', [], 422);
        }

        $tech = AiSetting::current()?->assistantName ?: 'AI Technician';
        $html = '';
        if (filled($request->input('description'))) {
            $html .= '<p>' . nl2br(e(trim((string) $request->input('description')))) . '</p>';
        }
        foreach ($messages as $m) {
            $who = $m->role === 'assistant' ? $tech : 'You';
            $cls = $m->role === 'assistant' ? 'color:#3d6823' : 'color:#1f2937';
            $html .= '<p><strong style="' . $cls . '">' . e($who) . ':</strong> '
                . nl2br(e((string) $m->content)) . '</p>';
        }

        $title = trim((string) $request->input('title'))
            ?: ('AI · ' . ($conversation->title ?: 'Conversation'));

        $note = \App\Models\AsScheduleNote::create([
            // The notebook that belongs to nobody's season. Named by the hub
            // that owns it, so the two can never drift apart.
            'croppingScheduleId' => \App\Http\Controllers\NotesHubController::GLOBAL_SCHEDULE_ID,
            'userId' => (int) Auth::id(),
            'title' => mb_substr($title, 0, 180),
            'body' => \App\Support\HtmlSanitizer::rich($html),
            'media' => [],
            'deleteStatus' => 1,
        ]);

        return $this->json(true, 'Saved to your Global Notes.', ['noteId' => $note->id]);
    }

    /**
     * The seasons a chat may be filed into, and what is on a given day.
     *
     * Two questions the "attach to a task" sheet asks, answered from one
     * door: with no date, the list of seasons; with one, that season's tasks
     * on it. Both scoped the way every other read on this controller is.
     */
    public function attachOptions(Request $request)
    {
        $userId = (int) Auth::id();
        $date = trim((string) $request->query('date'));
        $scheduleId = (int) $request->query('scheduleId');

        if (! $scheduleId) {
            return $this->json(true, 'Seasons.', [
                'schedules' => AsCroppingSchedule::active()->forClient($userId)
                    ->orderByDesc('id')->limit(60)->get()
                    ->map(fn ($s) => ['id' => $s->id, 'title' => $s->title])->all(),
            ]);
        }

        $schedule = AsCroppingSchedule::active()->forClient($userId)->find($scheduleId);
        if (! $schedule) {
            return $this->json(false, 'That season is not yours.', [], 404);
        }
        if (! $date || ! strtotime($date)) {
            return $this->json(true, 'Season.', ['tasks' => []]);
        }

        $day = date('Y-m-d', strtotime($date));
        $tasks = $schedule->activities()
            ->whereDate('targetDate', $day)
            ->reorder('id')
            ->limit(60)
            ->get()
            ->map(fn ($a) => ['id' => $a->id, 'title' => $a->activityTitle ?: 'Task'])
            ->all();

        return $this->json(true, 'Tasks.', ['tasks' => $tasks, 'date' => $day]);
    }

    public function deleteConversation(Request $request)
    {
        $conversation = AiConversation::active()
            ->where('userId', Auth::id())
            ->where('id', $request->query('id'))
            ->first();

        if (! $conversation) {
            return $this->json(false, 'That chat was not found.', [], 404);
        }

        $conversation->update(['deleteStatus' => 0]);

        return $this->json(true, 'Chat deleted.');
    }

    /** Pin this thread to a day or an activity of its schedule (or clear it). */
    public function linkConversation(Request $request)
    {
        $conversation = AiConversation::active()
            ->where('userId', Auth::id())
            ->where('id', $request->input('conversationId'))
            ->first();

        if (! $conversation) {
            return $this->json(false, 'That chat was not found.', [], 404);
        }

        $linkType = $request->input('linkType'); // 'date' | 'activity' | 'none'
        $conversation->linkedDate = null;
        $conversation->linkedActivityId = null;

        if ($linkType === 'date') {
            $date = $request->input('linkedDate');
            if (! $date || ! strtotime($date)) {
                return $this->json(false, 'Pick a day.', [], 422);
            }
            $conversation->linkedDate = date('Y-m-d', strtotime($date));
        } elseif ($linkType === 'activity') {
            $activity = $conversation->croppingScheduleId
                ? \App\Models\AsScheduleActivity::where('id', (int) $request->input('linkedActivityId'))
                    ->where('croppingScheduleId', $conversation->croppingScheduleId)->first()
                : null;
            if (! $activity) {
                return $this->json(false, 'That task is not part of this season.', [], 422);
            }
            $conversation->linkedActivityId = $activity->id;
        }

        $conversation->save();
        $conversation->loadMissing('linkedActivity');

        return $this->json(true, $linkType === 'none' ? 'Link removed.' : 'Chat linked.', [
            'linkLabel' => $conversation->link_label,
            'linkedDate' => $conversation->linkedDate?->format('Y-m-d'),
            'linkedActivityId' => $conversation->linkedActivityId,
        ]);
    }

    // ------------------------------------------------------------------

    /** Fold the pinned day/activity into the plan preamble sent to the model. */
    private function applyLinkContext(string $context, ?AiConversation $conversation): string
    {
        $focus = $this->linkFocusText($conversation);
        if ($focus === '') {
            return $context;
        }
        if ($context === '') {
            return $focus . "\n\nQuestion: ";
        }

        return str_replace("\n\nQuestion: ", "\n" . $focus . "\n\nQuestion: ", $context);
    }

    private function linkFocusText(?AiConversation $conversation): string
    {
        if (! $conversation) {
            return '';
        }
        if ($conversation->linkedActivityId && ($a = $conversation->linkedActivity)) {
            if (\App\Support\WorkerDays::hiddenForViewer((int) $a->croppingScheduleId, $a->targetDate)) {
                return '';
            }
            $when = $a->targetDate ? \Illuminate\Support\Carbon::parse($a->targetDate)->format('M j, Y') : 'no set date';
            $desc = trim(strip_tags((string) $a->description));
            $t = 'This thread is focused on the activity "' . ($a->activityTitle ?: 'Activity') . '" (scheduled ' . $when . ').';
            if ($desc !== '') {
                $t .= ' Details: ' . Str::limit($desc, 400) . '.';
            }

            return $t;
        }
        if ($conversation->linkedDate && $conversation->schedule) {
            $day = $conversation->linkedDate->format('Y-m-d');
            if (\App\Support\WorkerDays::hiddenForViewer((int) $conversation->schedule->id, $day)) {
                return '';
            }
            $titles = $conversation->schedule->activities
                ->filter(fn ($a) => $a->targetDate && \Illuminate\Support\Carbon::parse($a->targetDate)->format('Y-m-d') === $day)
                ->pluck('activityTitle')->filter()->take(12)->implode('; ');
            $t = 'This thread is focused on ' . $conversation->linkedDate->format('M j, Y') . '.';
            if ($titles !== '') {
                $t .= ' Activities that day: ' . $titles . '.';
            }

            return $t;
        }

        return '';
    }

    private function resolveConversation(Request $request, int $userId, bool $createIfMissing = false): ?AiConversation
    {
        // The AI now lives inside a schedule, so conversations are scoped to it —
        // one schedule's chat history never bleeds into another's.
        $scheduleId = $request->input('scheduleId') ?? $request->query('scheduleId');
        $id = $request->input('conversationId') ?? $request->query('c');

        $base = fn () => AiConversation::active()->where('userId', $userId)
            ->when($scheduleId, fn ($q) => $q->where('croppingScheduleId', $scheduleId));

        if ($id) {
            $found = $base()->where('id', $id)->first()
                // A chat from the personal page that has a season's plan
                // attached partway: still the same chat. The scope filter
                // missed it, and the question began a new one with no memory
                // of the turns before it.
                ?? ($scheduleId ? AiConversation::active()->where('userId', $userId)->where('id', $id)->whereNull('croppingScheduleId')->first() : null);
            if ($found) {
                return $found;
            }
        }

        /* No chat named, and something is about to be written: this is a new
         * session.
         *
         * Adopting the newest thread instead is what glued every chat this
         * account had ever had into one. Open the floating technician, ask
         * one thing, and the answer arrived on the end of a conversation
         * from last week -- with last week's turns briefed to the model, so
         * it answered about a plan nobody had mentioned. Each opening is its
         * own session; the last one is not lost, it is in the list. */
        if ($createIfMissing) {
            return AiConversation::create([
                'userId' => $userId,
                'croppingScheduleId' => $scheduleId ?: null,
                'title' => 'New question',
                'deleteStatus' => 1,
            ]);
        }

        // Only a reader gets here -- a transcript or a save asked for without
        // an id -- and for those the newest thread is the one meant.
        return $base()->orderByDesc('updated_at')->first();
    }

    /**
     * The AI Technician scoped to one cropping schedule (an in-shell module).
     * Same chat + endpoints as the standalone page, but history is this
     * schedule's only, and the plan context is always attached.
     */
    public function schedulePage(Request $request)
    {
        $userId = Auth::id();
        // The farm pays, not whoever is typing — see aiPayer().
        $payerId = (int) $this->aiPayer()->id;
        // Resolved against the farm being worked, not the account doing the
        // working: under a worker's own id a boss's schedule is invisible, and
        // the page answered "no such schedule" when the truth is "not yours".
        $schedule = AsCroppingSchedule::active()
            ->forClient(\App\Support\WorkerContext::effectiveOwnerId())
            ->where('id', $request->query('id'))
            ->first();
        if (! $schedule) {
            abort(404);
        }
        \App\Support\WorkerContext::enterSeason((int) $schedule->id);
        // The day and task pickers on this page name the plan: a worker gets it without the days still being planned.
        if (\App\Support\WorkerDays::appliesToViewer()) {
            $schedule->loadMissing('activities');
            \App\Support\WorkerDays::trimSchedule($schedule);
        }
        // Whether a worker may be here is their owner's answer, given per
        // person in the Workers module and asked by WorkerModuleAccess for
        // every ai.* route -- including this one.

        $settings = AiSetting::current();
        // A fresh session unless one was asked for by id: opening the module
        // used to resume the latest thread, and the owner wants a clean desk —
        // the old chats wait behind "Recent chats".
        $conversation = $request->filled('c')
            ? $this->resolveConversation(
                $request->merge(['scheduleId' => $schedule->id]),
                $userId
            )
            : ($request->boolean('new') ? null : self::liveConversation((int) $userId, (int) $schedule->id));
        $conversation?->loadMissing('linkedActivity');

        /* Where Back goes: a named origin (?from=dashboard, the tip of the
         * day there) or a path on this site; anything else is the hub. See
         * App\Support\BackTo — a `from` that can be anything is an open
         * redirect wearing a back arrow. */
        $view = [
            'backTo' => \App\Support\BackTo::url(route('sm.hub', ['id' => $schedule->id]), $schedule->id),
            'aiGone' => $this->goneShots($conversation
                ? $conversation->messages()->reorder('id', 'desc')->limit(60)->get()
                : collect()),
            'schedule' => $schedule,
            'settings' => $settings,
            'balance' => $this->credits->balance($payerId),
            'aiUnlimited' => $this->credits->unlimited($payerId),
            'aiPayerIsMe' => $payerId === (int) $userId,
            // What the "This season's plan" switch would add to a question.
            'planTokens' => $this->planTokenCost($schedule->id, $userId),
            'conversation' => $conversation,
            'messages' => $conversation
                // Newest sixty, oldest first. The relation is every turn the
                // thread has ever had, markdown-rendered — a season of daily
                // questions was arriving as one document. Sixty covers what a
                // person scrolls back through; the full history is still in
                // the row for anything that ever needs it.
                ? $conversation->messages()->reorder('id', 'desc')->limit(60)->get()->reverse()->values()
                : collect(),
            'conversations' => AiConversation::active()
                ->where('userId', $userId)
                ->where('croppingScheduleId', $schedule->id)
                ->with('linkedActivity')
                ->orderByDesc('updated_at')
                ->limit(30)
                ->get(),
        ];

        return \App\Support\Mobile\Mobile::on($request) ? \App\Support\Mobile\MobileScreens::chat($view) : view('sm.ai', $view);
    }

    /**
     * The plan itself, attached on purpose.
     *
     * scheduleContext() below is a label — crop, variety, lots — and it is
     * what a chat bound to a season carries in the background. This is what
     * the farmer means by "read my plan first": the work itself, in order,
     * with what is done and what is still ahead. It is only ever built when
     * somebody attached it, because it is long enough to be worth credits.
     *
     * Capped hard. A season with three hundred activities is not a preamble,
     * and the tail of it is the part least likely to bear on the question.
     */
    private function planContext($scheduleId, int $userId): string
    {
        $schedule = $this->planFor($scheduleId, $userId);
        if (! $schedule) {
            return '';
        }

        /* The whole season, not a list of titles.
         *
         * What a farmer means by "attach this season" is everything: where
         * each lot stands in its own calendar today, what has actually been
         * done since the first entry, what was written down along the way,
         * who is on the team, and what is in the store. SeasonContext gathers
         * all of that once per change and hands it over compiled, so a
         * question pays for one lookup rather than six modules of queries.
         */
        return \App\Support\SeasonContext::text($schedule);
    }

    /**
     * Roughly how many input tokens attaching this plan would add.
     *
     * The switch on the composer is not free: it sends the season — its crop,
     * its lots, and every activity on it up to the cap — in front of the
     * question, and the model is billed for every word of it. A farmer
     * turning it on deserves to see the price move before they press send,
     * not after.
     *
     * Four characters to the token is the usual rule of thumb and it is
     * close enough for a quote; the charge itself is always the provider's
     * own count, taken after the answer comes back.
     */
    public function planTokenCost($scheduleId, int $userId): int
    {
        $text = $this->planContext($scheduleId, $userId);

        return $text === '' ? 0 : (int) ceil(mb_strlen($text) / 4);
    }

    /** The plan a caller may attach, or null. */
    private function planFor($scheduleId, int $userId): ?AsCroppingSchedule
    {
        $scheduleId = (int) $scheduleId;

        return $scheduleId
            ? AsCroppingSchedule::active()->forClient($userId)->where('id', $scheduleId)->first()
            : null;
    }

    /** The plan's activities, newest first — what a question is most likely about. */
    private function planActivities(AsCroppingSchedule $schedule)
    {
        // The relation, not the table: activities are versioned, and every
        // past edit of the plan is still in there. A bare query hands back
        // the same job once per version.
        return $schedule->activities()
            ->reorder('targetDate', 'desc')
            ->orderByDesc('id')
            ->limit(self::PLAN_MAX_ROWS + 1)
            ->get();
    }

    /**
     * What attaching this plan would cost, before it is attached.
     *
     * The composer prices a question as it is typed; a plan is by far the
     * biggest thing that can join one, so it cannot be guessed at from the
     * page. Asked here, from the same builder the question will use.
     */
    public function planPreview(Request $request)
    {
        $userId = (int) Auth::id();
        $schedule = $this->planFor($request->query('scheduleId'), $userId);
        if (! $schedule) {
            return $this->json(false, 'That season could not be found.', [], 404);
        }

        $text = $this->planContext($schedule->id, $userId);
        // The same rule the credit service uses: about four characters a token.
        $tokens = (int) ceil(mb_strlen($text) / 4);

        return $this->json(true, 'Plan measured.', [
            'id' => (int) $schedule->id,
            'title' => (string) $schedule->title,
            'activities' => $this->planActivities($schedule)->count(),
            'tokens' => $tokens,
        ]);
    }

    /** A short factual preamble about the plan the question is about. */
    private function scheduleContext($scheduleId, int $userId): string
    {
        if (! $scheduleId) {
            return '';
        }

        $schedule = AsCroppingSchedule::active()->forClient($userId)->where('id', $scheduleId)->first();
        if (! $schedule) {
            return '';
        }

        $schedule->load('lots');
        $lots = $schedule->lots
            ->map(fn ($l) => trim($l->lotName . ' (' . rtrim(rtrim((string) $l->lotSize, '0'), '.') . ' ' . $l->lotSizeUnit . ')'))
            ->implode(', ');

        $bits = array_filter([
            'Crop: ' . ($schedule->cropType ?: 'not set'),
            // What the records know of the variety (2026-10-18), in one line, never its source.
            $schedule->cropVariety ? 'Variety: ' . $schedule->cropVariety . (($vf = \App\Support\VarietyBook::factsLine((string) $schedule->cropType, (string) $schedule->cropVariety)) !== '' ? ' (known: ' . $vf . ')' : '') : null,
            $lots ? 'Lots: ' . $lots : null,
        ]);

        // Reference, not premise: told as "the question is about this plan",
        // the model dressed every answer in the schedule's assumptions — the
        // farmer asked about a weed and heard about their rice at 25 DAS.
        return "Background on the farmer's cropping plan \"{$schedule->title}\", for reference only: "
            . implode('. ', $bits) . '. '
            . 'Use it only if the question is clearly about this plan; never assume the question '
            . 'refers to this plan, its crop, or its conditions — if that matters and is unclear, ask.'
            . "\n\nQuestion: ";
    }

    /**
     * Read an uploaded photo back for the provider call. The path is forced
     * into the caller's own folder, so a tampered `imagePath` cannot reach
     * another client's photo or anywhere else on disk.
     */
    private function loadImage(int $userId, string $path, ?int $galleryScheduleId = null): ?array
    {
        // A photo kept by the mother app is fetched over HTTP; one kept here
        // is read off the disk. Either way the folder rule holds: the path
        // must be inside this client's own folder, remote marker and all.
        // MediaStore files everything under an app-level `anisystem/` folder
        // (local and remote alike), so both shapes are this client's own —
        // checking only the bare one is how attached photos were silently
        // dropped before they ever reached the model.
        $bare = \App\Support\MediaStore::isRemote($path)
            ? substr($path, strlen(\App\Support\MediaStore::REMOTE_PREFIX))
            : $path;
        $owned = ! str_contains($bare, '..')
            && (str_starts_with($bare, 'ai-photos/' . $userId . '/')
                || str_starts_with($bare, 'anisystem/ai-photos/' . $userId . '/'));
        // Not the asker's own AI folder: the one other door is a REFERENCE to
        // season media the asker can already see. Attaching used to copy the
        // file at attach time — a download and a re-upload through the mother
        // app before a word was typed, which is the slowness the owner asked
        // about. A reference costs nothing until send, and the allowlist is
        // exactly what the picker offered.
        if (! $owned && ! ($galleryScheduleId && $this->galleryAllows($galleryScheduleId, $path))) {
            return null;
        }

        if (\App\Support\MediaStore::isRemote($path)) {
            $url = \App\Support\MediaStore::url($path);
            try {
                $res = \Illuminate\Support\Facades\Http::timeout(15)->get($url);
                if (! $res->successful()) {
                    return null;
                }

                return \App\Support\ModelImage::fit($res->body(), $res->header('Content-Type') ?: 'image/jpeg');
            } catch (\Throwable $e) {
                return null;
            }
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $mime = $disk->mimeType($path) ?: 'image/jpeg';
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        return \App\Support\ModelImage::fit($disk->get($path), $mime);
    }

    /** Season-media paths per schedule, built once per request. */
    private array $galleryPaths = [];

    /**
     * Whether this path is on the named schedule's own media list — the same
     * list the picker offered, resolved by the same URL-to-path inverse. The
     * schedule must be reachable by the asker (their own, or their boss's
     * with a grant) before its list says anything at all.
     */
    private function galleryAllows(int $scheduleId, string $path): bool
    {
        if (! array_key_exists($scheduleId, $this->galleryPaths)) {
            $schedule = AsCroppingSchedule::active()
                ->forClient(\App\Support\WorkerContext::effectiveOwnerId())
                ->find($scheduleId);
            $this->galleryPaths[$scheduleId] = $schedule
                ? collect(\App\Support\SeasonMedia::all($schedule))
                    ->flatMap(fn ($m) => [
                        \App\Support\MediaStore::pathFromUrl($m['url'] ?? null),
                        \App\Support\MediaStore::pathFromUrl($m['posterUrl'] ?? null),
                    ])
                    ->filter()
                    ->values()
                    ->all()
                : [];
        }

        return in_array($path, $this->galleryPaths[$scheduleId], true);
    }

    private function json(bool $ok, string $message, array $data = [], int $status = 200)
    {
        return response()->json(['success' => $ok, 'message' => $message, 'data' => $data], $status);
    }
}
