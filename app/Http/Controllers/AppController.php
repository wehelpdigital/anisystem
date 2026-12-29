<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\Request;

class AppController extends Controller
{
    public function dashboard(Request $request, NotificationService $notifications)
    {
        $user = $request->user();

        // Keep the expiry reminder current whenever the client lands here.
        $notifications->syncExpiryReminder($user);

        $subscription = $user->currentSubscription();

        // Whose farm this dashboard is about. A worker who has switched into
        // a boss's account was still shown their OWN schedules here — cards
        // for a farm the session was no longer looking at, every one of which
        // 404'd when tapped, because the modules resolve schedules against the
        // effective owner and these ids belonged to somebody else's context.
        $ownerId = \App\Support\WorkerContext::effectiveOwnerId();
        /* Only ARCHIVED seasons leave the home screen — a closed season
         * stays in sight with its reports one tap away, until the owner
         * archives it on purpose. Everything on this dashboard reads through
         * this, so the counts, the shelf and "open today's board" all agree. */
        $schedulesQ = fn () => \App\Models\AsCroppingSchedule::active()->forClient($ownerId)->onShelf();

        $scheduleCount = $schedulesQ()->count();

        // This shelf is about the season being farmed now, so it is scoped to
        // the calendar year rather than to a rolling window: a plan belongs
        // here when it has an activity dated in this year. A plan made this
        // year that has not been filled in yet counts too — it is the one
        // most likely to be opened next, and hiding a season the day it is
        // created reads as if it failed to save.
        $scheduleIds = $schedulesQ()->pluck('id')->all();
        $activeVersionIds = \App\Models\AsScheduleActivityVersion::active()
            ->whereIn('croppingScheduleId', $scheduleIds ?: [-1])
            ->where('isActive', 1)
            ->pluck('id')->all();
        $today = \Illuminate\Support\Carbon::today('Asia/Manila');
        $year = (int) $today->year;

        $thisYearIds = \App\Models\AsScheduleActivity::active()
            ->whereIn('versionId', $activeVersionIds ?: [-1])
            ->where('isDraft', 0)
            ->where('isHidden', 0)
            ->whereNotNull('targetDate')
            ->whereBetween('targetDate', [$year . '-01-01', $year . '-12-31'])
            ->distinct()
            ->pluck('croppingScheduleId')
            ->all();

        $bareThisYearIds = $schedulesQ()
            ->whereYear('created_at', $year)
            ->whereNotIn('id', $thisYearIds ?: [-1])
            ->whereDoesntHave('activities')
            ->pluck('id')
            ->all();

        $activeScheduleIds = array_values(array_unique(array_merge($thisYearIds, $bareThisYearIds)));

        // Quick view: what's happening today across my schedules, or the nearest
        // upcoming day if nothing is due today. (Active versions + today are
        // already resolved above for the active-schedule filter.)
        $upcoming = \App\Models\AsScheduleActivity::active()
            ->whereIn('versionId', $activeVersionIds ?: [-1])
            ->where('isDraft', 0)
            ->where('isHidden', 0)
            ->whereNotNull('targetDate')
            ->whereDate('targetDate', '>=', $today->toDateString())
            ->orderBy('targetDate')
            ->orderBy('sequenceOrder')
            ->limit(60)
            // Enough to make a task card worth looking at: what kind of work
            // it is, how urgent, how long, and which ground it is on.
            ->with(['lots:as_schedule_lots.id,lotName'])
            ->withCount('workers')
            ->get(['id', 'croppingScheduleId', 'activityTitle', 'targetDate', 'targetEndDate',
                'timeRequired', 'activityType', 'priority']);
        // A worker is not shown the days still being planned (WorkerDays).
        if (\App\Support\WorkerDays::appliesToViewer()) {
            $upcoming = $upcoming->reject(fn ($a) => \App\Support\WorkerDays::isHidden((int) $a->croppingScheduleId, $a->targetDate))->values();
        }
        // Per-schedule quick view: for each schedule, the activities due
        // TODAY and TOMORROW, each day its own strip (the owner's rule,
        // 2026-09-15: the shelf is about the next two days, nothing further).
        // Keyed by schedule id so each card can show its own strips.
        $tomorrow = $today->copy()->addDay();
        $scheduleNext = [];
        foreach ($upcoming->groupBy('croppingScheduleId') as $sid => $acts) {
            $days = [];
            foreach ([[$today, 'Today', true], [$tomorrow, 'Tomorrow', false]] as [$on, $label, $isToday]) {
                $same = $acts->filter(fn ($a) => $a->targetDate && $a->targetDate->isSameDay($on))->values();
                if ($same->isNotEmpty()) {
                    $days[] = [
                        'date' => $on,
                        'label' => $label,
                        'isToday' => $isToday,
                        'daysAway' => $isToday ? 0 : 1,
                        'activities' => $same,
                        'moreCount' => max(0, $same->count() - 3),
                    ];
                }
            }
            if (! $days) {
                continue;
            }
            // The first day doubles as the card's headline facts.
            $scheduleNext[(int) $sid] = $days[0] + ['days' => $days];
        }

        /* The day in one line at the top of the dashboard (2026-11-25, the owner: "fix the presentation of
         * dashboard inside anee to make it easier to understand"): the tasks due today and tomorrow across every
         * season, and on a quiet two days the next task ahead, so the home screen always answers "what now?". */
        $dueToday = $upcoming->filter(fn ($a) => $a->targetDate && $a->targetDate->isSameDay($today))->count();
        $dueTomorrow = $upcoming->filter(fn ($a) => $a->targetDate && $a->targetDate->isSameDay($tomorrow))->count();
        $nextAhead = null;
        if ($dueToday + $dueTomorrow === 0 && ($first = $upcoming->first())) {
            $nextAhead = [
                'title' => (string) $first->activityTitle,
                'date' => $first->targetDate,
                'scheduleId' => (int) $first->croppingScheduleId,
                'schedule' => (string) $schedulesQ()->whereKey($first->croppingScheduleId)->value('title'),
            ];
        }

        /* The dashboard shelf shows ONLY the seasons with work on the board
         * today or tomorrow — a quiet two days means no shelf at all (the
         * schedules page still lists everything). scheduleNext above already
         * read every active season's coming days, so this is a filter, not a
         * query. */
        $todayIds = array_keys($scheduleNext);

        // Most recently worked on, first.
        //
        // A season's own row barely changes — a title, a status — while the
        // work happens in its activities, so ordering by the schedule's
        // updated_at put a plan edited all morning below one renamed in
        // March. The shelf reads the later of the two.
        $latestSchedules = $schedulesQ()
            ->whereIn('id', $todayIds ?: [-1])
            ->select('as_cropping_schedules.*')
            ->selectRaw('GREATEST(
                as_cropping_schedules.updated_at,
                COALESCE((SELECT MAX(a.updated_at)
                            FROM as_schedule_activities a
                           WHERE a.croppingScheduleId = as_cropping_schedules.id
                             AND a.deleteStatus = 1), as_cropping_schedules.updated_at)
            ) as lastTouchedAt')
            ->orderByDesc('lastTouchedAt')
            ->limit(4)
            ->get();

        // Which of the shown schedules have a lot with a geocodeable address —
        // so the dashboard knows whether to show a weather widget or a prompt.
        $latestSchedules->load(['lots' => fn ($q) => $q->select('id', 'croppingScheduleId', 'locTown', 'locProvince', 'crop')]);
        /* The crops growing on each season, as the schedules page draws them
         * on its covers: one icon per distinct crop, at most three. */
        $scheduleCrops = $latestSchedules->mapWithKeys(function ($s) {
            $icons = [];
            foreach ($s->lots as $lot) {
                $icons[\App\Support\CropStages::icon($lot->crop)] = true;
            }

            return [$s->id => array_slice(array_keys($icons), 0, 3)];
        });
        $scheduleHasLocation = $latestSchedules->mapWithKeys(fn ($s) => [
            $s->id => $s->lots->contains(fn ($l) => filled($l->geocode_query)),
        ])->all();

        // Every on-shelf season, for the Global & Quick Tools schedule picker.
        $allSchedules = $schedulesQ()->orderByDesc('id')->get(['id', 'title']);

        // Credits belong to whoever owns the farm on screen — a worker spends
        // the boss's purse, so the number they read must be the boss's too.
        $aiPayerId = \App\Support\WorkerContext::effectiveOwnerId();
        $aiBalance = app(\App\Services\AiCreditService::class)->balance($aiPayerId);

        \App\Support\TechBlog::syncIfStale();
        // The farm news roundups have their own card, What's New in
        // Agriculture (the owner, 2026-10-07); the blog band keeps the rest.
        $roundupPageIds = \App\Models\AsSitePage::where('section', 'blog')->where('kind', 'roundup')->pluck('id')->all();
        $latestBlog = \App\Models\AsCommunityBlogPost::active()
            ->published()
            ->when($roundupPageIds, fn ($q) => $q->where(fn ($w) => $w->whereNull('sitePageId')->orWhereNotIn('sitePageId', $roundupPageIds)))
            ->orderByDesc('publishedAt')
            ->orderByDesc('id')
            ->limit(6)
            ->get();
        $latestNews = null;
        // The What's New window (2026-11-30): the newest roundups under the latest one, and their days for the
        // number on its icon.
        $newsList = $roundupPageIds
            ? \App\Models\AsCommunityBlogPost::active()->published()->whereIn('sitePageId', $roundupPageIds)
                ->orderByDesc('publishedAt')->orderByDesc('id')->limit(8)->get(['id', 'title', 'publishedAt'])
            : collect();
        if ($roundupPageIds) {
            $newsPost = \App\Models\AsCommunityBlogPost::active()->published()->whereIn('sitePageId', $roundupPageIds)
                ->orderByDesc('publishedAt')->orderByDesc('id')->first();
            $newsPage = $newsPost ? \App\Models\AsSitePage::find($newsPost->sitePageId) : null;
            if ($newsPost && $newsPage) {
                $blocks = collect((array) $newsPage->blocks);
                $latestNews = [
                    'post' => $newsPost,
                    // The day it went out (daily roundups since 2026-10-12, dated today).
                    'range' => $newsPost->publishedAt ? $newsPost->publishedAt->copy()->timezone('Asia/Manila')->format('F j, Y')
                        : preg_replace('/^(This roundup covers|Farm news for)\s+/i', '', (string) ($blocks->firstWhere('type', 'callout')['title'] ?? '')),
                    'stories' => $blocks->filter(fn ($b) => ($b['type'] ?? '') === 'heading' && (int) ($b['level'] ?? 2) === 3)->pluck('text')->take(5)->values()->all(),
                    'count' => $blocks->filter(fn ($b) => ($b['type'] ?? '') === 'heading' && (int) ($b['level'] ?? 2) === 3)->count(),
                ];
            }
        }


        // The phone app's home screen: the same day, drawn by the app (App\Support\Mobile\MobileScreens).
        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileScreens::home(compact('user', 'subscription', 'scheduleCount', 'dueToday', 'dueTomorrow', 'nextAhead', 'latestSchedules', 'scheduleCrops', 'scheduleNext', 'latestBlog', 'latestNews', 'newsList'));
        }

