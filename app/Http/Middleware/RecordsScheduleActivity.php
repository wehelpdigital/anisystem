<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The season's diary of hands: one line per successful write.
 *
 * Not ninety calls to a logger — the schedule resolver stashes the season id
 * on the request, and this middleware writes the line after the response is
 * known good. Every module inherits the diary the day it is written, and a
 * module that never resolves a schedule never lands in the wrong book.
 */
class RecordsScheduleActivity
{
    /**
     * Route names said plainly. Anything not here is humanized from its
     * route name, so a new endpoint is legible before it is translated.
     */
    public const SAYS = [   // public: App\Support\UserActions says the same deeds in the same words
        'sm.update' => 'Updated the schedule settings',
        'sm.day-type' => 'Changed how days are counted',
        'sm.status' => 'Changed the season status',
        'sm.activities.store' => 'Added an activity',
        'sm.effect.apply' => 'Put the Coverage Planner\'s products on the plan',
        'sm.effect.save' => 'Saved a Coverage Planner reading',
        'sm.activities.update' => 'Edited an activity',
        'sm.activities.destroy' => 'Deleted an activity',
        'sm.activities.toggle-done' => 'Ticked an activity',
        'sm.activities.worker-days' => 'Changed which days the workers see',
        'sm.activities.day-expense.save' => 'Recorded a day expense',
        'sm.activities.day-expense.delete' => 'Removed a day expense',
        'sm.activities.day-income.save' => 'Recorded a day income',
        'sm.activities.day-income.delete' => 'Removed a day income',
        'sm.lots.store' => 'Added a lot',
        'sm.lots.update' => 'Edited a lot',
        'sm.lots.destroy' => 'Deleted a lot',
        'sm.lots.harvest' => 'Marked a lot harvested',
        'sm.lots.harvest.undo' => "Took back a lot's harvest",
        'planport.season' => 'Made a season from a plan',
        'planport.apply' => 'Added a plan to the season',
        'sm.workers.store' => 'Added a worker',
        'workers.global.season' => 'Added a worker from the roster',
        'sm.workers.update' => 'Edited a worker',
        'sm.workers.destroy' => 'Deleted a worker',
        'sm.workers.access.grant' => 'Sent a worker login invite',
        'sm.workers.access.password' => 'Created a worker login',
        'sm.workers.access.revoke' => 'Revoked a worker login',
        'sm.workers.access.rights' => 'Changed the home screen tools of a worker login',
        'sm.workers.access.scope.store' => 'Gave a worker access to a season',
        'sm.workers.access.scope.update' => 'Changed what a worker can open in a season',
        'sm.workers.access.scope.destroy' => "Took away a worker's access to a season",
        'sm.workers.access.password-link' => 'Sent a worker a password change link',
        'sm.bale.store' => 'Recorded a bale or a payment',
        'sm.bale.update' => 'Edited a bale record',
        'sm.bale.destroy' => 'Deleted a bale record',
        'sm.bale.photo' => 'Added a photo to a bale record',
        'sm.inventory.store' => 'Added an inventory item',
        'sm.inventory.update' => 'Edited an inventory item',
        'sm.inventory.destroy' => 'Deleted an inventory item',
        'sm.inventory.move' => 'Moved inventory stock',
        'sm.inventory.move.delete' => 'Removed a stock entry',
        'sm.inventory.move.update' => 'Corrected a stock entry',
        'sm.inventory.move.many' => "Moved a day's stock entries to another day",
        'sm.notes.store' => 'Wrote a note',
        'sm.notes.update' => 'Edited a note',
        'sm.notes.destroy' => 'Deleted a note',
        'sm.notes.image-upload' => 'Attached a photo to a note',
        'sm.notes.video-upload' => 'Attached a video to a note',
        'sm.notes.audio-upload' => 'Attached a voice note',
        'quick-voice.clip' => 'Filed a voice note',
        'quick-record.clip' => 'Filed a video clip',
        'sm.doc-entries.store' => 'Added a document',
        'sm.doc-entries.update' => 'Edited a document',
        'sm.doc-entries.destroy' => 'Deleted a document',
        'sm.post-harvest.store' => 'Recorded an observation',
        'sm.post-harvest.update' => 'Edited an observation',
        'sm.post-harvest.destroy' => 'Deleted an observation',
        'sm.map.save' => 'Saved a map',
        'sm.map.save.meta' => 'Renamed a saved map',
        'sm.draw.save' => 'Saved a drawing',
        'sm.tags.store' => 'Coined a tag',
        'sm.tags.destroy' => 'Deleted a tag',
        'sm.anee.generate' => 'Ran an Anee report',
        'sm.protocol.generate' => 'Wrote a protocol report',
        'sm.compare.generate' => 'Compared two reports',
        'sm.report.snapshot' => 'Saved a report snapshot',
        'sm.gallery.image.store' => 'Added a picture to the gallery',
        'quick-capture.notes' => 'Filed quick-capture photos',
        'quick-capture.gallery' => 'Filed photos to an album',
        'sm.anee.meta' => 'Renamed a saved report',
        'sm.activities.restore' => 'Restored an activity',
        'sm.critical-rules.store' => 'Added a critical rule',
        'sm.critical-rules.update' => 'Edited a critical rule',
        'sm.critical-rules.destroy' => 'Deleted a critical rule',
        'sm.critical-rules.reorder' => 'Reordered the critical rules',
        'sm.destroy' => 'Deleted the schedule',
        'sm.duplicate' => 'Duplicated the schedule',
        'sm.digest.test' => 'Sent a test morning email',
        'sm.doc-tags.store' => 'Added a document tag',
        'sm.draw.destroy' => 'Deleted a drawing',
        'sm.email.activity' => 'Emailed an activity',
        'sm.email.day' => 'Emailed a day plan',
        'sm.gallery.album.save' => 'Saved an album',
        'sm.gallery.album.destroy' => 'Deleted an album',
        'sm.gallery.image.destroy' => 'Removed a picture from the gallery',
        'sm.gallery.image.move' => 'Moved a picture to another album',
        'sm.gallery.image.rename' => 'Renamed a picture',
        'sm.inventory.restart' => 'Restarted the inventory count',
        'sm.lots.pin' => 'Pinned a lot',
        'sm.map.clear' => 'Cleared the map',
        'sm.markers.save' => 'Saved map markers',
        'sm.markers.destroy' => 'Removed map markers',
        'sm.media-picker.poster' => 'Set a video cover',
        'sm.media-picker.poster-save' => 'Set a video cover',
        'sm.photo.save' => 'Saved a photo drawing',
        'sm.post-harvest.image-upload' => 'Attached a photo to an observation',
        'sm.post-harvest.restore' => 'Restored an observation',
        'sm.protocol.save' => 'Saved a protocol report',
        'sm.quick-share.email' => 'Shared by email',
        'sm.store' => 'Created the schedule',
        'sm.store.wizard' => 'Created the schedule',
        'sm.workers.rules.save' => 'Saved worker permissions',
    ];

