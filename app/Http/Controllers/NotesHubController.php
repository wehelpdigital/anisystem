<?php

namespace App\Http\Controllers;

use App\Models\AsCroppingSchedule;
use App\Models\AsScheduleDateNote;
use App\Models\AsScheduleNote;
use App\Support\HtmlSanitizer;
use App\Support\MediaOptimizer;
use App\Support\VideoOptimizer;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The all-in-one Notes hub: every note the grower has anywhere — free-standing
 * "global" notes, per-schedule notebook notes, and per-day activity notes —
 * gathered in one place, each tagged by kind and linking back to where it
 * lives. New notes created here are global (not tied to a schedule) and can
 * carry a drawing.
 *
 * Global notes reuse AsScheduleNote with croppingScheduleId = 0.
 */
class NotesHubController extends Controller
{
    public const GLOBAL_SCHEDULE_ID = 0;

    public function index(Request $request)
    {
        $userId = (int) Auth::id();

        /* Two kinds of note meet on this page, and they answer to different
         * people.
         *
         * A global note is the writer's own — a phone number, a price, a
         * thing to remember — and belongs to nobody's farm. A worker keeps
         * writing those whatever their boss has granted them.
         *
         * Everything else on this shelf belongs to a season: the notebook,
         * the day notes, the notes the board files (the AI technician's
         * answers among them). Those are the farm's, and this page was
         * showing them without ever asking the farm — it gathered from
         * Auth::id(), so a worker standing in their boss's farm was shown
         * their OWN seasons instead, and a worker with no Notes right at all
         * was shown a whole notebook they cannot open anywhere else.
         *
         * So: the seasons of the farm this session is standing in, narrowed
         * to the ones this worker is actually on (forClient does that), and
         * only if the owner has given them Notes at either level.
         */
        $ownerId = \App\Support\WorkerContext::effectiveOwnerId();
        $mayFarmNotes = \App\Support\WorkerContext::canUseModule('notes');

        // Each season by its own Notes answer (access is set per cropping schedule, 2026-10-22).
        $notesIn = \App\Support\WorkerContext::seasonIdsWith('notes');
        $seasons = $mayFarmNotes
            ? AsCroppingSchedule::active()->forClient($ownerId)->when($notesIn !== null, fn ($q) => $q->whereIn('id', $notesIn ?: [-1]))->pluck('title', 'id')
            : collect();
        $scheduleIds = $seasons->keys()->all();
        $titles = $seasons;

        $items = collect();

        // Global notes (this hub's own).
        // Maps are their owners' now, and each one's picture note is a note
        // of your own: its chip opens the map itself.
        $ownSavesByNote = \App\Support\MapAccess::owned($userId)->whereNotNull('noteId')->orderByDesc('id')->pluck('id', 'noteId');
        foreach (AsScheduleNote::active()->where(\App\Support\FarmShelf::mine($userId))->where('croppingScheduleId', self::GLOBAL_SCHEDULE_ID)->orderByDesc('id')->get() as $n) {
            $noteBy = \App\Support\FarmShelf::by($n->userId);
            $row = $this->row($n->id, 'global', $n->title, $n->body, $n->imagePath, $noteBy ? 'Global note · by ' . $noteBy : 'Global note', null, $n->updated_at, $n->media, null, $ownSavesByNote[$n->id] ?? null);
            $row['tags'] = array_values(array_filter((array) ($n->tags ?? []), 'is_string'));
            $items->push($row);
        }

        // A note the map save created points at its own save, so a map chip
        // can open the map itself rather than the module's front door. One
        // lookup for the whole shelf; note ids are unique across seasons.
        $savesByNote = empty($scheduleIds) ? collect() : \App\Models\ScheduleMapSave::active()
            ->whereIn('id', \Illuminate\Support\Facades\DB::table('as_schedule_map_links')->whereIn('scheduleId', $scheduleIds)->select('saveId'))
            ->whereNotNull('noteId')
            ->orderByDesc('id')
            ->pluck('id', 'noteId');

        // Per-schedule notebook notes.
        foreach (AsScheduleNote::active()->whereIn('croppingScheduleId', $scheduleIds)->where('croppingScheduleId', '!=', self::GLOBAL_SCHEDULE_ID)->orderByDesc('id')->get() as $n) {
            $items->push(['season' => (int) $n->croppingScheduleId] + $this->row(
                $n->id, 'schedule', $n->title, $n->body, $n->imagePath,
                $titles[$n->croppingScheduleId] ?? 'Season',
                route('sm.notes', ['id' => $n->croppingScheduleId]),
                $n->updated_at, $n->media,
                (int) $n->croppingScheduleId, $savesByNote[$n->id] ?? null
            ));
        }

        // Per-day activity notes.
        foreach (AsScheduleDateNote::active()->whereIn('croppingScheduleId', $scheduleIds)->orderByDesc('id')->get() as $n) {
            // A day kept from the workers keeps its notes too.
            if (\App\Support\WorkerDays::hiddenForViewer((int) $n->croppingScheduleId, $n->noteDate)) {
                continue;
            }
            $date = $n->noteDate?->format('M j, Y');
            $items->push(['season' => (int) $n->croppingScheduleId, 'day' => $n->noteDate?->toDateString(), 'shelf' => 'day'] + $this->row(
                $n->id, 'day', ($titles[$n->croppingScheduleId] ?? 'Season') . ' · ' . $date, $n->noteContent, null,
                'Day note · ' . $date,
                route('sm.activities', ['id' => $n->croppingScheduleId]),
                $n->updated_at, $n->media
            ));
        }

        // The notes people actually write on a day.
        //
        // The board's +note has made these since the day a day could hold more
        // than one, so a farm's whole working record — every photo taken in a
        // field, every clip of a broken pump — lived in a table this hub had
        // never heard of. "All my notes" listed everything except the notes.
        foreach (\App\Models\AsInlineNote::active()->whereIn('croppingScheduleId', $scheduleIds)->orderByDesc('id')->get() as $n) {
            if (\App\Support\WorkerDays::hiddenForViewer((int) $n->croppingScheduleId, $n->noteDate)) {
                continue;
            }
            $date = $n->noteDate?->format('M j, Y');
            $items->push(['season' => (int) $n->croppingScheduleId, 'day' => $n->noteDate?->toDateString(), 'shelf' => 'inote'] + $this->row(
                $n->id,
                'day',
                $n->title ?: (($titles[$n->croppingScheduleId] ?? 'Season') . ' · ' . $date),
                $n->content,
                null,
                ($titles[$n->croppingScheduleId] ?? 'Season') . ' · ' . $date,
                route('sm.activities', ['id' => $n->croppingScheduleId]),
                $n->updated_at,
                $n->media
            ));
        }

        $all = $items->sortByDesc(fn ($i) => $i['ts'])->values();
        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileScreens::notesHub($all->take(1000));
        }

