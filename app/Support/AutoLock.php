<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Anee Auto is not open yet (2026-11-05, the owner: "if user is not admin, lock anee auto and say we are still building
 * it"). Admins keep it whole, to go on building it. Everyone else meets the words below at every door inside the app: the
 * routes (AutoIsOpen) and the start button (auto.partials.building-door). The morning work stops too, so a locked season
 * neither spends credits nor mails anyone. The public pages say nothing of it, on purpose (the owner, the same day).
 *
 * To open it to everybody, set ADMINS_ONLY to false. Nothing else needs to change.
 */
final class AutoLock
{
    public const ADMINS_ONLY = true;

    /**
     * Whether its doors show on the dashboard (the Anee Auto icon) and the schedules page (the Anee Auto buttons).
     * Off for now, for everybody, admins too (2026-11-30, the owner: "remove the anee auto icon for now in schedules
     * and in the dashboard. let's use it soon but not now since its still development"). Its own pages, the seasons
     * already made with it, and the admins' way in by address are untouched. Set true to bring the doors back.
     */
    public const DOORS = false;

    public static function doorsShown(): bool
    {
        return self::DOORS;
    }

    public const TITLE = 'We are still building Anee Auto';

    public const SAY = 'We are still building Anee Auto. It opens here as soon as it is ready.';

    /** A member looked at through impersonation counts as that member: the admin sees what the member sees. */
    public static function open(): bool
    {
        if (! self::ADMINS_ONLY) {
            return true;
        }
        $user = auth()->user();

        return $user && $user->isSuperAdmin();
    }

    /** Only the seasons whose owner may use Anee Auto, for the jobs that run with nobody signed in. */
    public static function onlyOpen(Builder $seasons): Builder
    {
        if (! self::ADMINS_ONLY) {
            return $seasons;
        }

        return $seasons->whereIn('userId', User::query()
            ->where(fn ($q) => $q->whereNotNull('adminUserId')->orWhere('panelAdmin', 1))->select('id'));
    }
}