    /**
     * Live-sync packets, not deeds: the collab map and the drawing pad fire
     * these on every stroke and marker nudge. A diary that records each
     * one is unreadable — the deliberate saves (sm.map.save, sm.draw.save,
     * sm.photo.save) are the lines a person wants.
     */
    private const QUIET = [
        'sm.map.update', 'sm.map.push', 'sm.map.remove', 'sm.map.trace',
        'sm.map.loc', 'sm.map.load', 'sm.photo.push', 'sm.photo.set',
        'sm.photo.undo', 'sm.default-groupings.save',
        // A reading of the Coverage Planner, and its check of what would go on the plan: looks, not deeds.
        'sm.effect.run', 'sm.effect.applyCheck',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        // Photographed before the hand moves, so an edit can say what it
        // changed FROM — the response only ever knows the after.
        $before = null;
        if (! $request->isMethodSafe() && Auth::check()) {
            try {
                $before = $this->snapBefore($request);
            } catch (\Throwable $e) {
                // No photograph is a poorer diary line, not a broken page.
            }
        }

        $response = $next($request);

        try {
            $this->record($request, $response, $before);
        } catch (\Throwable $e) {
            // The diary must never break the hand that writes it.
        }

        return $response;
    }

    /**
     * Routes whose target row is worth photographing BEFORE the change, so
     * an edit can say from and to: route name => [model, whitelisted fields].
     * The id comes from ?id= — the convention every one of these follows.
     */
    private const SNAP = [
        'sm.activities.update' => [\App\Models\AsScheduleActivity::class, ['activityTitle', 'targetDate', 'activityType', 'priority', 'timeRequired', 'isDone', 'isHidden', 'isDraft']],
        'sm.activities.destroy' => [\App\Models\AsScheduleActivity::class, ['activityTitle', 'targetDate', 'activityType']],
        'sm.activities.toggle-done' => [\App\Models\AsScheduleActivity::class, ['activityTitle', 'isDone']],
        'sm.lots.update' => [\App\Models\AsScheduleLot::class, ['lotName', 'lotSize', 'lotSizeUnit', 'crop', 'variety', 'dayType', 'daysToMaturity']],
        'sm.lots.destroy' => [\App\Models\AsScheduleLot::class, ['lotName', 'lotSize', 'lotSizeUnit']],
        'sm.workers.update' => [\App\Models\AsScheduleWorker::class, ['workerName', 'email', 'phone', 'costPerHalfDay']],
        'sm.workers.destroy' => [\App\Models\AsScheduleWorker::class, ['workerName']],
        'sm.inventory.update' => [\App\Models\AsInventoryItem::class, ['name', 'kind', 'unit', 'lowAt', 'unitPrice']],
        'sm.inventory.destroy' => [\App\Models\AsInventoryItem::class, ['name', 'kind']],
        'sm.notes.update' => [\App\Models\AsScheduleNote::class, ['title']],
        'sm.notes.destroy' => [\App\Models\AsScheduleNote::class, ['title']],
        'sm.doc-entries.update' => [\App\Models\AsScheduleDocEntry::class, ['title', 'type']],
        'sm.doc-entries.destroy' => [\App\Models\AsScheduleDocEntry::class, ['title', 'type']],
        'sm.post-harvest.update' => [\App\Models\AsSchedulePostHarvest::class, ['title', 'category', 'observationDate', 'yieldAmount', 'yieldUnit', 'pricePerUnit', 'buyer']],
        'sm.post-harvest.destroy' => [\App\Models\AsSchedulePostHarvest::class, ['title']],
    ];