        // One shelf out of three tables, so the page is cut here rather than
        // in SQL. A season's notes are a page at a time either way — the
        // whole list arriving at once is what made this screen a scroll.
        $perPage = 15;
        $page = max(1, (int) $request->query('page', 1));
        $notes = new \Illuminate\Pagination\LengthAwarePaginator(
            $all->forPage($page, $perPage)->values(),
            $all->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // The infinite scroller asks for one page's worth of cards and
        // nothing else — no layout, no scripts, just the next stretch.
        if ($request->boolean('rows')) {
            return response()->view('sm.partials.notes-hub-rows', ['notes' => $notes]);
        }

        return view('sm.notes-hub', ['notes' => $notes]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'nullable|string|max:191',
            'body' => 'nullable|string|max:20000',
            'imagePath' => 'nullable|string|max:500',
            'media'          => 'nullable|array|max:20',
            'media.*.type'   => 'required_with:media|in:image,video,drawing',
            'media.*.path'   => 'required_with:media|string|max:500',
            'media.*.poster' => 'nullable|string|max:500',
            // A recording is asked for its name and story the moment it
            // stops; validated() strips anything without a rule, so without
            // these two the typed name silently fell off the note.
            'media.*.title' => 'nullable|string|max:191',
            'media.*.description' => 'nullable|string|max:2000',
            'media.*.strokes' => 'nullable|array',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Please check what you entered.', 'errors' => $validator->errors()], 422);
        }

        $body = HtmlSanitizer::rich($request->input('body'));
        $media = $this->normalizeMedia($request->input('media'));
        $hasBody = filled(trim(strip_tags($body))) || str_contains($body, '<img');
        $title = trim((string) $request->input('title'));
        if ($title === '' && ! $hasBody && ! $request->filled('imagePath') && empty($media)) {
            return response()->json(['success' => false, 'message' => 'Write something, draw, or add a photo or video.'], 422);
        }
        // No title field in the modal editor — derive one from the body text.
        if ($title === '') {
            $title = Str::limit(trim(strip_tags($body)), 60, '') ?: 'Untitled note';
        }

        $note = AsScheduleNote::create([
            'croppingScheduleId' => self::GLOBAL_SCHEDULE_ID,
            'userId' => (int) Auth::id(),
            'title' => $title,
            'body' => $body,
            'imagePath' => $request->input('imagePath'),
            'media' => $media,
            'deleteStatus' => 1,
        ]);

        return response()->json(['success' => true, 'message' => 'Note saved.', 'data' => ['id' => $note->id]]);
    }

