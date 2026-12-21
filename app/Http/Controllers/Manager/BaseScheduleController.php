<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\AsCroppingSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

abstract class BaseScheduleController extends Controller
{
    use \App\Support\Concerns\GuardsScheduleWrites;

    /**
     * Resolve the owning schedule for the current client or abort 404.
     * Clients only ever see their own schedules (anisystemUserId scoping).
     */
    protected function schedule($scheduleId): AsCroppingSchedule
    {
        // Workers see their active boss's schedules; owners see their own.
        $ownerId = \App\Support\WorkerContext::effectiveOwnerId();

        $schedule = AsCroppingSchedule::active()
            ->forClient($ownerId)
            ->where('id', $scheduleId)
            ->first();

        if (!$schedule) {
            abort(response()->json(['success' => false, 'message' => 'Season not found.'], 404));
        }
        // From here every question is this season's own (access is set per cropping schedule, 2026-10-22).
        \App\Support\WorkerContext::enterSeason((int) $schedule->id);

        // A grant can say 'none' — community access without the farm. Until
        // now nothing asked: effectiveOwnerId() is derived from the grant
        // whatever it permits, so a worker who had been given no schedule
        // access at all still resolved every one of the boss's schedules.
        // Every module reached through this method inherited that.
        if (! \App\Support\WorkerContext::canView()) {
            abort(response()->json([
                'success' => false,
                'message' => 'You do not have access to this farm\'s seasons.',
            ], 403));
        }

        // Stashed for the audit middleware: every module resolves its season
        // through this method, so this one line is what lets the Logs tab
        // say which season a write belonged to without guessing at query
        // parameter names.
        request()->attributes->set('auditScheduleId', (int) $schedule->id);

        return $schedule;
    }

    /**
     * Pull the schedule from `?scheduleId=...` (or override key).
     */
    protected function scheduleFromRequest(Request $request, string $key = 'scheduleId'): AsCroppingSchedule
    {
        $schedule = $this->schedule($request->query($key));

        if (! $request->isMethodSafe()) {
            $this->assertCanEdit();
            $this->assertUnlocked($schedule);
        }

        return $schedule;
    }

