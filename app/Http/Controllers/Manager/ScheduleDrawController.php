<?php

namespace App\Http\Controllers\Manager;

use App\Models\AsScheduleNote;
use App\Support\DrawStrokes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Draw, in Global and Quick Tools (2026-09-30): the same pad the note editor
 * and the Collab Room use, standing on its own like Maps.
 *
 * A drawing is not a new kind of record — it is a note whose attachment is a
 * picture the pad made. Keeping it that way means drawings are already in a
 * notebook, already searchable, already deletable, and the two never
 * disagree about what exists. This controller only lists them and writes
 * them back.
 *
 * A drawing made HERE is a note of your own (Global Notes, croppingScheduleId
 * 0). A drawing made inside a season -- in a note, on a day of the board, on
 * the team whiteboard -- stays where it was drawn, and this page lists it
 * with the season's name on it. Every request names whose note it means with
 * `scheduleId` (0 for your own) and `source` (note | inline | date).
 */
class ScheduleDrawController extends BaseScheduleController
{
    /** A picture the team whiteboard saved, known by the name that save writes. */
    private const TEAM_FILE = '~/board-[A-Za-z0-9]+\.png$~';

    public function page(Request $request)
    {
        $me = (int) \Illuminate\Support\Facades\Auth::id();
        // Opened from a season's Draw tile (?season=, 2026-11-05): only that
        // season's drawings, and a new one is filed in its notebook. The
        // owner grants Draw per season, and a worker given it had no door to
        // it inside the season.
        $season = null;
        if ((int) $request->query('season') > 0) {
            $season = $this->schedule((int) $request->query('season'));
            abort_unless(\App\Support\WorkerContext::canUseModule('draw'), 403, 'The farm owner has not given you access to Draw in this season.');
        }
        $drawings = [];
        $collect = function ($holder, int $scheduleId, ?string $season, string $source, string $title, string $words, ?string $noteHref) use (&$drawings) {
            foreach ($this->mediaOf($holder) as $i => $m) {
                $type = (string) ($m['type'] ?? '');
                $path = (string) ($m['path'] ?? '');
                $team = (bool) preg_match(self::TEAM_FILE, $path);
                if ($type !== 'drawing' && ! $team) {
                    continue;
                }
                $drawings[] = [
                    'noteId' => (int) $holder->id,
                    'index' => (int) $i,
                    // Whose shelf the note is on: 0 for your own, else the
                    // season's -- and which shelf of it, since the board's
                    // sticky and day notes hold drawings too.
                    'scheduleId' => $scheduleId,
                    'season' => $season,
                    'source' => $source,
                    'title' => $title,
                    // What the drawing is about, so the grid can say more than
                    // a filename and a date.
                    'note' => $words,
                    // Strokes are not sent with the list — a season of drawings
                    // would be megabytes of them. They come one at a time, when
                    // a drawing is actually opened for editing.
                    'editable' => $type === 'drawing' && ! empty($m['strokes']),
                    // How many sheets it turned out to be, so the card can say
                    // so without the strokes being sent to work it out.
                    'pages' => DrawStrokes::pageCount($m['strokes'] ?? null),
                    'team' => $team,
                    'url' => \App\Support\MediaStore::url($path),
                    // Always answerable (see thumb()): the stamp or the picture
                    // while its file lives, else the drawing redrawn from its
                    // strokes. A team whiteboard has no strokes; its file is it.
                    'thumb' => $team
                        ? \App\Support\MediaStore::url($m['thumb'] ?? $path)
                        : route('sm.draw.thumb', ['scheduleId' => $scheduleId, 'source' => $source, 'noteId' => (int) $holder->id, 'index' => (int) $i, 'v' => $holder->updated_at?->timestamp]),
                    // A worker's drawing on the owner's own shelf says whose it is.
                    'when' => (($scheduleId === 0 && ($by = \App\Support\FarmShelf::by($holder->userId))) ? 'By ' . $by . ' · ' : '')
                        . $holder->updated_at?->timezone('Asia/Manila')->format('M j, Y'),
                    'sortKey' => $holder->updated_at?->timestamp ?? 0,
                    // Every drawing lives in a note; this is the way back to
                    // the words that say why it was drawn.
                    'noteHref' => $noteHref,
                ];
            }
        };

        // Your own drawings (not on a season's page: those are the season's).
        foreach ($season ? [] : AsScheduleNote::active()->where('croppingScheduleId', 0)->where(\App\Support\FarmShelf::mine($me))
            ->where('media', 'like', '%"drawing"%')->orderByDesc('id')->limit(300)->get() as $note) {
            $collect($note, 0, null, 'note', (string) $note->title, trim(strip_tags((string) $note->body)),
                route('notes.hub', ['open' => $note->id]));
        }

        // And the ones drawn inside the seasons you work in, where they stay.
        if (\App\Support\WorkerContext::canView() && \App\Support\WorkerContext::canUseModule('draw')) {
            $seasons = $season
                ? collect([$season->id => $season->title])
                : \App\Models\AsCroppingSchedule::active()
                    ->forClient(\App\Support\WorkerContext::effectiveOwnerId())
                    ->pluck('title', 'id');
            $ids = $seasons->keys()->all();
            if ($ids) {
                foreach (AsScheduleNote::active()->whereIn('croppingScheduleId', $ids)->orderByDesc('id')->limit(300)->get() as $note) {
                    $collect($note, (int) $note->croppingScheduleId, $seasons[$note->croppingScheduleId] ?? null, 'note',
                        (string) $note->title, trim(strip_tags((string) $note->body)),
                        route('sm.notes', ['id' => $note->croppingScheduleId, 'open' => $note->id]));
                }
                foreach (\App\Models\AsInlineNote::active()->whereIn('croppingScheduleId', $ids)->orderByDesc('id')->limit(300)->get() as $note) {
                    // Drawn on a day still kept from the workers (WorkerDays).
                    if (\App\Support\WorkerDays::hiddenForViewer((int) $note->croppingScheduleId, $note->noteDate)) {
                        continue;
                    }
                    $collect($note, (int) $note->croppingScheduleId, $seasons[$note->croppingScheduleId] ?? null, 'inline',
                        (string) ($note->title ?: 'Note on the board'), trim(strip_tags((string) $note->content)),
                        route('sm.activities', ['id' => $note->croppingScheduleId]));
                }
                foreach (\App\Models\AsScheduleDateNote::active()->whereIn('croppingScheduleId', $ids)->orderByDesc('id')->limit(300)->get() as $note) {
                    if (\App\Support\WorkerDays::hiddenForViewer((int) $note->croppingScheduleId, $note->noteDate)) {
                        continue;
                    }
                    $collect($note, (int) $note->croppingScheduleId, $seasons[$note->croppingScheduleId] ?? null, 'date',
                        'Note for ' . $note->noteDate->format('M j, Y'), trim(strip_tags((string) $note->noteContent)),
                        route('sm.activities', ['id' => $note->croppingScheduleId]));
                }
            }
        }

        // One shelf, newest first, wherever each drawing lives.
        usort($drawings, fn ($a, $b) => $b['sortKey'] <=> $a['sortKey']);

        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileScreens::drawings($season, $drawings);
        }