    /** Photo for a global note — compressed to WebP. */
    public function imageUpload(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:8192',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Pick a photo (up to 8 MB).', 'errors' => $validator->errors()], 422);
        }
        try {
            $path = MediaOptimizer::storeImageAsWebp($request->file('image'), 'notes/photos', 1600, 82);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Photo upload failed: ' . $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'data' => ['type' => 'image', 'path' => $path, 'url' => \App\Support\MediaStore::url($path)]]);
    }

    /** Video for a global note — compressed to ≤720p H.264 with a poster. */
    public function videoUpload(Request $request)
    {
        // The farm's plan, not the worker's: a clip filmed on this farm rides
        // the plan the farm bought.
        if (! \App\Support\Tier::farmCan('videoRecording')) {
            \App\Support\Tier::farmDenyFor('videoRecording', 'Video recording comes with {plan}. Photos and voice notes stay yours on every plan.');
        }
        $validator = Validator::make($request->all(), [
            'video' => 'required|file|mimetypes:video/mp4,video/quicktime,video/webm,video/x-matroska,video/3gpp,video/x-msvideo|max:2097152',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Pick a video (up to 300 MB).', 'errors' => $validator->errors()], 422);
        }
        $bytes = (int) $request->file('video')->getSize();
        \App\Support\Tier::assertStorage($bytes);
        try {
            $out = VideoOptimizer::storeCompressed($request->file('video'), 'notes/videos');
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage() ?: 'The video could not be saved.'], 422);
        }
        // Kept where it landed on the bucket; on a disk a deploy clears, the mother app keeps it (a global note's
        // video once "was not added" because the file was gone by the time anyone looked).
        $out = \App\Support\MediaStore::keepClip($out, 'notes', 'global', $bytes);

        return response()->json(['success' => true, 'data' => [
            'type' => 'video',
            'path' => $out['video'],
            'poster' => $out['poster'] ?? null,
            'url' => \App\Support\MediaStore::url($out['video']),
            'posterUrl' => ! empty($out['poster']) ? \App\Support\MediaStore::url($out['poster']) : null,
        ]]);
    }

    private function normalizeMedia($media): ?array
    {
        return collect(is_array($media) ? $media : [])
            ->filter(fn ($m) => in_array($m['type'] ?? '', ['image', 'video', 'drawing'], true) && filled($m['path'] ?? null))
            ->map(fn ($m) => array_filter([
                'type' => $m['type'], 'path' => $m['path'], 'poster' => $m['poster'] ?? null,
                'title' => filled($m['title'] ?? null) ? trim((string) $m['title']) : null,
                'description' => filled($m['description'] ?? null) ? trim((string) $m['description']) : null,
                // A drawing kept with its strokes can be opened and changed in Draw later.
                'strokes' => ($m['type'] === 'drawing' && is_array($m['strokes'] ?? null)) ? $m['strokes'] : null,
            ], fn ($v) => $v !== null))
            ->values()->all() ?: null;
    }

    private function mediaWithUrls($media, ?int $scheduleId = null, ?int $noteId = null, $mapSaveId = null): array
    {
        $inWorker = \App\Support\WorkerContext::inWorkerContext();

        return collect(is_array($media) ? $media : [])
            ->map(function ($m, $i) use ($scheduleId, $noteId, $mapSaveId, $inWorker) {
                if (empty($m['path'])) {
                    return null;
                }
                // A map saved before the type existed is known by the filename
                // the map save writes — the same recognition the chips use.
                $isMap = ($m['type'] ?? '') === 'map'
                    || (bool) preg_match('~/map-[A-Za-z0-9]+\.png$~', (string) $m['path']);

                return [
                    'type' => $isMap ? 'map' : ($m['type'] ?? 'image'),
                    // The chip wears a recording's own name instead of "Video".
                    'title' => $m['title'] ?? null,
                    'url' => \App\Support\MediaStore::url($m['path']),
                    'posterUrl' => ! empty($m['poster']) ? \App\Support\MediaStore::url($m['poster']) : null,
                    // A drawing or a map opens in Draw or Maps (Global and
                    // Quick Tools), on that very one when it is known. A
                    // worker is not sent to a farm map they may not open.
                    'mapUrl' => $isMap && ($mapSaveId || ($scheduleId && ! $inWorker))
                        ? ($mapSaveId ? \App\Support\MapAccess::url((int) $mapSaveId) : route('maps.page'))
                        : null,
                    'drawUrl' => (($m['type'] ?? '') === 'drawing' && $noteId)
                        ? route('draw.page', ['open' => $noteId . ':' . $i])
                        : null,
                ];
            })
            ->filter()->values()->all();
    }

    public function destroy(Request $request)
    {
        $id = (int) $request->query('id');
        $note = AsScheduleNote::active()
            ->where('id', $id)
            ->where(\App\Support\FarmShelf::mine())
            ->where('croppingScheduleId', self::GLOBAL_SCHEDULE_ID)
            ->first();
        if (! $note) {
            return response()->json(['success' => false, 'message' => 'Note not found.'], 404);
        }
        $note->update(['deleteStatus' => 0]);

        return response()->json(['success' => true, 'message' => 'Note deleted.']);
    }

    /** Accept a base64 PNG data URL from the drawing pad → store as WebP. */
    public function drawUpload(Request $request)
    {
        $data = (string) $request->input('image', '');
        if (! preg_match('#^data:image/png;base64,#', $data)) {
            return response()->json(['success' => false, 'message' => 'That drawing could not be read. Please try again.'], 422);
        }
        $binary = base64_decode(substr($data, strpos($data, ',') + 1), true);
        if ($binary === false || strlen($binary) > 6_000_000) {
            return response()->json(['success' => false, 'message' => 'The drawing is too large to save.'], 422);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'draw') . '.png';
        file_put_contents($tmp, $binary);
        try {
            $uploaded = new UploadedFile($tmp, 'drawing.png', 'image/png', null, true);
            $path = MediaOptimizer::storeImageAsWebp($uploaded, 'notes/drawings', 1400, 88);
        } finally {
            @unlink($tmp);
        }

        return response()->json([
            'success' => true,
            'data' => ['path' => $path, 'url' => \App\Support\MediaStore::url($path)],
        ]);
    }

    private function row($id, string $type, ?string $title, ?string $body, ?string $imagePath, string $address, ?string $url, $ts, $media = null, ?int $scheduleId = null, $mapSaveId = null): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'title' => $title ?: 'Untitled',
            'body' => $body,
            'imageUrl' => $imagePath ? \App\Support\MediaStore::url($imagePath) : null,
            'media' => $this->mediaWithUrls($media, $scheduleId, is_int($id) ? $id : null, $mapSaveId),
            'address' => $address,
            'url' => $url,
            'ts' => $ts,
            'when' => $ts?->diffForHumans(),
        ];
    }
}