    /** Names that identify a row to a person, tried in this order. */
    private const NAMEISH = ['activityTitle', 'lotName', 'workerName', 'name', 'title', 'workerEmail'];

    /** Request keys the diary never repeats. */
    private const HUSH = ['password', 'token', '_token', 'body', 'content', 'notes', 'report', 'strokes', 'media', 'image', 'images', 'imagePaths', 'params', 'objects', 'keepPaths', 'clip', 'files', 'audio', 'video', 'description', 'details', 'answers'];

    /** The row about to change, photographed for the from column. */
    private function snapBefore(Request $request): ?array
    {
        $name = (string) optional($request->route())->getName();
        $spec = self::SNAP[$name] ?? null;
        $id = (int) $request->query('id');
        if (! $spec || $id <= 0) {
            return null;
        }
        [$model, $fields] = $spec;
        try {
            $row = $model::query()->find($id);
        } catch (\Throwable $e) {
            return null;
        }
        if (! $row) {
            return null;
        }
        $out = ['__id' => $id];
        foreach ($fields as $f) {
            $v = $row->{$f};
            $out[$f] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
        }

        return $out;
    }

    private function record(Request $request, Response $response, ?array $before = null): void
    {
        if ($request->isMethodSafe() || ! Auth::check()) {
            return;
        }
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            return;             // only what actually happened
        }
        $scheduleId = (int) $request->attributes->get('auditScheduleId', 0);
        if ($scheduleId <= 0) {
            return;             // not a schedule's business
        }
        $name = (string) optional($request->route())->getName();
        if ($name === '') {
            return;
        }
        // Bookkeeping, not farming: the undo journal mirrors itself on every
        // step, and the live canvases sync on every gesture — a diary that
        // logs its own pen is unreadable.
        if (str_starts_with($name, 'sm.undo') || in_array($name, self::QUIET, true)) {
            return;
        }