        $meId = (int) $user->id;

        // The Community closed for now (App\Support\Community, 2026-11-24): its feed and discussions are not drawn,
        // so they are not asked for either.
        $latestDiscussions = collect();
        $connectedWall = collect();
        $wallFollowing = [];
        $wallSaved = [];
        $friendIds = [];
        if (\App\Support\Community::open()) {
        // Community — latest discussion posts from the groups I belong to,
        // loaded like the wall (with replies + reactions) so the dashboard can
        // render the real post card + inline reply box.
        $myGroupIds = \App\Models\CommunityGroupMember::where('userId', $meId)
            ->where('deleteStatus', 1)
            ->pluck('groupId')
            ->all();
        $latestDiscussions = \App\Models\CommunityGroupPost::active()
            ->whereIn('groupId', $myGroupIds ?: [-1])
            ->with(['author', 'group', 'replies.author'])
            ->orderByDesc('id')
            ->limit(3)
            ->get()
            ->filter(fn ($p) => $p->author && $p->group)
            ->values();
        \App\Models\CommunityReaction::attach($latestDiscussions, 'post', $meId);

        // Community — wall posts from me + my co-farmers (accepted connections),
        // with their comments + reactions for the full wall-style card. My own
        // posts are included so what I post from the dashboard composer shows up
        // here too (the same wall as /app/community and my profile wall).
        $friendIds = \App\Models\CommunityConnection::connectedIds($meId);
        $wallAuthorIds = array_values(array_unique(array_merge($friendIds, [$meId])));
        $connectedWall = \App\Models\CommunityWallPost::where('deleteStatus', 1)
            ->whereIn('authorUserId', $wallAuthorIds ?: [-1])
            ->where(fn ($q) => $q->where('isRestricted', 0)->orWhereNull('isRestricted'))
            ->with(['author', 'comments.author'])
            ->withCount('comments')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->filter(fn ($p) => $p->author && (int) $p->author->deleteStatus === 1)
            ->values();
        /* The homepage wall keeps the same promise the community wall makes:
         * whoever you follow does not go unheard, one post apiece, above the
         * co-farmer stream. Without this the same card on two pages disagreed
         * about whether you follow its author. */
        $social = app(\App\Services\CommunitySocialService::class);
        $wallFollowing = $social->followingIds($meId);
        $lifted = $social->latestFromFollowed($meId, $connectedWall->pluck('id')->all(), 3);
        if ($lifted->isNotEmpty()) {
            $lifted->loadCount('comments');
            \App\Models\CommunityReaction::attach($lifted, 'wallpost', $meId);
            $connectedWall = $lifted->concat($connectedWall)->take(6)->values();
        }
        /* A brand-new member has no co-farmers yet and follows nobody, and
         * an empty News Feed reads as a dead town. Fall back to the open
         * community wall — recent public posts, shuffled so the same five
         * don't greet every newcomer every morning. */
        if ($connectedWall->isEmpty()) {
            $connectedWall = \App\Models\CommunityWallPost::where('deleteStatus', 1)
                ->wallOnly()
                ->where(fn ($q) => $q->where('isRestricted', 0)->orWhereNull('isRestricted'))
                ->with(['author', 'comments.author'])
                ->withCount('comments')
                ->orderByDesc('id')
                ->limit(15)
                ->get()
                ->filter(fn ($p) => $p->author && (int) $p->author->deleteStatus === 1)
                ->shuffle()
                ->take(6)
                ->values();
        }
        $connectedWall->loadMissing('sharedPost');
        $wallSaved = $social->bookmarkedIds($meId);

        \App\Models\CommunityReaction::attach($connectedWall, 'wallpost', $meId);
        \App\Models\CommunityReaction::attach($connectedWall->flatMap->comments, 'wallcomment', $meId);

        /* The same introduction the community wall gives each author: where
         * they farm, what they do, who they farm with and how many follow
         * them. The card has always been able to draw it — nobody was
         * handing it the facts here, so the identical post said less on the
         * homepage than it did one page over. */
        $social->attachAuthorFacts($connectedWall, $meId);
        }

