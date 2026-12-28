<?php

namespace App\Http\Controllers\Manager;

use App\Models\AsBaleEntry;
use App\Models\AsGlobalWorker;
use App\Models\AsScheduleWorker;
use App\Support\Bale;
use App\Support\MediaStore;
use App\Support\WorkerContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The Bale Record (salary advance), a season module (2026-12-24). The owner's alone, like the Workers module: what
 * a worker borrowed is between the owner and that worker, not something the rest of the crew reads.
 * See App\Support\Bale for how a balance is read.
 */
class BaleController extends BaseScheduleController
{
    private const MAX_PHOTOS = 6;

    private function refuseWorker(): ?\Illuminate\Http\JsonResponse
    {
        return WorkerContext::inWorkerContext() ? $this->jsonFail('Only the farm owner keeps the bale record.', 403) : null;
    }

    /** GET /app/sm-bale?id={scheduleId} */
    public function page(Request $request)
    {
        if (\App\Support\Mobile\Mobile::on($request)) {
            return $this->refuseWorker() ?? \App\Support\Mobile\MobileScreens::bale($this->schedule($request->query('id')));
        }
        if ($no = $this->workerNoAccess('the Bale Record')) {
            return $no;
        }
        $schedule = $this->schedule($request->query('id'));

        return view('sm.bale', [
            'schedule' => $schedule,
            'methods' => AsBaleEntry::METHODS,
        ]);
    }

    /** GET /app/sm-bale-list?id={scheduleId} */
    public function list(Request $request)
    {
        if ($no = $this->refuseWorker()) {
            return $no;
        }
        $schedule = $this->schedule($request->query('id'));

        return $this->jsonOk('Loaded.', ['data' => Bale::season($schedule)]);
    }

    /** GET /app/sm-bale-owed?scheduleId=&activityId= : what the activity sheet shows beside each worker. */
    public function owed(Request $request)
    {
        if ($no = $this->refuseWorker()) {
            return $no;
        }
        $schedule = $this->schedule($request->query('scheduleId'));

        return $this->jsonOk('Loaded.', ['data' => ['cards' => Bale::forSheet($schedule, $request->integer('activityId') ?: null)]]);
    }

    private function rules(string $kind): array
    {
        $methods = array_keys(AsBaleEntry::METHODS);
        if ($kind === 'advance') {
            $methods = array_values(array_diff($methods, ['pay']));
        }

        return [
            'scheduleWorkerId' => 'required|integer',
            'kind' => ['required', Rule::in(AsBaleEntry::KINDS)],
            'amount' => 'required|numeric|min:0.01|max:99999999',
            'entryDate' => 'required|date',
            'method' => ['nullable', Rule::in($methods)],
            'note' => 'nullable|string|max:2000',
            'images' => 'nullable|array|max:' . self::MAX_PHOTOS,
            'images.*' => 'string|max:500',
        ];
    }

    /** Photos may be ones already on the entry, or ones this person just uploaded here. Nothing else. */
    private function photos(Request $request, int $scheduleId, array $kept = []): array
    {
        // The app has no session between two requests: a photo it sent is known by lying in this season's own folder.
        $here = \App\Support\Mobile\Mobile::on($request) ? '#^(mm:)?([\w-]+/)*bale/' . $scheduleId . '/[\w-]+\.\w+$#D' : null;
        $mine = (array) $request->session()->get('bale.uploads', []);

        return array_values(array_unique(array_filter(
            (array) $request->input('images', []),
            fn ($p) => is_string($p) && (in_array($p, $kept, true) || in_array($p, $mine, true) || ($here && preg_match($here, $p)))
        )));
    }

    private function card(int $scheduleId, int $cardId): ?AsScheduleWorker
    {
        return AsScheduleWorker::where('croppingScheduleId', $scheduleId)->where('id', $cardId)->first();
    }

    /** POST /app/sm-bale-store {scheduleId, scheduleWorkerId, kind, amount, entryDate, method, note, images[]} */
    public function store(Request $request)
    {
        if ($no = $this->refuseWorker()) {
            return $no;
        }
        $schedule = $this->schedule($request->input('scheduleId'));
        $this->assertUnlocked($schedule);

        $v = Validator::make($request->all(), $this->rules((string) $request->input('kind')), [
            'amount.min' => 'Type how much.',
            'scheduleWorkerId.required' => 'Choose the worker.',
        ]);
        if ($v->fails()) {
            return $this->jsonFail($v->errors()->first(), 422, ['errors' => $v->errors()]);
        }
        $card = $this->card((int) $schedule->id, $request->integer('scheduleWorkerId'));
        if (! $card || (int) $card->deleteStatus !== 1) {
            return $this->jsonFail('That worker is not on this season.', 404);
        }
        $person = $card->globalWorkerId ? (int) $card->globalWorkerId : (int) AsGlobalWorker::forCard($card, (int) $schedule->anisystemUserId)->id;

        $entry = AsBaleEntry::create([
            'userId' => (int) $schedule->anisystemUserId,
            'croppingScheduleId' => (int) $schedule->id,
            'scheduleWorkerId' => (int) $card->id,
            'globalWorkerId' => $person ?: null,
            'kind' => $request->input('kind'),
            'source' => 'hand',
            'amount' => round((float) $request->input('amount'), 2),
            'entryDate' => $request->input('entryDate'),
            'method' => $request->input('method') ?: null,
            'note' => trim((string) $request->input('note')) ?: null,
            'images' => $this->photos($request, (int) $schedule->id) ?: null,
            'createdBy' => (int) Auth::id(),
            'deleteStatus' => 1,
        ]);

        return $this->jsonOk($entry->kind === 'advance' ? 'Bale recorded.' : 'Payment recorded.', ['data' => Bale::season($schedule)]);
    }

