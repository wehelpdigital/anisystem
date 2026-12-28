<?php

namespace App\Http\Controllers;

use App\Models\AsCroppingSchedule;
use App\Models\AsEquipment;
use App\Models\AsEquipmentAssignment;
use App\Models\AsEquipmentCount;
use App\Models\AsEquipmentCountLine;
use App\Models\AsEquipmentLog;
use App\Models\AsGlobalWorker;
use App\Support\EquipmentTypes;
use App\Support\MediaStore;
use App\Support\WorkerContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Equipment (2026-12-24), the owner: "the equipment inventory (this is for your farm or account as a whole) where you
 * can put what are your equipments like hose, pumps, etc. (have predefined types ...), vehicles like tractors, gallons,
 * drums and more so that you can easily check if something was stolen or count the inventory every cropping. also ...
 * asign these equipments to your workers so that they are responsible to it (have a logger when it was given, and
 * option that it is returned, etc)."
 *
 * One farm list above the seasons (as_equipment). Handing something to a worker opens an assignment (the person is a
 * Global Workers id, so it follows them across seasons) until it comes back; a count walks every item and says what is
 * missing. Every change writes a line in as_equipment_logs, so "where did the second pump go" has an answer.
 * The owner's alone: a worker in someone's farm does not manage the farm's things.
 */
class EquipmentController extends Controller
{
    private const MAX_PHOTOS = 6;

    private function ownerOnly(): ?\Illuminate\Http\JsonResponse
    {
        return WorkerContext::inWorkerContext()
            ? response()->json(['success' => false, 'message' => 'Only the farm owner manages the equipment.'], 403)
            : null;
    }

    private function me(): int
    {
        return (int) Auth::id();
    }