        // The chats with Anee left the dashboard (2026-11-30, the owner: "remove the chats with anee history"),
        // so they are not asked for.

        // Support — only surfaced when I have an unresolved (not closed) ticket.
        $openTickets = \App\Models\SupportTicket::where('userId', $meId)
            ->where('deleteStatus', 1)
            ->where('status', '!=', 'closed')
            ->orderByDesc('lastReplyAt')
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        // One thing worth knowing, chosen for whatever this grower's own crops
        // are doing today — held steady until tomorrow. It reads at the top of
        // the dashboard now, above the schedules: the first screen of the app
        // is where advice is actually read.
        $tip = \App\Support\FarmTips::forToday((int) $user->id, $latestSchedules->first());

        return view('app.dashboard', [
            'user' => $user,
            'tip' => $tip,
            'subscription' => $subscription,
            'scheduleCount' => $scheduleCount,
            'shelfYear' => $year,
            'latestSchedules' => $latestSchedules,
            'allSchedules' => $allSchedules,
            'scheduleCrops' => $scheduleCrops,
            'scheduleHasLocation' => $scheduleHasLocation,
            'aiBalance' => $aiBalance,
            // Super admins spend from a bottomless pocket — the sidebar
            // shows them an infinity, not a zero that looks like broke.
            'aiUnlimited' => app(\App\Services\AiCreditService::class)->unlimited($aiPayerId),
            'latestBlog' => $latestBlog,
            'latestNews' => $latestNews,
            'newsList' => $newsList,
            'scheduleNext' => $scheduleNext,
            'dueToday' => $dueToday,
            'dueTomorrow' => $dueTomorrow,
            'nextAhead' => $nextAhead,
            'latestDiscussions' => $latestDiscussions,
            'connectedWall' => $connectedWall,
            'followingIds' => $wallFollowing,
            'savedIds' => $wallSaved,
            'friendIds' => $friendIds,
            'openTickets' => $openTickets,
            // The chat with Anee is the Ani plan's since 2026-12-15.
            'canUseAi' => \App\Support\Tier::farmCan('chat'),
            // Her name and her face, for the section that introduces her. The
            // name is an admin's to change, so nothing hard-codes "Anee".
            'aiSettings' => \App\Models\AiSetting::current(),
        ]);
    }
}
