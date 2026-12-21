<?php

namespace App\Support;

use App\Models\AsCommunityBlogPost;
use App\Models\AsCroppingSchedule;
use App\Models\AsScheduleActivity;
use App\Models\AsScheduleActivityVersion;
use App\Models\AsSitePage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The numbers on the app's menus (2026-11-30, the owner: "if there are pending schedules or blog that has not been read
 * create an notification number as well in schedules and blog on the menus below").
 *
 * Schedules: the tasks due today on the farm's seasons that are not ticked done yet, the same seasons and versions the
 * dashboard reads, kept two minutes. Blog: the days the newest farm news roundups and Technician's Blog articles went
 * out, kept ten minutes for everybody; the page counts what this phone has not read (localStorage dashSeen:{uid}:news
 * and :blog, shared with the dashboard's What's New and Technician's Blog icons), so nothing is written per read.
 * Never throws: a menu without a number is still a menu.
 */
final class MenuBadges
{
    public static function tasksDueToday(): int
    {
        try {
            $ownerId = (int) WorkerContext::effectiveOwnerId();
            if ($ownerId <= 0) {
                return 0;
            }
            $today = Carbon::today('Asia/Manila')->toDateString();

            // A worker's number leaves out the days kept from them (WorkerDays), so it is kept apart from the owner's.
            $forWorker = WorkerDays::appliesToViewer();

            return (int) Cache::remember('menu.due.' . $ownerId . '.' . $today . ($forWorker ? '.w' : ''), 120, function () use ($ownerId, $today, $forWorker) {
                $ids = AsCroppingSchedule::active()->forClient($ownerId)->onShelf()->pluck('id')->all();
                if ($forWorker) {
                    $ids = array_values(array_filter($ids, fn ($id) => ! WorkerDays::isHidden((int) $id, $today)));
                }
                if (! $ids) {
                    return 0;
                }
                $versions = AsScheduleActivityVersion::active()->whereIn('croppingScheduleId', $ids)->where('isActive', 1)->pluck('id')->all();

                return AsScheduleActivity::active()
                    ->whereIn('versionId', $versions ?: [-1])
                    ->where('isDraft', 0)
                    ->where('isHidden', 0)
                    ->where(fn ($q) => $q->whereNull('isDone')->orWhere('isDone', 0))
                    ->whereDate('targetDate', $today)
                    ->count();
            });
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** @return array{news: array<int, int>, blog: array<int, int>} the days (unix) the newest posts went out */
    public static function feedTimes(): array
    {
        try {
            return Cache::remember('menu.feeds', 600, function () {
                $roundups = AsSitePage::where('section', 'blog')->where('kind', 'roundup')->pluck('id')->all();
                $times = fn ($q) => $q->published()->orderByDesc('publishedAt')->limit(10)->pluck('publishedAt')
                    ->filter()->map(fn ($t) => Carbon::parse($t)->timestamp)->values()->all();

                return [
                    'news' => $roundups ? $times(AsCommunityBlogPost::active()->whereIn('sitePageId', $roundups)) : [],
                    'blog' => $times(AsCommunityBlogPost::active()->when($roundups, fn ($q) => $q->where(fn ($w) => $w->whereNull('sitePageId')->orWhereNotIn('sitePageId', $roundups)))),
                ];
            });
        } catch (\Throwable $e) {
            return ['news' => [], 'blog' => []];
        }
    }
}