    private function ok(string $message, array $data = []): \Illuminate\Http\JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data]);
    }

    private function fail(string $message, int $code = 422): \Illuminate\Http\JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $code);
    }

    public function page(Request $request)
    {
        if (\App\Support\Mobile\Mobile::on($request)) {
            return $this->ownerOnly() ?? \App\Support\Mobile\MobileScreens::equipment($this->payload());
        }
        if (WorkerContext::inWorkerContext()) {
            return redirect()->route('app.dashboard')->with('error', 'Only the farm owner manages the equipment.');
        }

        return view('equipment.index', [
            'kit' => EquipmentTypes::forBrowser(),
            'conditions' => AsEquipment::CONDITIONS,
            'seasons' => AsCroppingSchedule::active()->where('anisystemUserId', $this->me())->where('deleteStatus', 1)
                ->orderByDesc('id')->limit(40)->get(['id', 'title', 'status']),
            // The roster to hand things to (Global Workers): a person once, whatever season they work.
            'workers' => AsGlobalWorker::where('userId', $this->me())->where('deleteStatus', 1)->orderBy('workerName')->get(['id', 'workerName'])
                ->map(fn ($w) => ['id' => (int) $w->id, 'name' => $w->workerName])->values(),
        ]);
    }

    /* ------------------------------------------------------------ reading */

    /** How many of each item are out with workers now: equipment id => pieces. */
    private function outByItem(array $ids = []): array
    {
        return AsEquipmentAssignment::where('userId', $this->me())->where('deleteStatus', 1)->whereNull('returnedOn')
            ->when($ids, fn ($q) => $q->whereIn('equipmentId', $ids))
            ->selectRaw('equipmentId, SUM(qty) as n')->groupBy('equipmentId')->pluck('n', 'equipmentId')
            ->map(fn ($n) => (int) $n)->all();
    }

    private function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        return $ids ? AsGlobalWorker::whereIn('id', $ids)->where('userId', $this->me())->pluck('workerName', 'id')->all() : [];
    }

    private function pics($images): array
    {
        return collect(is_array($images) ? $images : [])->filter(fn ($p) => is_string($p) && $p !== '')
            ->map(fn ($p) => ['path' => $p, 'url' => MediaStore::url($p)])->values()->all();
    }

    private function itemRow(AsEquipment $e, int $out, array $holders): array
    {
        $cat = EquipmentTypes::categoryOf($e->type);

        return [
            'id' => (int) $e->id, 'type' => $e->type, 'cat' => $cat, 'typeName' => EquipmentTypes::TYPES[$e->type][0] ?? 'Something else',
            'name' => $e->name, 'qty' => (int) $e->qty, 'unit' => $e->unit, 'brand' => $e->brand, 'model' => $e->model,
            'serialNo' => $e->serialNo, 'spec' => $e->spec, 'keptAt' => $e->keptAt,
            'boughtOn' => $e->boughtOn?->format('Y-m-d'), 'price' => $e->price !== null ? (float) $e->price : null,
            'condition' => $e->condition ?: 'good', 'images' => $this->pics($e->images), 'notes' => $e->notes,
            'out' => $out, 'here' => max(0, (int) $e->qty - $out), 'holders' => $holders,
        ];
    }

    private function assignmentRow(AsEquipmentAssignment $a, ?AsEquipment $e, array $names): array
    {
        $today = now('Asia/Manila')->toDateString();
        $due = $a->dueOn?->format('Y-m-d');

        return [
            'id' => (int) $a->id, 'equipmentId' => (int) $a->equipmentId,
            'item' => $e ? $e->name : 'Deleted item', 'cat' => $e ? EquipmentTypes::categoryOf($e->type) : 'other', 'unit' => $e?->unit ?? 'piece',
            'personId' => (int) $a->globalWorkerId, 'name' => $names[$a->globalWorkerId] ?? 'Worker',
            'qty' => (int) $a->qty, 'givenOn' => $a->givenOn?->format('Y-m-d'), 'dueOn' => $due,
            'overdue' => $due !== null && $a->returnedOn === null && $due < $today,
            'note' => $a->givenNote, 'images' => $this->pics($a->images),
            'returnedOn' => $a->returnedOn?->format('Y-m-d'), 'returnedQty' => $a->returnedQty, 'returnState' => $a->returnState, 'returnNote' => $a->returnNote,
        ];
    }

    private const SAYS = [
        'added' => 'Added', 'edited' => 'Edited', 'given' => 'Given to', 'returned' => 'Returned by', 'damaged' => 'Came back damaged from',
        'lost' => 'Lost', 'found' => 'Found more', 'counted' => 'Counted', 'missing' => 'Missing in a count', 'deleted' => 'Deleted', 'restored' => 'Put back',
    ];

    private function logRows($logs, array $items, array $names): array
    {
        return $logs->map(function ($l) use ($items, $names) {
            $e = $items[$l->equipmentId] ?? null;

            return [
                'id' => (int) $l->id, 'equipmentId' => (int) $l->equipmentId, 'item' => $e['name'] ?? 'Deleted item', 'cat' => $e['cat'] ?? 'other',
                'unit' => $e['unit'] ?? 'piece', 'action' => $l->action, 'says' => self::SAYS[$l->action] ?? ucfirst((string) $l->action),
                'qty' => $l->qty !== null ? (int) $l->qty : null, 'person' => $l->globalWorkerId ? ($names[$l->globalWorkerId] ?? 'Worker') : null,
                'note' => $l->note, 'at' => $l->happenedAt?->format('Y-m-d H:i'),
            ];
        })->values()->all();
    }

    /** The whole page in one answer: the list, who holds what, the counts, the latest history and the numbers on top. */
    private function payload(): array
    {
        $me = $this->me();
        $items = AsEquipment::where('userId', $me)->where('deleteStatus', 1)->orderBy('name')->get();
        $open = AsEquipmentAssignment::where('userId', $me)->where('deleteStatus', 1)->whereNull('returnedOn')->orderBy('givenOn')->get();
        $logs = AsEquipmentLog::where('userId', $me)->orderByDesc('happenedAt')->orderByDesc('id')->limit(80)->get();
        $counts = AsEquipmentCount::where('userId', $me)->where('deleteStatus', 1)->orderByDesc('countedOn')->orderByDesc('id')->limit(30)->get();
        $names = $this->names(array_merge($open->pluck('globalWorkerId')->all(), $logs->pluck('globalWorkerId')->all()));

        $byItem = $items->keyBy('id');
        $outRows = $open->map(fn ($a) => $this->assignmentRow($a, $byItem->get($a->equipmentId), $names))->values();
        $holders = $outRows->groupBy('equipmentId');
        $rows = $items->map(function ($e) use ($holders) {
            $mine = $holders->get($e->id, collect());

            return $this->itemRow($e, (int) $mine->sum('qty'), $mine->map(fn ($h) => ['assignmentId' => $h['id'], 'personId' => $h['personId'], 'name' => $h['name'], 'qty' => $h['qty'], 'dueOn' => $h['dueOn'], 'overdue' => $h['overdue']])->values()->all());
        })->values();

        // A log line about an item deleted since still says its name.
        $known = $rows->keyBy('id')->map(fn ($r) => ['name' => $r['name'], 'cat' => $r['cat'], 'unit' => $r['unit']])->all();
        $gone = array_diff($logs->pluck('equipmentId')->unique()->all(), array_keys($known));
        if ($gone) {
            foreach (AsEquipment::whereIn('id', $gone)->where('userId', $me)->get(['id', 'name', 'type', 'unit']) as $g) {
                $known[$g->id] = ['name' => $g->name, 'cat' => EquipmentTypes::categoryOf($g->type), 'unit' => $g->unit];
            }
        }

        $seasons = AsCroppingSchedule::whereIn('id', $counts->pluck('croppingScheduleId')->filter()->all())->pluck('title', 'id');
        $countRows = $counts->map(fn ($c) => $this->countRow($c, $seasons))->values();
        $last = $countRows->firstWhere('status', 'done');
        $worth = $items->sum(fn ($e) => $e->price !== null ? (float) $e->price * (int) $e->qty : 0);

        return [
            'items' => $rows,
            'out' => $outRows,
            'counts' => $countRows,
            'logs' => $this->logRows($logs, $known, $names),
            'stats' => [
                'items' => $rows->count(), 'pieces' => (int) $rows->sum('qty'),
                'outPieces' => (int) $outRows->sum('qty'), 'holders' => $outRows->pluck('personId')->unique()->count(),
                'overdue' => $outRows->where('overdue', true)->count(),
                'repair' => $rows->whereIn('condition', ['repair', 'broken'])->count(),
                'worth' => round($worth, 2), 'priced' => $items->whereNotNull('price')->count(),
                'lastCount' => $last ? ['id' => $last['id'], 'date' => $last['countedOn'], 'missing' => $last['summary']['missingPieces'] ?? 0] : null,
                'openCount' => $countRows->firstWhere('status', 'open')['id'] ?? null,
            ],
        ];
    }

    private function countRow(AsEquipmentCount $c, $seasons): array
    {
        return [
            'id' => (int) $c->id, 'title' => $c->title, 'countedOn' => $c->countedOn?->format('Y-m-d'), 'status' => $c->status,
            'season' => $c->croppingScheduleId ? ['id' => (int) $c->croppingScheduleId, 'title' => $seasons[$c->croppingScheduleId] ?? 'A deleted season'] : null,
            'note' => $c->note, 'summary' => $c->summary ?: null, 'finishedAt' => $c->finishedAt?->format('Y-m-d H:i'),
        ];
    }

    public function list()
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }

        return $this->ok('', $this->payload());
    }

    /** GET /app/equipment/{id}/log: one item's whole story, newest first. */
    public function log(int $id)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $e = AsEquipment::where('id', $id)->where('userId', $this->me())->first();
        if (! $e) {
            return $this->fail('That item is no longer on your list.', 404);
        }
        $logs = AsEquipmentLog::where('userId', $this->me())->where('equipmentId', $id)->orderByDesc('happenedAt')->orderByDesc('id')->limit(300)->get();
        $past = AsEquipmentAssignment::where('userId', $this->me())->where('equipmentId', $id)->where('deleteStatus', 1)->orderByDesc('givenOn')->limit(100)->get();
        $names = $this->names(array_merge($logs->pluck('globalWorkerId')->all(), $past->pluck('globalWorkerId')->all()));
        $known = [$e->id => ['name' => $e->name, 'cat' => EquipmentTypes::categoryOf($e->type), 'unit' => $e->unit]];

        return $this->ok('', [
            'logs' => $this->logRows($logs, $known, $names),
            'assignments' => $past->map(fn ($a) => $this->assignmentRow($a, $e, $names))->values(),
        ]);
    }

    /* ------------------------------------------------------------ the list */

    private function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(array_keys(EquipmentTypes::TYPES))],
            'name' => 'required|string|max:160',
            'qty' => 'required|integer|min:1|max:100000',
            'unit' => ['nullable', 'string', Rule::in(array_keys(EquipmentTypes::UNITS))],
            'brand' => 'nullable|string|max:120',
            'model' => 'nullable|string|max:120',
            'serialNo' => 'nullable|string|max:120',
            'spec' => 'nullable|string|max:160',
            'keptAt' => 'nullable|string|max:160',
            'boughtOn' => 'nullable|date',
            'price' => 'nullable|numeric|min:0|max:999999999',
            'condition' => ['nullable', 'string', Rule::in(array_keys(AsEquipment::CONDITIONS))],
            'notes' => 'nullable|string|max:4000',
            'images' => 'nullable|array|max:' . self::MAX_PHOTOS,
            'images.*' => 'string|max:500',
        ];
    }

    /** Only photos this owner uploaded here, or ones the record already had. */
    private function photos(Request $request, array $kept = []): array
    {
        // The app has no session between two requests: a photo it sent is known by lying in this owner's own folder.
        $here = \App\Support\Mobile\Mobile::on($request) ? '#^(mm:)?([\w-]+/)*equipment/' . $this->me() . '/[\w-]+\.\w+$#D' : null;
        $mine = (array) $request->session()->get('equipment.uploads', []);

        return array_slice(array_values(array_unique(array_filter(
            (array) $request->input('images', []),
            fn ($p) => is_string($p) && (in_array($p, $kept, true) || in_array($p, $mine, true) || ($here && preg_match($here, $p)))
        ))), 0, self::MAX_PHOTOS);
    }

    private function facts(Request $request): array
    {
        $type = (string) $request->input('type');
        $t = fn ($k, $max) => ($v = trim((string) $request->input($k, ''))) === '' ? null : mb_substr($v, 0, $max);

        return [
            'type' => $type, 'name' => mb_substr(trim((string) $request->input('name')), 0, 160), 'qty' => (int) $request->input('qty'),
            'unit' => $request->input('unit') ?: (EquipmentTypes::TYPES[$type][3] ?? 'piece'),
            'brand' => $t('brand', 120), 'model' => $t('model', 120), 'serialNo' => $t('serialNo', 120), 'spec' => $t('spec', 160), 'keptAt' => $t('keptAt', 160),
            'boughtOn' => $request->filled('boughtOn') ? Carbon::parse($request->input('boughtOn'))->toDateString() : null,
            'price' => is_numeric($request->input('price')) ? round((float) $request->input('price'), 2) : null,
            'condition' => $request->input('condition') ?: 'good', 'notes' => $t('notes', 4000),
        ];
    }

    private function writeLog(int $equipmentId, string $action, ?int $qty = null, ?int $personId = null, ?int $assignmentId = null, ?int $countId = null, ?string $note = null, ?Carbon $at = null): void
    {
        AsEquipmentLog::create([
            'userId' => $this->me(), 'equipmentId' => $equipmentId, 'action' => $action, 'qty' => $qty, 'globalWorkerId' => $personId,
            'assignmentId' => $assignmentId, 'countId' => $countId, 'note' => $note !== null ? mb_substr($note, 0, 500) : null,
            'byUserId' => $this->me(), 'happenedAt' => $at ?? now('Asia/Manila'),
        ]);
    }

    /** A picked day: now when it is today, the start of that day otherwise. Never ahead of now. */
    private function when(?string $date): Carbon
    {
        $now = now('Asia/Manila');
        if (! $date) {
            return $now;
        }
        $d = Carbon::parse($date, 'Asia/Manila');

        return $d->isSameDay($now) || $d->gt($now) ? $now : $d->startOfDay()->setTime(8, 0);
    }

    public function store(Request $request)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $v = Validator::make($request->all(), $this->rules(), ['name.required' => 'Give it a name.', 'type.required' => 'Pick what kind of thing it is.', 'qty.min' => 'Type how many you have.']);
        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }
        $f = $this->facts($request);
        $e = DB::transaction(function () use ($f, $request) {
            $e = AsEquipment::create($f + ['userId' => $this->me(), 'images' => $this->photos($request) ?: null, 'createdBy' => $this->me(), 'deleteStatus' => 1]);
            $this->writeLog((int) $e->id, 'added', (int) $e->qty);

            return $e;
        });

        return $this->ok($e->name . ' added.', $this->payload() + ['savedId' => (int) $e->id]);
    }

    public function update(Request $request, int $id)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $e = AsEquipment::where('id', $id)->where('userId', $this->me())->where('deleteStatus', 1)->first();
        if (! $e) {
            return $this->fail('That item is no longer on your list.', 404);
        }
        $v = Validator::make($request->all(), $this->rules(), ['name.required' => 'Give it a name.', 'qty.min' => 'Type how many you have.']);
        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }
        $f = $this->facts($request);
        $out = $this->outByItem([$id])[$id] ?? 0;
        if ($f['qty'] < $out) {
            return $this->fail($out . ' are with workers now, so the count cannot be less than ' . $out . '. Mark them returned or lost first.');
        }
        $was = (int) $e->qty;
        $changed = [];
        foreach (['name' => 'name', 'qty' => 'how many', 'condition' => 'condition', 'keptAt' => 'where it is kept', 'serialNo' => 'serial or plate', 'price' => 'price'] as $k => $say) {
            if ((string) ($e->{$k} ?? '') !== (string) ($f[$k] ?? '') && ! ($k === 'price' && (float) $e->price === (float) $f['price'] && $f['price'] !== null)) {
                $changed[] = $say;
            }
        }
        DB::transaction(function () use ($e, $f, $request, $was, $changed) {
            $e->update($f + ['images' => $this->photos($request, (array) ($e->images ?: [])) ?: null]);
            $note = $changed ? 'Changed ' . implode(', ', $changed) : null;
            if ($was !== (int) $f['qty']) {
                $note = trim(($note ? $note . '. ' : '') . 'From ' . $was . ' to ' . $f['qty']);
            }
            $this->writeLog((int) $e->id, 'edited', (int) $f['qty'] - $was ?: null, null, null, null, $note);
        });

        return $this->ok('Saved.', $this->payload() + ['savedId' => (int) $e->id]);
    }

    public function destroy(int $id)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $e = AsEquipment::where('id', $id)->where('userId', $this->me())->where('deleteStatus', 1)->first();
        if (! $e) {
            return $this->fail('That item is no longer on your list.', 404);
        }
        if ($out = $this->outByItem([$id])[$id] ?? 0) {
            return $this->fail($out . ' ' . ($out === 1 ? 'is' : 'are') . ' still with workers. Mark ' . ($out === 1 ? 'it' : 'them') . ' returned or lost first.');
        }
        DB::transaction(function () use ($e) {
            $e->update(['deleteStatus' => 0]);   // to the Trash (App\Support\Trash 'equipment')
            $this->writeLog((int) $e->id, 'deleted', (int) $e->qty);
        });

        return $this->ok($e->name . ' moved to the Trash.', $this->payload());
    }

    public function photo(Request $request)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $v = Validator::make($request->all(), [
            'image' => 'required|image|mimes:jpg,jpeg,png,webp,gif|max:8192',
        ], [
            'image.required' => 'Pick a photo to upload.',
            'image.image' => 'The file must be a picture.',
            'image.mimes' => 'Allowed types: JPG, PNG, WebP, GIF.',
            'image.max' => 'The photo is too large. The limit is 8 MB.',
        ]);
        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }
        try {
            $path = MediaStore::putFile($request->file('image'), 'equipment', $this->me());
        } catch (\Illuminate\Http\Exceptions\HttpResponseException|\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;   // the storage wall's own answer
        } catch (\Throwable $e) {
            report($e);

            return $this->fail('The photo did not upload. Try again.', 500);
        }
        if ($path === null) {
            return $this->fail('The photo did not upload. Try again.', 500);
        }
        $request->session()->put('equipment.uploads', array_slice(array_merge((array) $request->session()->get('equipment.uploads', []), [$path]), -60));

        return $this->ok('Photo added.', ['path' => $path, 'url' => MediaStore::url($path)]);
    }

    /* ------------------------------------------------------------ workers */

    /** POST /app/equipment/{id}/give {globalWorkerId, qty, givenOn, dueOn, note, images[]} */
    public function give(Request $request, int $id)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $e = AsEquipment::where('id', $id)->where('userId', $this->me())->where('deleteStatus', 1)->first();
        if (! $e) {
            return $this->fail('That item is no longer on your list.', 404);
        }
        $v = Validator::make($request->all(), [
            'globalWorkerId' => 'required|integer',
            'qty' => 'required|integer|min:1|max:100000',
            'givenOn' => 'nullable|date',
            'dueOn' => 'nullable|date',
            'note' => 'nullable|string|max:2000',
            'images' => 'nullable|array|max:' . self::MAX_PHOTOS,
        ], ['globalWorkerId.required' => 'Choose the worker.', 'qty.min' => 'Type how many.']);
        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }
        $person = AsGlobalWorker::where('id', (int) $request->input('globalWorkerId'))->where('userId', $this->me())->where('deleteStatus', 1)->first();
        if (! $person) {
            return $this->fail('That worker is not on your roster. Add them in Global Workers first.');
        }
        $qty = (int) $request->input('qty');

        $a = DB::transaction(function () use ($e, $person, $qty, $request) {
            // Read again under a lock: two quick taps must not hand out the same pump twice.
            $item = AsEquipment::where('id', $e->id)->lockForUpdate()->first();
            $out = (int) AsEquipmentAssignment::where('equipmentId', $e->id)->where('deleteStatus', 1)->whereNull('returnedOn')->sum('qty');
            $here = max(0, (int) $item->qty - $out);
            if ($qty > $here) {
                return $here;
            }
            $given = $this->when($request->input('givenOn'));
            $due = $request->filled('dueOn') ? Carbon::parse($request->input('dueOn'))->toDateString() : null;
            if ($due !== null && $due < $given->toDateString()) {
                $due = null;
            }
            $a = AsEquipmentAssignment::create([
                'userId' => $this->me(), 'equipmentId' => (int) $e->id, 'globalWorkerId' => (int) $person->id, 'qty' => $qty,
                'givenOn' => $given, 'dueOn' => $due, 'givenNote' => trim((string) $request->input('note', '')) ?: null,
                'images' => $this->photos($request) ?: null, 'givenBy' => $this->me(), 'deleteStatus' => 1,
            ]);
            $this->writeLog((int) $e->id, 'given', $qty, (int) $person->id, (int) $a->id, null, $a->givenNote, $given);

            return $a;
        });
        if (is_int($a)) {
            return $this->fail($a > 0 ? 'Only ' . EquipmentTypes::unitSays($e->unit, $a) . ($a === 1 ? ' is' : ' are') . ' free now. The rest are with workers.' : 'Every one of these is with a worker now.');
        }

        return $this->ok(EquipmentTypes::unitSays($e->unit, $qty) . ' given to ' . $person->workerName . '.', $this->payload());
    }

    /**
     * POST /app/equipment/assignment/{id}/return {returnedOn, returnedQty, state good|damaged, rest keep|lost, note}
     * Some may come back and the rest stay with the worker (a new open hand over for the rest, same day given) or
     * be lost (taken off the list, with a log line).
     */
    public function giveBack(Request $request, int $id)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $a = AsEquipmentAssignment::where('id', $id)->where('userId', $this->me())->where('deleteStatus', 1)->first();
        if (! $a || $a->returnedOn !== null) {
            return $this->fail('That was already marked returned.', 404);
        }
        $v = Validator::make($request->all(), [
            'returnedOn' => 'nullable|date',
            'returnedQty' => 'required|integer|min:0|max:' . (int) $a->qty,
            'state' => 'nullable|in:good,damaged',
            'rest' => 'nullable|in:keep,lost',
            'note' => 'nullable|string|max:2000',
        ], ['returnedQty.max' => 'They only have ' . (int) $a->qty . '.']);
        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }
        $back = (int) $request->input('returnedQty');
        $rest = (int) $a->qty - $back;
        $restMode = $request->input('rest', 'keep');
        if ($back === 0 && $restMode === 'keep') {
            return $this->fail('Type how many came back, or mark the rest as lost.');
        }
        $state = $back > 0 ? ($request->input('state') ?: 'good') : 'lost';
        $note = trim((string) $request->input('note', '')) ?: null;
        $e = AsEquipment::where('id', $a->equipmentId)->where('userId', $this->me())->first();
        $name = AsGlobalWorker::where('id', $a->globalWorkerId)->value('workerName') ?: 'the worker';

        DB::transaction(function () use ($a, $e, $back, $rest, $restMode, $state, $note, $request) {
            $at = $this->when($request->input('returnedOn'));
            $a->update(['returnedOn' => $at, 'returnedQty' => $back, 'returnState' => $state, 'returnNote' => $note, 'returnedBy' => $this->me()]);
            if ($back > 0) {
                $this->writeLog((int) $a->equipmentId, $state === 'damaged' ? 'damaged' : 'returned', $back, (int) $a->globalWorkerId, (int) $a->id, null, $note, $at);
                // One thing that came back broken needs repair; of many, the farmer says which in the list.
                if ($state === 'damaged' && $e && (int) $e->qty === 1 && in_array($e->condition, ['good', 'fair'], true)) {
                    $e->update(['condition' => 'repair']);
                }
            }
            if ($rest > 0 && $restMode === 'keep') {
                AsEquipmentAssignment::create([
                    'userId' => $this->me(), 'equipmentId' => (int) $a->equipmentId, 'globalWorkerId' => (int) $a->globalWorkerId, 'qty' => $rest,
                    'givenOn' => $a->givenOn, 'dueOn' => $a->dueOn, 'givenNote' => trim(($a->givenNote ? $a->givenNote . ' ' : '') . '(still with them after ' . $back . ' came back)'),
                    'images' => $a->images, 'givenBy' => $a->givenBy, 'deleteStatus' => 1,
                ]);
                $a->update(['qty' => $back]);   // this hand over is what came back; the rest is the new open one
            } elseif ($rest > 0 && $e) {
                $e->update(['qty' => max(0, (int) $e->qty - $rest)]);
                $this->writeLog((int) $a->equipmentId, 'lost', $rest, (int) $a->globalWorkerId, (int) $a->id, null, $note ?: 'Not returned', $at);
            }
        });

        $say = $back > 0 ? ($back . ' back from ' . $name . ($rest > 0 ? ($restMode === 'keep' ? ', ' . $rest . ' still with them.' : ', ' . $rest . ' lost.') : '.')) : 'Marked lost.';

        return $this->ok($say, $this->payload());
    }

    /**
     * POST /app/equipment/{id}/lost {qty, mode lost|found, countId, note}: some went missing from the shed (or, from a
     * count, more turned up than the list said). Changes how many the list holds, with a log line.
     */
    public function lost(Request $request, int $id)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $e = AsEquipment::where('id', $id)->where('userId', $this->me())->where('deleteStatus', 1)->first();
        if (! $e) {
            return $this->fail('That item is no longer on your list.', 404);
        }
        $v = Validator::make($request->all(), [
            'qty' => 'required|integer|min:1|max:100000',
            'mode' => 'nullable|in:lost,found',
            'countId' => 'nullable|integer',
            'note' => 'nullable|string|max:500',
        ], ['qty.min' => 'Type how many.']);
        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }
        $qty = (int) $request->input('qty');
        $found = $request->input('mode') === 'found';
        $countId = $request->filled('countId') ? (int) AsEquipmentCount::where('id', (int) $request->input('countId'))->where('userId', $this->me())->value('id') : null;
        $note = trim((string) $request->input('note', '')) ?: ($countId ? ($found ? 'Found in a count' : 'Missing in a count') : null);

        $res = DB::transaction(function () use ($e, $qty, $found, $countId, $note) {
            $item = AsEquipment::where('id', $e->id)->lockForUpdate()->first();
            if (! $found) {
                $out = (int) AsEquipmentAssignment::where('equipmentId', $e->id)->where('deleteStatus', 1)->whereNull('returnedOn')->sum('qty');
                $here = max(0, (int) $item->qty - $out);
                if ($qty > $here) {
                    return $here;
                }
            }
            $item->update(['qty' => $found ? (int) $item->qty + $qty : (int) $item->qty - $qty]);
            $this->writeLog((int) $e->id, $found ? 'found' : 'lost', $qty, null, null, $countId ?: null, $note);

            return true;
        });
        if ($res !== true) {
            return $this->fail('Only ' . EquipmentTypes::unitSays($e->unit, (int) $res) . ((int) $res === 1 ? ' is' : ' are') . ' at the farm. What is with a worker is marked lost when it is returned.');
        }

        return $this->ok($found ? 'Added ' . EquipmentTypes::unitSays($e->unit, $qty) . ' to the list.' : EquipmentTypes::unitSays($e->unit, $qty) . ' marked lost.', $this->payload());
    }

    /* ------------------------------------------------------------ counts */

    private function countOf(int $id): ?AsEquipmentCount
    {
        return AsEquipmentCount::where('id', $id)->where('userId', $this->me())->where('deleteStatus', 1)->first();
    }

    /** An open count takes in items added after it began, with what is expected of them now. */
    private function fillLines(AsEquipmentCount $c): void
    {
        $items = AsEquipment::where('userId', $this->me())->where('deleteStatus', 1)->get(['id', 'qty']);
        $have = AsEquipmentCountLine::where('countId', $c->id)->pluck('equipmentId')->all();
        $out = $this->outByItem();
        $rows = [];
        foreach ($items as $i) {
            if (in_array($i->id, $have, false)) {
                continue;
            }
            $o = $out[$i->id] ?? 0;
            $rows[] = ['countId' => (int) $c->id, 'equipmentId' => (int) $i->id, 'expectedQty' => max(0, (int) $i->qty - $o), 'outQty' => $o, 'foundQty' => null,
                'created_at' => now('Asia/Manila'), 'updated_at' => now('Asia/Manila')];
        }
        if ($rows) {
            AsEquipmentCountLine::insertOrIgnore($rows);
        }
    }

    private function countData(AsEquipmentCount $c): array
    {
        if ($c->status === 'open') {
            $this->fillLines($c);
        }
        $lines = AsEquipmentCountLine::where('countId', $c->id)->get();
        $items = AsEquipment::where('userId', $this->me())->whereIn('id', $lines->pluck('equipmentId'))->get()->keyBy('id');
        $holders = AsEquipmentAssignment::where('userId', $this->me())->where('deleteStatus', 1)->whereNull('returnedOn')->whereIn('equipmentId', $lines->pluck('equipmentId'))->get();
        $names = $this->names($holders->pluck('globalWorkerId')->all());
        // What was already settled from this count (marked lost, or added as found).
        $settled = AsEquipmentLog::where('userId', $this->me())->where('countId', $c->id)->whereIn('action', ['lost', 'found'])
            ->selectRaw('equipmentId, action, SUM(qty) as n')->groupBy('equipmentId', 'action')->get()
            ->groupBy('equipmentId')->map(fn ($g) => $g->pluck('n', 'action')->map(fn ($n) => (int) $n)->all());
        $seasons = $c->croppingScheduleId ? AsCroppingSchedule::where('id', $c->croppingScheduleId)->pluck('title', 'id') : collect();

        return [
            'count' => $this->countRow($c, $seasons),
            'lines' => $lines->map(function ($l) use ($items, $holders, $names, $settled, $c) {
                $e = $items->get($l->equipmentId);
                // A deleted item leaves an open count; a done count keeps its line as it was.
                if (! $e || ($c->status === 'open' && (int) $e->deleteStatus !== 1)) {
                    return null;
                }

                return [
                    'equipmentId' => (int) $l->equipmentId, 'name' => $e->name, 'cat' => EquipmentTypes::categoryOf($e->type), 'unit' => $e->unit,
                    'keptAt' => $e->keptAt, 'expected' => (int) $l->expectedQty, 'out' => (int) $l->outQty, 'found' => $l->foundQty, 'note' => $l->note,
                    'with' => $holders->where('equipmentId', $l->equipmentId)->map(fn ($h) => ['name' => $names[$h->globalWorkerId] ?? 'Worker', 'qty' => (int) $h->qty])->values()->all(),
                    'settled' => $settled->get($l->equipmentId, []),
                ];
            })->filter()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ];
    }

    /** POST /app/equipment/counts {title, countedOn, scheduleId, note}. One open count at a time: asking again opens it. */
    public function countStart(Request $request)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        if ($open = AsEquipmentCount::where('userId', $this->me())->where('deleteStatus', 1)->where('status', 'open')->first()) {
            return $this->ok('Your count is still open. Carry on.', $this->countData($open));
        }
        if (! AsEquipment::where('userId', $this->me())->where('deleteStatus', 1)->exists()) {
            return $this->fail('Add your equipment first. Then count it.');
        }
        $v = Validator::make($request->all(), [
            'title' => 'nullable|string|max:160', 'countedOn' => 'nullable|date', 'scheduleId' => 'nullable|integer', 'note' => 'nullable|string|max:2000',
        ]);
        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }
        $sid = $request->filled('scheduleId')
            ? (int) AsCroppingSchedule::where('id', (int) $request->input('scheduleId'))->where('anisystemUserId', $this->me())->where('deleteStatus', 1)->value('id')
            : null;
        $c = DB::transaction(function () use ($request, $sid) {
            $c = AsEquipmentCount::create([
                'userId' => $this->me(), 'croppingScheduleId' => $sid ?: null,
                'title' => trim((string) $request->input('title', '')) ?: null,
                'countedOn' => $request->filled('countedOn') ? Carbon::parse($request->input('countedOn'))->toDateString() : now('Asia/Manila')->toDateString(),
                'status' => 'open', 'note' => trim((string) $request->input('note', '')) ?: null, 'createdBy' => $this->me(), 'deleteStatus' => 1,
            ]);
            $this->fillLines($c);

            return $c;
        });

        return $this->ok('Count started. Go through each item and type how many you see.', $this->countData($c));
    }

    public function countShow(int $id)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $c = $this->countOf($id);

        return $c ? $this->ok('', $this->countData($c)) : $this->fail('That count is no longer here.', 404);
    }

    /** POST /app/equipment/counts/{id}/line {equipmentId, found (null clears), note} */
    public function countLine(Request $request, int $id)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $c = $this->countOf($id);
        if (! $c || $c->status !== 'open') {
            return $this->fail('This count is finished. Start a new one to count again.');
        }
        $v = Validator::make($request->all(), ['equipmentId' => 'required|integer', 'found' => 'nullable|integer|min:0|max:100000', 'note' => 'nullable|string|max:500']);
        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }
        $line = AsEquipmentCountLine::where('countId', $c->id)->where('equipmentId', (int) $request->input('equipmentId'))->first();
        if (! $line) {
            return $this->fail('That item is not in this count.', 404);
        }
        $line->update([
            'foundQty' => $request->input('found') === null || $request->input('found') === '' ? null : (int) $request->input('found'),
            'note' => $request->has('note') ? (trim((string) $request->input('note')) ?: null) : $line->note,
        ]);

        return $this->ok('', ['equipmentId' => (int) $line->equipmentId, 'found' => $line->foundQty]);
    }

    /** POST /app/equipment/counts/{id}/finish: what is missing, what is extra, and a log line for each item counted. */
    public function countFinish(int $id)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $c = $this->countOf($id);
        if (! $c || $c->status !== 'open') {
            return $this->fail('This count is already finished.');
        }
        $data = $this->countData($c);
        $lines = collect($data['lines']);
        $checked = $lines->whereNotNull('found');
        if ($checked->isEmpty()) {
            return $this->fail('Count at least one item before you finish.');
        }
        $missing = $checked->filter(fn ($l) => $l['found'] < $l['expected'])->map(fn ($l) => ['equipmentId' => $l['equipmentId'], 'name' => $l['name'], 'unit' => $l['unit'], 'n' => $l['expected'] - $l['found']])->values();
        $extra = $checked->filter(fn ($l) => $l['found'] > $l['expected'])->map(fn ($l) => ['equipmentId' => $l['equipmentId'], 'name' => $l['name'], 'unit' => $l['unit'], 'n' => $l['found'] - $l['expected']])->values();
        $summary = [
            'items' => $lines->count(), 'checked' => $checked->count(), 'notChecked' => $lines->count() - $checked->count(),
            'missing' => $missing->all(), 'missingPieces' => (int) $missing->sum('n'), 'extra' => $extra->all(), 'extraPieces' => (int) $extra->sum('n'),
            'allHere' => $missing->isEmpty() && $lines->count() === $checked->count(),
        ];
        $at = now('Asia/Manila');
        DB::transaction(function () use ($c, $checked, $summary, $at) {
            // One insert for every item counted (the live database is a quarter second away per statement).
            AsEquipmentLog::insert($checked->map(function ($l) use ($c, $at) {
                $short = $l['expected'] - $l['found'];

                return [
                    'userId' => $this->me(), 'equipmentId' => $l['equipmentId'], 'action' => $short > 0 ? 'missing' : 'counted', 'qty' => $short > 0 ? $short : $l['found'],
                    'globalWorkerId' => null, 'assignmentId' => null, 'countId' => (int) $c->id,
                    'note' => 'Found ' . $l['found'] . ' of ' . $l['expected'] . ($l['out'] ? ', ' . $l['out'] . ' with workers' : ''),
                    'byUserId' => $this->me(), 'happenedAt' => $at, 'created_at' => $at, 'updated_at' => $at,
                ];
            })->values()->all());
            $c->update(['status' => 'done', 'finishedAt' => $at, 'summary' => $summary]);
        });
        // The count as it now stands, from what was just read: nothing was settled on an open count.
        $data['count'] = array_merge($data['count'], ['status' => 'done', 'summary' => $summary, 'finishedAt' => $at->format('Y-m-d H:i')]);

        return $this->ok($summary['allHere'] ? 'Count finished. Everything is there.' : 'Count finished.', $data + ['page' => $this->payload()]);
    }

    public function countDestroy(int $id)
    {
        if ($no = $this->ownerOnly()) {
            return $no;
        }
        $c = $this->countOf($id);
        if (! $c) {
            return $this->fail('That count is no longer here.', 404);
        }
        $c->update(['deleteStatus' => 0]);

        return $this->ok($c->status === 'open' ? 'Count cancelled.' : 'Count deleted.', $this->payload());
    }
}
