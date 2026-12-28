<?php

namespace App\Http\Controllers\Manager;

use App\Models\AsGalleryAlbum;
use App\Models\AsGalleryImage;
use App\Support\MediaStore;
use App\Support\SeasonMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

/**
 * The Gallery: pictures a grower groups on purpose.
 *
 * The Media Box gathers everything the season produced, ordered by where each
 * picture came from. This is the other thing — albums a person makes and
 * names: "the flooded corner in August", "what the buyer rejected". An image
 * belongs to exactly one album, which is what makes moving it a single field
 * rather than a bookkeeping problem.
 */
class GalleryController extends BaseScheduleController
{
    public function page(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request, 'id');

        // Two questions, two tabs. "Everything this season has a picture of"
        // is answered by reading the modules; "the ones I put together" is
        // answered by the albums. They were two modules, and a grower had to
        // know which one a picture had gone into to find it again.
        $everything = \App\Support\SeasonMedia::all($schedule);

        $teamBox = \App\Support\SeasonTeamBox::for($schedule);

        /* Frames already cut are worn immediately: one registry query for
         * every clip on the shelf, so a frame cut in the picker yesterday
         * shows here today without being cut again. */
        $albums = $this->albumsFor($schedule);
        $clipPaths = [];
        foreach ($albums as $al) {
            foreach (($al['images'] ?? []) as $img) {
                if (($img['kind'] ?? '') === 'video') {
                    $clipPaths[] = $img['path'];
                }
            }
        }
        $knownPosters = \App\Support\VideoPoster::urlsFor($clipPaths);
        foreach ($albums as &$al) {
            foreach ($al['images'] as &$img) {
                $img['posterUrl'] = (($img['kind'] ?? '') === 'video')
                    ? ($knownPosters[$img['path']] ?? null) : null;
            }
            unset($img);
        }
        unset($al);

        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileScreens::gallery(compact('schedule', 'albums', 'everything', 'teamBox'));
        }

        return view('sm.gallery', [
            'schedule' => $schedule,
            'albums' => $albums,
            'everything' => $everything,
            'teamBox' => $teamBox,
            'counts' => [
                // All of it, clips too (2026-11-26): a worker's video was safe in an album while All Media read 0 and
                // "Nothing here yet", to the worker who had just sent it and to the owner looking for it.
                'all' => count($everything),
                'videos' => count(array_filter($everything, fn ($m) => $m['kind'] === 'video')),
                'team' => count($teamBox),
            ],
        ]);
    }

    /** Albums with their pictures, newest album first. */
    private function albumsFor($schedule): array
    {
        return AsGalleryAlbum::where('croppingScheduleId', $schedule->id)
            ->where('deleteStatus', 1)
            ->orderBy('sortOrder')
            ->orderByDesc('id')
            ->with('images')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title,
                'description' => $a->description,
                // An album holds whatever was put in it, and Quick Record can
                // put a video there. The row does not say which, so the file
                // name has to — and without asking, every clip was rendered
                // into an <img>, failed to load, and reported itself missing
                // while sitting perfectly safe on disk.
                'images' => $a->images->map(fn ($i) => [
                    'id' => $i->id,
                    'path' => (string) $i->path,
                    'url' => MediaStore::url($i->path),
                    // What the capture called this one picture, and what it
                    // said about it. Both were asked for, written, and then
                    // shown nowhere — the caption only ever reached an <img
                    // alt>, and the description did not leave the database.
                    'caption' => $i->caption,
                    'description' => $i->description,
                    // Drawn together in the Collab Room — the tile says so.
                    'team' => (bool) ($i->isTeam ?? false),
                    // Asked of the one shared list rather than a private copy
                    // of the regex: the copies drifted, and the extension they
                    // drifted over was AVI — accepted by the uploader, filed
                    // here as a picture, rendered into an <img> that could only
                    // fail. One list, one answer.
                    'kind' => SeasonMedia::kindOf($i->path),
                ])->values()->all(),
            ])
            ->values()->all();
    }

    // ---------------------------------------------------------- albums ----

    public function albumSave(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $validator = Validator::make($request->all(), [
            'id' => 'nullable|integer',
            'title' => 'required|string|max:191',
            'description' => 'nullable|string|max:2000',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail($validator->errors()->first(), 422);
        }

        $album = $request->filled('id')
            ? AsGalleryAlbum::where('croppingScheduleId', $schedule->id)
                ->where('deleteStatus', 1)->find((int) $request->input('id'))
            : null;

        $payload = [
            'title' => trim((string) $request->input('title')),
            'description' => filled($request->input('description')) ? trim($request->input('description')) : null,
        ];

        if ($album) {
            $album->update($payload);
        } else {
            $album = AsGalleryAlbum::create($payload + [
                'croppingScheduleId' => $schedule->id,
                'userId' => Auth::id(),
                'deleteStatus' => 1,
            ]);
        }

        return $this->jsonOk($request->filled('id') ? 'Album updated.' : 'Album created.', [
            'data' => ['id' => $album->id, 'title' => $album->title, 'description' => $album->description],
        ]);
    }

    /**
     * Remove an album. Its pictures are not collateral: they move to another
     * album when one is named, and are only removed with it when the caller
     * says so out loud.
     */
    public function albumDestroy(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $album = AsGalleryAlbum::where('croppingScheduleId', $schedule->id)
            ->where('deleteStatus', 1)->find((int) $request->input('id'));
        if (! $album) {
            return $this->jsonFail('Album not found.', 404);
        }

        $moveTo = (int) $request->input('moveTo');
        $target = $moveTo
            ? AsGalleryAlbum::where('croppingScheduleId', $schedule->id)
                ->where('deleteStatus', 1)->where('id', '!=', $album->id)->find($moveTo)
            : null;

        if ($target) {
            AsGalleryImage::where('albumId', $album->id)->update(['albumId' => $target->id]);
        } elseif ($request->boolean('withImages')) {
            AsGalleryImage::where('albumId', $album->id)->update(['deleteStatus' => 0]);
        } elseif (AsGalleryImage::where('albumId', $album->id)->where('deleteStatus', 1)->exists()) {
            return $this->jsonFail('That album still has pictures. Move them to another album, or choose to delete them too.', 422);
        }

        $album->update(['deleteStatus' => 0]);

        return $this->jsonOk('Album removed.');
    }

    // ---------------------------------------------------------- images ----

    public function imageStore(Request $request)
    {
        // The camera right, not the plan's: the page keeps this button for whoever holds the camera (ga-nocam).
        $schedule = $this->scheduleForNoteMedia($request, ['camera']);

        $validator = Validator::make($request->all(), [
            'albumId' => 'required|integer',
            'images' => 'required|array|max:20',
            'images.*' => 'image|mimes:jpg,jpeg,png,webp|max:12288',
            'caption' => 'nullable|string|max:255',
        ], ['images.*.max' => 'Each picture must be 12 MB or smaller.']);
        if ($validator->fails()) {
            return $this->jsonFail($validator->errors()->first(), 422);
        }

        $album = AsGalleryAlbum::where('croppingScheduleId', $schedule->id)
            ->where('deleteStatus', 1)->find((int) $request->input('albumId'));
        if (! $album) {
            return $this->jsonFail('Album not found.', 404);
        }

        // Where these land on the shelf. Left to the column default they all
        // took 0, and images() reads `sortOrder asc, id desc` — so every
        // picture added with + jumped ahead of a whole capture run, and a
        // multi-file + upload came out backwards among itself. Same counting
        // as Quick Capture: an upload is one act and reads as one run.
        $max = AsGalleryImage::where('albumId', $album->id)
            ->where('deleteStatus', 1)->max('sortOrder');
        $order = $max === null ? 0 : (int) $max + 1;

        $added = [];
        foreach ($request->file('images') as $file) {
            $path = MediaStore::putFile($file, 'gallery', $schedule->id);
            if ($path === null) {
                continue;
            }
            $image = AsGalleryImage::create([
                'albumId' => $album->id,
                'croppingScheduleId' => $schedule->id,
                'userId' => Auth::id(),
                'path' => $path,
                'caption' => filled($request->input('caption')) ? trim($request->input('caption')) : null,
                'sortOrder' => $order + count($added),
                'deleteStatus' => 1,
            ]);
            $added[] = ['id' => $image->id, 'url' => MediaStore::url($path), 'caption' => $image->caption];
        }

        if (! $added) {
            return $this->jsonFail('Nothing could be saved.', 500);
        }

        return $this->jsonOk(count($added) . ' ' . \Illuminate\Support\Str::plural('picture', count($added)) . ' added.', [
            'data' => ['albumId' => $album->id, 'images' => $added],
        ]);
    }

    /** Move pictures to another album — one field, however many are chosen. */
    public function imageMove(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|max:200',
            'ids.*' => 'integer',
            'albumId' => 'required|integer',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail($validator->errors()->first(), 422);
        }

        $album = AsGalleryAlbum::where('croppingScheduleId', $schedule->id)
            ->where('deleteStatus', 1)->find((int) $request->input('albumId'));
        if (! $album) {
            return $this->jsonFail('That album is no longer here.', 404);
        }

        // In the order they read in now, so a set that was a run in the old
        // album is still a run in the new one. Pictures already in the target
        // are not "moved" and are left exactly where they sit.
        $rows = AsGalleryImage::where('croppingScheduleId', $schedule->id)
            ->whereIn('id', $request->input('ids'))
            ->where('deleteStatus', 1)
            ->where('albumId', '!=', $album->id)
            ->orderBy('sortOrder')
            ->orderByDesc('id')
            ->get();

        // Changing only albumId carried each picture's OLD ordinal into the
        // new album: a 0 from the front of one shelf is a 0 at the front of
        // this one, and images() reads `sortOrder asc, id desc` — so moved
        // pictures cut into the middle of somebody's capture run. Re-seeded at
        // the tail, which is where every other writer here puts a batch, and
        // where the page shows them the moment you press Move.
        $max = AsGalleryImage::where('albumId', $album->id)
            ->where('deleteStatus', 1)->max('sortOrder');
        $order = $max === null ? 0 : (int) $max + 1;

        $moved = 0;
        foreach ($rows as $row) {
            $row->update(['albumId' => $album->id, 'sortOrder' => $order + $moved]);
            $moved++;
        }

        return $this->jsonOk($moved . ' ' . \Illuminate\Support\Str::plural('picture', $moved) . ' moved to “' . $album->title . '”.', [
            'data' => ['albumId' => $album->id, 'moved' => $moved],
        ]);
    }

    /**
     * Rename one picture (or clip): its caption and what it is about.
     *
     * Albums could be renamed from the day they existed; the pictures inside
     * them could not, so a name mistyped at capture time was a name for life.
     * Same gate as every other gallery write, and the row must belong to the
     * schedule — an id from another farm is simply not found.
     */
    public function imageRename(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $validator = Validator::make($request->all(), [
            'id' => 'required|integer',
            'caption' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail($validator->errors()->first(), 422);
        }

        $image = AsGalleryImage::where('croppingScheduleId', $schedule->id)
            ->where('deleteStatus', 1)->find((int) $request->input('id'));
        if (! $image) {
            return $this->jsonFail('That picture is no longer here.', 404);
        }

        // Blank means "take the name off", not "keep the old one" — the sheet
        // always sends both fields, so an emptied field is a decision.
        $image->update([
            'caption' => filled($request->input('caption')) ? trim((string) $request->input('caption')) : null,
            'description' => filled($request->input('description')) ? trim((string) $request->input('description')) : null,
        ]);

        return $this->jsonOk('Name saved.', [
            'data' => ['id' => $image->id, 'caption' => $image->caption, 'description' => $image->description],
        ]);
    }

    public function imageDestroy(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $ids = (array) $request->input('ids', []);
        if (! $ids) {
            return $this->jsonFail('Choose at least one picture.', 422);
        }

        $rows = AsGalleryImage::where('croppingScheduleId', $schedule->id)
            ->whereIn('id', $ids)->where('deleteStatus', 1)->get();

        foreach ($rows as $row) {
            // To the Trash: the file stays for its 30 days, so Restore brings
            // the picture back whole (App\Support\Trash deletes it after).
            $row->update(['deleteStatus' => 0]);
        }

        return $this->jsonOk($rows->count() . ' ' . \Illuminate\Support\Str::plural('picture', $rows->count()) . ' moved to the Trash.');
    }
}