        return view('sm.draw', [
            'schedule' => null,
            'season' => $season,
            'drawings' => $drawings,
        ]);
    }

    /**
     * One of your own drawings (Global Notes), by note and index, or null.
     * Only your own: a season's drawing already lives in its season.
     */
    private function ownDrawing(Request $request): ?array
    {
        $note = AsScheduleNote::active()->where('croppingScheduleId', 0)
            ->where(\App\Support\FarmShelf::mine())
            ->find((int) $request->input('noteId'));
        $index = (int) $request->input('index');
        $m = $note ? ($this->mediaOf($note)[$index] ?? null) : null;

        return ($m && ($m['type'] ?? '') === 'drawing') ? [$note, $index, $m] : null;
    }

    /**
     * What a copy in a season says it was copied from, so it is added once.
     * A word of its own ("n12-0") so a LIKE finds it however the database
     * spaces the JSON around it.
     */
    private static function fromKey(int $noteId, int $index): string
    {
        return 'n' . $noteId . '-' . $index;
    }

    /**
     * The seasons one of your drawings can be added to, each saying whether a
     * copy is already there (2026-11-05, the owner: "an option to add a map
     * or drawing that is in the global level to a cropping schedule level").
     */
    public function seasons(Request $request)
    {
        $found = $this->ownDrawing($request);
        if (! $found) {
            return $this->jsonFail('That drawing is not there any more.', 404);
        }
        [$note, $index] = $found;
        $seasons = $this->seasonsToAddTo('draw');
        $in = AsScheduleNote::active()->whereIn('croppingScheduleId', $seasons->pluck('id'))
            ->where('media', 'like', '%"' . self::fromKey((int) $note->id, $index) . '"%')->pluck('croppingScheduleId')
            ->map(fn ($id) => (int) $id)->unique()->all();

        return $this->jsonOk('ok', ['data' => ['seasons' => $seasons
            ->map(fn ($s) => ['id' => (int) $s->id, 'title' => $s->title, 'in' => in_array((int) $s->id, $in, true)])
            ->all()]]);
    }

    /**
     * Add a drawing of your own to a season: a copy goes into that season's
     * notebook (its own picture files, strokes and words), where the season's
     * team sees it on Notes and Draw. Yours stays where it is. A drawing is a
     * note's attachment, not a shared file like a map, so the season gets
     * its own: deleting one never takes the other's picture with it.
     */
    public function addToSeason(Request $request)
    {
        $found = $this->ownDrawing($request);
        if (! $found) {
            return $this->jsonFail('That drawing is not there any more.', 404);
        }
        [$note, $index, $m] = $found;
        $season = $this->schedule((int) $request->input('seasonId'));
        $ctx = \App\Support\WorkerContext::class;
        if (! $ctx::canWriteModule('draw') && ! $ctx::canAddNotes()) {
            return $this->jsonFail('You cannot add drawings to this season.', 403);
        }
        $this->assertUnlocked($season);

        $from = self::fromKey((int) $note->id, $index);
        if (AsScheduleNote::active()->where('croppingScheduleId', $season->id)->where('media', 'like', '%"' . $from . '"%')->exists()) {
            return $this->jsonOk('It is already in ' . $season->title . '.', ['data' => ['seasonId' => (int) $season->id]]);
        }

        // The season's own files: the picture as kept, else painted again
        // from the strokes (a file lost in a host move), and its stamp.
        $read = function (?string $path): ?string {
            $local = \App\Support\MediaStore::localCopy($path);
            if (! $local) {
                return null;
            }
            $bin = @file_get_contents($local);
            if (\App\Support\MediaStore::isRemote($path) || config('filesystems.disks.public.driver') !== 'local') {
                @unlink($local);
            }

            return $bin === false ? null : $bin;
        };
        $strokes = $m['strokes'] ?? null;
        $picture = $read($m['path'] ?? null) ?? ($strokes ? \App\Support\DrawThumb::png($strokes, 2400, 2400) : null);
        if ($picture === null) {
            return $this->jsonFail('Could not read that drawing\'s picture. Open it once and save it, then try again.', 422);
        }
        $path = \App\Support\MediaStore::putBinary($picture, 'drawings', 'png', $season->id);
        if ($path === null) {
            return $this->jsonFail('Could not copy that drawing.', 500);
        }
        $thumbBin = \App\Support\ImageThumb::png($picture, 480, 360);
        $thumb = $thumbBin ? \App\Support\MediaStore::putBinary($thumbBin, 'drawings', 'png', $season->id, 'thumb-') : null;

        $copy = AsScheduleNote::create([
            'croppingScheduleId' => $season->id,
            'userId' => (int) \Illuminate\Support\Facades\Auth::id(),
            'title' => (string) ($note->title ?: 'Drawing'),
            'body' => $note->body,
            'media' => [array_filter([
                'type' => 'drawing',
                'path' => $path,
                'thumb' => $thumb,
                'strokes' => $strokes,
                'from' => $from,
            ], fn ($v) => $v !== null)],
            'deleteStatus' => 1,
        ]);

        return $this->jsonOk('Added to ' . $season->title . '. It is in the season\'s Notes and Draw now.', ['data' => [
            'seasonId' => (int) $season->id,
            'noteHref' => route('sm.notes', ['id' => $season->id, 'open' => $copy->id]),
        ]]);
    }

    /** The season Draw module's old address: the global page, same drawing. */
    public function legacyPage(Request $request)
    {
        return redirect()->route('draw.page', array_filter(['open' => (string) $request->query('open')]));
    }

    /**
     * A drawing's picture for its tile, always.
     *
     * The stamp (or the picture) while its file still answers. When the file
     * is gone -- some did not survive the moves between hosts -- and the
     * drawing kept its strokes, it is painted again from them
     * (App\Support\DrawThumb) and the note is mended with the new files, so
     * the Gallery and every chip get it back too.
     */
    public function thumb(Request $request)
    {
        $note = $this->holderFor($request, false);
        $i = (int) $request->query('index');
        $media = $note ? $this->mediaOf($note) : [];
        $m = $media[$i] ?? null;
        if (! $m) {
            return $this->jsonFail('That drawing is no longer here.', 404);
        }

        foreach (array_filter([$m['thumb'] ?? null, $m['path'] ?? null]) as $p) {
            if (\App\Support\MediaStore::exists($p)) {
                return redirect()->away(\App\Support\MediaStore::url($p))->header('Cache-Control', 'private, max-age=3600');
            }
        }

        $png = \App\Support\DrawThumb::png($m['strokes'] ?? null, 480, 360);
        if (! $png) {
            return $this->jsonFail('That drawing has no picture and nothing to redraw it from.', 404);
        }
        $this->mend($note, $i);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=3600']);
    }

    /**
     * Give a drawing whose files were lost new ones, painted from its strokes.
     * Best effort: a storage wall or a failed upload leaves the note as it was.
     */
    private function mend($note, int $i): void
    {
        try {
            $media = $this->mediaOf($note);
            $m = $media[$i] ?? null;
            if (! $m || empty($m['strokes'])) {
                return;
            }
            $scope = (int) ($note->croppingScheduleId ?? 0) ?: 'u' . (int) ($note->userId ?? 0);
            $changed = false;
            if (! \App\Support\MediaStore::exists($m['path'] ?? null)) {
                $full = \App\Support\DrawThumb::png($m['strokes'], 1600, 1200);
                $path = $full ? \App\Support\MediaStore::putBinary($full, 'drawings', 'png', $scope) : null;
                if ($path) {
                    $m['path'] = $path;
                    $changed = true;
                }
            }
            if (! \App\Support\MediaStore::exists($m['thumb'] ?? null)) {
                $small = \App\Support\DrawThumb::png($m['strokes'], 480, 360);
                $thumb = $small ? \App\Support\MediaStore::putBinary($small, 'drawings', 'png', $scope, 'thumb-') : null;
                if ($thumb) {
                    $m['thumb'] = $thumb;
                    $changed = true;
                }
            }
            if ($changed) {
                $media[$i] = $m;
                $note->media = array_values($media);
                $note->save();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('Could not mend a drawing: ' . $e->getMessage());
        }
    }

    /** The strokes behind one drawing, fetched when it is opened to be edited. */
    public function one(Request $request)
    {
        $note = $this->holderFor($request, false);
        if (! $note) {
            return $this->jsonFail('That drawing is no longer here.', 404);
        }

        $media = $this->mediaOf($note);
        $i = (int) $request->query('index');
        if (! isset($media[$i])) {
            return $this->jsonFail('That drawing is no longer here.', 404);
        }

        return response()->json(['success' => true, 'data' => [
            'title' => (string) ($note->title ?? ''),
            'note' => trim(strip_tags((string) ($note->body ?? $note->content ?? $note->noteContent ?? ''))),
            'strokes' => $media[$i]['strokes'] ?? null,
            'url' => \App\Support\MediaStore::url($media[$i]['path'] ?? null),
        ]]);
    }

    /**
     * Keep a drawing: a new note, or a new version of one already saved.
     *
     * `editable` decides what it becomes — a flat picture to look at, or a
     * drawing that carries its strokes and can be reopened. Both are the same
     * PNG; only the second costs anything extra to store.
     */
    public function save(Request $request)
    {
        // A season's drawing is written back where it lives, by someone who
        // may write there; a new one is a note of your own, or of the season
        // whose Draw page it was made on.
        $sid = (int) $request->query('scheduleId');
        // The Draw pen writes a season's drawings (or the notebook's): asking
        // for the plan's pen as well refused a worker the owner had given
        // Draw, and the route already asks for draw:edit (2026-11-05).
        $schedule = $sid > 0 ? $this->scheduleForNoteMedia($request, ['draw']) : null;
        $me = (int) \Illuminate\Support\Facades\Auth::id();

        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:191',
            // A drawing is a note, so it gets to say what it is about.
            'note' => 'nullable|string|max:2000',
            'image' => 'required|string',
            'editable' => 'nullable|boolean',
            // max:4000 counts the top level, which for a paged drawing is the
            // page list — the rule is what counts the objects inside them.
            'strokes' => ['nullable', 'array', 'max:4000', DrawStrokes::rule()],
            'noteId' => 'nullable|integer',
            'index' => 'nullable|integer|min:0',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $binary = $this->decodeDataUrlImage((string) $request->input('image'));
        if ($binary === null) {
            return $this->jsonFail('Could not read the drawing.', 422);
        }

        $editable = $request->boolean('editable');
        $strokes = $editable ? ($request->input('strokes') ?: null) : null;
        $scope = $schedule ? $schedule->id : 'u' . $me;
        $path = \App\Support\MediaStore::putBinary($binary, 'drawings', 'png', $scope);
        if ($path === null) {
            return $this->jsonFail('Could not save that drawing.', 500);
        }

        // A stamp-sized copy beside the picture, for every shelf that lists
        // it (the pad's grid, the Gallery, the tag sheet) -- so a row of
        // thumbnails is a few kilobytes, not the season's canvases.
        $thumbBin = \App\Support\ImageThumb::png($binary, 480, 360);
        $thumb = $thumbBin ? \App\Support\MediaStore::putBinary($thumbBin, 'drawings', 'png', $scope, 'thumb-') : null;

        $entry = array_filter([
            'type' => $editable ? 'drawing' : 'image',
            'path' => $path,
            'thumb' => $thumb,
            'strokes' => $strokes,
        ], fn ($v) => $v !== null);

        $noteId = (int) $request->input('noteId');
        $source = (string) $request->input('source');
        $note = $noteId ? $this->holder($schedule?->id ?? 0, $source, $noteId) : null;

        if ($note) {
            $media = $this->mediaOf($note);
            $i = (int) $request->input('index');
            // The old picture goes with the old version: nothing else points at
            // it, and a season of superseded drawings is dead weight on disk.
            $old = $media[$i]['path'] ?? null;
            $oldThumb = $media[$i]['thumb'] ?? null;
            $media[$i] = $entry;
            // Only a notebook note takes its words from the pad's save sheet.
            // A board note's words belong to the board's own editor, and a day
            // note has no title at all — for those, only the picture moves.
            if ($note instanceof AsScheduleNote) {
                $note->title = (string) $request->input('title');
                if ($request->has('note')) {
                    $note->body = $this->drawingBody((string) $request->input('note'));
                }
            }
            $note->media = array_values($media);
            $note->save();
            if ($old && $old !== $path) {
                \App\Support\MediaStore::delete($old);
            }
            if ($oldThumb && $oldThumb !== $thumb) {
                \App\Support\MediaStore::delete($oldThumb);
            }
        } else {
            // A new drawing is your own, or, from a season's Draw page, the
            // season's: filed in its notebook where its team can see it.
            $note = AsScheduleNote::create([
                'croppingScheduleId' => $schedule?->id ?? 0,
                'userId' => $me,
                'title' => (string) $request->input('title'),
                'body' => $this->drawingBody((string) $request->input('note')),
                'media' => [$entry],
                'deleteStatus' => 1,
            ]);
        }

        // Tags are a season's words, so only a season's drawing wears them.
        if ($schedule && $request->has('tags') && (int) ($note->croppingScheduleId ?? 0) === $schedule->id) {
            \App\Support\ScheduleTags::sync($schedule, 'note', (int) $note->id, $request->input('tags', []));
        }

        return response()->json(['success' => true, 'message' => 'Drawing saved.', 'data' => [
            'noteId' => (int) $note->id,
            'index' => (int) $request->input('index', 0),
            'url' => \App\Support\MediaStore::url($path),
            'editable' => $editable,
            'pages' => DrawStrokes::pageCount($strokes),
            'title' => (string) $note->title,
            'note' => trim(strip_tags((string) ($note->body ?? $note->content ?? $note->noteContent ?? ''))),
            'scheduleId' => (int) ($note->croppingScheduleId ?? 0),
            'noteHref' => $note instanceof AsScheduleNote
                ? ((int) $note->croppingScheduleId > 0
                    ? route('sm.notes', ['id' => $note->croppingScheduleId, 'open' => $note->id])
                    : route('notes.hub', ['open' => $note->id]))
                : null,
        ]]);
    }

    /** The description, kept as the note body — plain text, one paragraph. */
    private function drawingBody(string $text): ?string
    {
        $text = trim($text);

        return $text === '' ? null : '<p>' . nl2br(e($text)) . '</p>';
    }

    /** Remove a drawing — and the note with it when that was all it held. */
    public function remove(Request $request)
    {
        $note = $this->holderFor($request, true);
        if (! $note) {
            return $this->jsonOk('Already gone.');
        }

        $media = $this->mediaOf($note);
        $i = (int) $request->input('index');
        $path = $media[$i]['path'] ?? null;
        unset($media[$i]);
        $media = array_values($media);

        // A note that was only ever this drawing has nothing left to say.
        $words = trim(strip_tags((string) ($note->body ?? $note->content ?? $note->noteContent ?? '')));
        if (empty($media) && blank($words)) {
            $note->update(['deleteStatus' => 0]);
        } else {
            $note->media = $media ?: null;
            $note->save();
        }
        if ($path) {
            \App\Support\MediaStore::delete($path);
        }

        return $this->jsonOk('Drawing deleted.');
    }

    // ------------------------------------------------------------------

    private function note(int $scheduleId, int $id): ?AsScheduleNote
    {
        if (! $id) {
            return null;
        }
        $q = AsScheduleNote::active()->where('croppingScheduleId', $scheduleId)->where('id', $id);
        // Your own notes are yours alone.
        if ($scheduleId === 0) {
            $q->where('userId', (int) \Illuminate\Support\Facades\Auth::id());
        }

        return $q->first();
    }

    /**
     * The note a request means: ?scheduleId= (0 or absent for your own),
     * &source=, &noteId=. A season's note is reached through the season, so
     * its access and (for a write) its edit and lock rules still hold.
     */
    private function holderFor(Request $request, bool $writing)
    {
        $sid = (int) $request->query('scheduleId');
        if ($sid > 0) {
            // Writing (saving over, deleting) takes the Draw pen, as save() does.
            $schedule = $writing ? $this->scheduleForNoteMedia($request, ['draw']) : $this->schedule($sid);
            $sid = $schedule->id;
        }
        $source = (string) ($request->input('source') ?? $request->query('source'));
        $id = (int) ($request->input('noteId') ?? $request->query('noteId'));

        return $this->holder($sid, $sid > 0 ? $source : 'note', $id);
    }

    /**
     * The record holding a drawing, whichever shelf it lives on: the notebook
     * ('note', the default -- scheduleId 0 is your own), a sticky note on the
     * board ('inline'), or a day's own note ('date').
     */
    private function holder(int $scheduleId, string $source, int $id)
    {
        if (! $id) {
            return null;
        }

        return match ($source) {
            'inline' => \App\Models\AsInlineNote::active()
                ->where('croppingScheduleId', $scheduleId)->where('id', $id)->first(),
            'date' => \App\Models\AsScheduleDateNote::active()
                ->where('croppingScheduleId', $scheduleId)->where('id', $id)->first(),
            default => $this->note($scheduleId, $id),
        };
    }

    /** @return array<int, array<string, mixed>> */
    private function mediaOf($note): array
    {
        $media = $note->media;
        if (is_string($media)) {
            $media = json_decode($media, true);
        }

        return is_array($media) ? array_values($media) : [];
    }

    private function decodeDataUrlImage(string $dataUrl): ?string
    {
        if (! preg_match('~^data:image/(png|jpe?g|webp);base64,~i', $dataUrl)) {
            return null;
        }
        $binary = base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1), true);

        // 12MB of canvas is already far more than a pad ever produces.
        return ($binary === false || strlen($binary) > 12_000_000) ? null : $binary;
    }
}