    /** POST /app/sm-bale-update?id= {scheduleId, ...same as store} : a hand entry only. */
    public function update(Request $request)
    {
        if ($no = $this->refuseWorker()) {
            return $no;
        }
        $schedule = $this->schedule($request->input('scheduleId'));
        $this->assertUnlocked($schedule);
        $entry = AsBaleEntry::where('croppingScheduleId', $schedule->id)->where('id', $this->queryId($request))->where('deleteStatus', 1)->first();
        if (! $entry) {
            return $this->jsonFail('That record is not here any more.', 404);
        }
        if ($entry->source === 'wage') {
            return $this->jsonFail('This one comes from a task. Change it in the task, under Workers.', 422);
        }
        $v = Validator::make($request->all(), $this->rules((string) $request->input('kind')));
        if ($v->fails()) {
            return $this->jsonFail($v->errors()->first(), 422, ['errors' => $v->errors()]);
        }
        $card = $this->card((int) $schedule->id, $request->integer('scheduleWorkerId'));
        if (! $card) {
            return $this->jsonFail('That worker is not on this season.', 404);
        }
        $person = $card->globalWorkerId ? (int) $card->globalWorkerId : (int) AsGlobalWorker::forCard($card, (int) $schedule->anisystemUserId)->id;

        $entry->update([
            'scheduleWorkerId' => (int) $card->id,
            'globalWorkerId' => $person ?: null,
            'kind' => $request->input('kind'),
            'amount' => round((float) $request->input('amount'), 2),
            'entryDate' => $request->input('entryDate'),
            'method' => $request->input('method') ?: null,
            'note' => trim((string) $request->input('note')) ?: null,
            'images' => $this->photos($request, (int) $schedule->id, (array) ($entry->images ?? [])) ?: null,
        ]);

        return $this->jsonOk('Saved.', ['data' => Bale::season($schedule)]);
    }

    /** DELETE /app/sm-bale-delete?id=&scheduleId= : to the Trash. */
    public function destroy(Request $request)
    {
        if ($no = $this->refuseWorker()) {
            return $no;
        }
        $schedule = $this->schedule($request->input('scheduleId'));
        $this->assertUnlocked($schedule);
        $entry = AsBaleEntry::where('croppingScheduleId', $schedule->id)->where('id', $this->queryId($request))->where('deleteStatus', 1)->first();
        if (! $entry) {
            return $this->jsonFail('That record is not here any more.', 404);
        }
        if ($entry->source === 'wage') {
            return $this->jsonFail('This one comes from a task. Change it in the task, under Workers.', 422);
        }
        $entry->update(['deleteStatus' => 0]);

        return $this->jsonOk('Deleted. It is in the Trash for 30 days.', ['data' => Bale::season($schedule)]);
    }

    /** POST /app/sm-bale-photo {scheduleId, image} : a picture for a record (a receipt, a signed note). */
    public function photo(Request $request)
    {
        if ($no = $this->refuseWorker()) {
            return $no;
        }
        $schedule = $this->schedule($request->input('scheduleId'));
        $this->assertUnlocked($schedule);
        $v = Validator::make($request->all(), [
            'image' => 'required|image|mimes:jpg,jpeg,png,webp,gif|max:8192',
        ], [
            'image.required' => 'Pick a photo to upload.',
            'image.image' => 'The file must be a picture.',
            'image.mimes' => 'Allowed types: JPG, PNG, WebP, GIF.',
            'image.max' => 'The photo is too large. The limit is 8 MB.',
        ]);
        if ($v->fails()) {
            return $this->jsonFail($v->errors()->first(), 422);
        }
        try {
            $path = MediaStore::putFile($request->file('image'), 'bale', $schedule->id);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException|\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;   // the storage wall's own answer
        } catch (\Throwable $e) {
            return $this->jsonFail('Photo upload failed: ' . $e->getMessage(), 500);
        }
        if ($path === null) {
            return $this->jsonFail('Photo upload failed.', 500);
        }
        $request->session()->put('bale.uploads', array_slice(array_merge((array) $request->session()->get('bale.uploads', []), [$path]), -60));

        return $this->jsonOk('Photo added.', ['data' => ['path' => $path, 'url' => MediaStore::url($path)]]);
    }
}