        $detail = $this->detail($request, $response, $before, $name);
        \App\Models\AsScheduleAudit::create([
            'croppingScheduleId' => $scheduleId,
            'userId' => (int) Auth::id(),
            'routeName' => Str::limit($name, 118, ''),
            'method' => $request->method(),
            'label' => self::SAYS[$name] ?? $this->humanize($name),
            'detail' => $detail,
        ]);

        try {
            $this->ringTheOwner($scheduleId, $name, $detail);
        } catch (\Throwable $e) {
            // A missed bell is a quieter farm, not a broken request.
        }
    }

    /**
     * What a worker does in the field reaches the owner's bell (2026-10-07):
     * a task ticked, a photo, a voice note, a video, a note, an observation,
     * stock moved, money written down. Route => how the bell says it, and
     * which page it opens. Everything else a worker does stays in the diary.
     */
    private const WORKER_BELL = [
        'sm.activities.toggle-done' => ['ticked a task', 'sm.activities'],
        'sm.activities.store' => ['added a task', 'sm.activities'],
        'sm.activities.update' => ['edited a task', 'sm.activities'],
        'sm.activities.day-expense.save' => ['recorded an expense', 'sm.activities'],
        'sm.activities.day-income.save' => ['recorded an income', 'sm.activities'],
        'sm.notes.store' => ['wrote a note', 'sm.notes'],
        'sm.notes.image-upload' => ['added a photo', 'sm.notes'],
        'sm.notes.video-upload' => ['added a video', 'sm.notes'],
        'sm.notes.audio-upload' => ['recorded a voice note', 'sm.notes'],
        'quick-voice.clip' => ['recorded a voice note', 'sm.notes'],
        'quick-record.clip' => ['recorded a video clip', 'sm.notes'],
        'quick-capture.notes' => ['added photos', 'sm.notes'],
        'quick-capture.gallery' => ['added photos to an album', 'sm.gallery'],
        'sm.gallery.image.store' => ['added a picture to the gallery', 'sm.gallery'],
        'sm.post-harvest.store' => ['recorded an observation', 'sm.post-harvest'],
        'sm.lots.harvest' => ['marked a lot harvested', 'sm.post-harvest'],
        'sm.post-harvest.image-upload' => ['added a photo to an observation', 'sm.post-harvest'],
        'sm.inventory.move' => ['moved stock', 'sm.inventory'],
        'sm.doc-entries.store' => ['added a document', 'sm.hub'],
        'sm.draw.save' => ['saved a drawing', 'sm.notes'],
        'sm.photo.save' => ['drew on a photo', 'sm.gallery'],
    ];

    private function ringTheOwner(int $scheduleId, string $route, ?string $detail): void
    {
        $bell = self::WORKER_BELL[$route] ?? null;
        if (! $bell || ! \App\Support\WorkerContext::inWorkerContext()) {
            return;
        }
        [$what, $page] = $bell;
        $owner = \App\Support\WorkerContext::effectiveOwnerId();
        $me = Auth::user();
        if (! $owner || ! $me || $owner === (int) $me->id) {
            return;
        }
        $schedule = \App\Models\AsCroppingSchedule::find($scheduleId);
        if (! $schedule) {
            return;
        }
        $d = json_decode((string) $detail, true) ?: [];
        $thing = $d['entity']['name'] ?? null;
        if ($route === 'sm.activities.toggle-done' && isset($d['changes']['isDone'])) {
            $what = ($d['changes']['isDone']['to'] ?? '') === 'yes' ? 'finished a task' : 'reopened a task';
        }
        $who = trim(((string) ($me->firstName ?? '')) . ' ' . ((string) ($me->lastName ?? ''))) ?: 'Your worker';
        $title = Str::limit($who . ' ' . $what . ($thing ? ': ' . $thing : ''), 180, '');
        // A burst (ten photos in a row) rings once.
        $recent = \App\Models\AnisystemNotification::where('userId', $owner)->where('type', 'worker')->where('actorUserId', (int) $me->id)
            ->where('title', $title)->where('created_at', '>=', now()->subMinutes(10))->exists();
        if ($recent) {
            return;
        }
        app(\App\Services\NotificationService::class)->notify($owner, 'worker', $title, 'In ' . $schedule->title . '.',
            route($page, ['id' => $scheduleId]), (int) $me->id, $scheduleId);
    }

    /**
     * The particulars: which thing (entity), what changed field by field
     * (from → to, when the before was photographed), and what was sent
     * (sanitized, truncated). Null when there is nothing worth keeping.
     */
    private function detail(Request $request, Response $response, ?array $before, string $routeName): ?string
    {
        // The response's own reading of the row, when it is JSON with data.
        $after = [];
        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $payload = $response->getData(true);
            $data = $payload['data'] ?? [];
            $after = is_array($data) ? ($data['data'] ?? $data) : [];
            if (! is_array($after)) {
                $after = [];
            }
        }

        // What the hand typed, minus secrets, prose and payload bulk.
        $input = [];
        foreach ($request->except(self::HUSH) as $k => $v) {
            if (! is_scalar($v) || $v === '' || str_contains(strtolower($k), 'password')) {
                continue;
            }
            $input[$k] = Str::limit((string) $v, 160);
            if (count($input) >= 25) {
                break;
            }
        }

        // From → to, on the fields the photograph kept.
        $changes = [];
        if ($before) {
            foreach ($before as $f => $was) {
                if ($f === '__id') {
                    continue;
                }
                $now = array_key_exists($f, $after) ? $after[$f]
                    : ($request->has($f) ? $request->input($f) : null);
                if ($now === null) {
                    continue;
                }
                if (is_bool($was) || is_bool($now)) {
                    $was = (bool) $was;
                    $now = (bool) $now;
                }
                if ((string) (is_bool($was) ? (int) $was : $was) !== (string) (is_bool($now) ? (int) $now : $now)) {
                    $changes[$f] = [
                        'from' => is_bool($was) ? ($was ? 'yes' : 'no') : Str::limit((string) $was, 120),
                        'to' => is_bool($now) ? ($now ? 'yes' : 'no') : Str::limit((string) $now, 120),
                    ];
                }
            }
        }

        // Which thing this was about, said by whatever name it answers to.
        $entityName = null;
        foreach (self::NAMEISH as $k) {
            $entityName = $entityName
                ?? ($before[$k] ?? null)
                ?? ($after[$k] ?? null)
                ?? ($input[$k] ?? null);
        }
        $entityId = (int) ($before['__id'] ?? ($after['id'] ?? 0)) ?: null;

        $detail = array_filter([
            'entity' => array_filter(['id' => $entityId, 'name' => $entityName !== null ? Str::limit((string) $entityName, 140) : null]),
            'changes' => $changes ?: null,
            'input' => $changes ? null : ($input ?: null),
        ]);

        if (! $detail) {
            return null;
        }

        $json = json_encode($detail, JSON_UNESCAPED_UNICODE);

        return strlen($json) > 60000 ? null : $json;
    }

    /** "sm.growth.note.save" -> "Growth note save" — legible until named. */
    private function humanize(string $name): string
    {
        $words = str_replace(['sm.', '.', '-'], ['', ' ', ' '], $name);

        return Str::ucfirst(trim($words));
    }
}