    /**
     * Same as scheduleFromRequest(), but for writes that only record what
     * happened — day notes and their attachments.
     *
     * A worker can be given this without being given the run of the plan, so
     * these endpoints ask the looser question. Everything else about a write
     * still holds: a completed schedule is still locked.
     */
    protected function scheduleForNote(Request $request, string $key = 'scheduleId'): AsCroppingSchedule
    {
        $schedule = $this->schedule($request->query($key));

        if (! $request->isMethodSafe()) {
            if (! \App\Support\WorkerContext::canAddNotes()) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'You are not allowed to write notes in this season.',
                ], 403));
            }

            $this->assertUnlocked($schedule);
        }

        return $schedule;
    }

    /**
     * Same again, for a note that is the way a PICTURE, a CLIP, a DRAWING or
     * a MAP gets onto a day.
     *
     * The notebook's pen writes these, and so does the pen for what the note
     * carries: an owner who gives a worker the camera has given them leave to
     * put photographs on the farm, and the note is where a photograph is
     * filed rather than a second permission to go and ask for. Without this
     * the Capture-a-photo door opened on the worker's own right and shut on
     * somebody else's.
     *
     * @param  string[]  $pens  Which module pens also open it, besides Notes.
     *
     * The route gate says the same thing (see the media rules in
     * WorkerModuleAccess); this is the desk behind the door.
     */
    protected function scheduleForNoteMedia(
        Request $request,
        array $pens = ['draw', 'maps', 'camera', 'video', 'voice'],
        string $key = 'scheduleId'
    ): AsCroppingSchedule {
        $schedule = $this->schedule($request->query($key));

        if (! $request->isMethodSafe()) {
            $ctx = \App\Support\WorkerContext::class;
            $allowed = $ctx::canAddNotes();
            foreach ($pens as $pen) {
                if ($allowed) {
                    break;
                }
                $allowed = $ctx::canWriteModule($pen);
            }
            if (! $allowed) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'You are not allowed to write notes in this season.',
                ], 403));
            }

            $this->assertUnlocked($schedule);
        }

        return $schedule;
    }

    /**
     * Same again, for the shed. Inventory is its own grant level: a worker
     * can hold the shed's pen without holding the plan's, so its writes ask
     * about the Inventory right rather than about editing the board. A
     * completed season still refuses, as everywhere.
     */
    protected function scheduleForShed(Request $request, string $key = 'scheduleId'): AsCroppingSchedule
    {
        $schedule = $this->schedule($request->query($key));

        if (! $request->isMethodSafe()) {
            if (! \App\Support\WorkerContext::canWriteModule('inventory')) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'You can only view the Inventory on this farm.',
                ], 403));
            }

            $this->assertUnlocked($schedule);
        }

        return $schedule;
    }

    /**
     * Same again, for the season's observations. Its own grant level, like
     * the shed: recording what came off a lot is not changing the plan, so a
     * worker can hold this pen without the board's. A completed season still
     * refuses, as everywhere.
     */
    protected function scheduleForObservations(Request $request, string $key = 'scheduleId'): AsCroppingSchedule
    {
        $schedule = $this->schedule($request->query($key));

        if (! $request->isMethodSafe()) {
            if (! \App\Support\WorkerContext::canWriteModule('observations')) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'You can only view the Observations on this farm.',
                ], 403));
            }

            $this->assertUnlocked($schedule);
        }

        return $schedule;
    }

    /**
     * Pull a query-string integer or abort with 400.
     */
    protected function queryId(Request $request, string $key = 'id'): int
    {
        $value = $request->query($key);
        if ($value === null || $value === '' || !is_numeric($value)) {
            abort(response()->json(['success' => false, 'message' => "This link is missing something ({$key}). Please reload the page."], 400));
        }
        return (int) $value;
    }

    protected function jsonOk(string $message = 'Success', array $extra = [])
    {
        return response()->json(array_merge(['success' => true, 'message' => $message], $extra));
    }

    protected function jsonFail(string $message = 'Error', int $status = 400, array $extra = [])
    {
        return response()->json(array_merge(['success' => false, 'message' => $message], $extra), $status);
    }

    /**
     * The cropping schedules a map or drawing of your own may be added to
     * (2026-11-05): the open seasons of the farm you are standing in, and for
     * a worker only those where the owner gave them that pen at edit.
     * Newest first. A closed or archived season takes nothing new.
     */
    protected function seasonsToAddTo(string $pen): \Illuminate\Support\Collection
    {
        if (! \App\Support\WorkerContext::canView()) {
            return collect();
        }
        // Null for an owner: every season of their own.
        $ids = \App\Support\WorkerContext::seasonIdsWith($pen, 'edit');

        return AsCroppingSchedule::active()
            ->forClient(\App\Support\WorkerContext::effectiveOwnerId())
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))
            ->orderByDesc('id')
            ->get(['id', 'title', 'status'])
            ->reject(fn ($s) => $s->isLocked())
            ->values();
    }

    /**
     * Best-effort broadcast of an activities-board change to the schedule's
     * Collab Room members (live per-change merge). Persistence has already
     * happened; a transport error never breaks the request, and the client's
     * reconcile handling covers a missed event.
     */
    protected function broadcastBoard(AsCroppingSchedule $schedule, string $type, array $data, ?int $versionId = null): void
    {
        // Only schedules with a Collab Room team have listeners — don't spend
        // realtime messages on solo schedules.
        if (! \App\Support\ScheduleTeam::hasTeam($schedule)) {
            return;
        }
        $driver = config('broadcasting.default');
        $ready = in_array($driver, ['pusher', 'reverb', 'ably'], true)
            && filled(config("broadcasting.connections.$driver.key"));
        if (! $ready) {
            return;
        }

        // A card on a day still kept from the workers travels without its
        // words: everyone in the room hears this, workers included. The
        // owner's screens read the card back through show(); a worker's
        // takes it off the board (WorkerDays).
        if (in_array($type, ['saved', 'set-date'], true)
            && \App\Support\WorkerDays::isHidden((int) $schedule->id, $data['targetDate'] ?? null)) {
            $data = [
                'id' => $data['id'] ?? null,
                'targetDate' => \App\Support\WorkerDays::key($data['targetDate'] ?? null),
                'wkHidden' => true,
            ];
        }

        try {
            broadcast(new \App\Events\ActivityBoardChanged($schedule->id, [
                'type' => $type,
                'actorUserId' => (int) Auth::id(),
                'versionId' => $versionId,
                'data' => $data,
            ]));
        } catch (\Throwable $e) {
            // swallow — best-effort
        }
    }
}
