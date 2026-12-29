<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One small mark per account, changed whenever something of theirs is saved from anywhere: the website, a worker's
 * login, or another phone. The phone app asks for it every few seconds and reads its open pages again only when it moved.
 */
class FarmPulse
{
    /** Posts that save nothing a page shows, or that go off with every stroke. */
    private const STILL = ['pageviews.*', 'track', 'tutorial.*', 'review.*', '*.typing', '*.heartbeat', 'sm.map.loc', 'sm.map.trace', 'sm.map.push',
        'sm.photo.push', 'sm.board.push', 'sm.undo.*', 'clip-upload.*', 'sat.tiles', 'planport.check', 'landprep.check', 'sm.effect.run', 'sm.effect.applyCheck', 'logout'];

    public static function beat(int ...$accounts): void
    {
        foreach (array_unique(array_filter($accounts, fn ($a) => $a > 0)) as $a) {
            try {
                self::shelf()->put(self::key($a), Str::random(12), now()->addDays(30));
            } catch (\Throwable $e) {
                // A missed beat only means a later look. It never costs the save.
            }
        }
    }

    /** What this member's screens hang on: the farm they stand in, and themselves. */
    public static function read(): string
    {
        $me = (int) Auth::id();

        return collect([WorkerContext::effectiveOwnerId(), $me])->unique()->map(fn ($a) => self::shelf()->get(self::key($a), '-'))->implode('.');
    }

    /** After a save: the farm it was made in, the season's own farm, and the one who made it. */
    public static function after(Request $request, int $status): void
    {
        if ($request->isMethodSafe() || $status >= 400 || ! Auth::check() || Str::is(self::STILL, (string) $request->route()?->getName())) {
            return;
        }
        $season = (int) $request->attributes->get('auditScheduleId', 0);
        $owner = $season > 0 ? (int) DB::table('as_cropping_schedules')->where('id', $season)->value('anisystemUserId') : 0;
        self::beat((int) Auth::id(), WorkerContext::effectiveOwnerId(), $owner);
    }

    /** Every copy of the site must see the same mark, so never a file on one machine. */
    private static function shelf(): \Illuminate\Contracts\Cache\Repository
    {
        return Cache::store(config('cache.default') === 'file' ? 'database' : null);
    }

    private static function key(int $account): string
    {
        return 'farm-pulse.' . $account;
    }
}
