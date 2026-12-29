<?php

namespace App\Support\Mobile;

use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\FarmerStories;
use App\Support\FieldPack;
use App\Support\LandingPage;
use App\Support\ManualPay;
use App\Support\MediaStore;
use App\Support\Offer;
use App\Support\Plans;
use App\Support\Region;
use App\Support\Tier;
use App\Support\UserHats;
use App\Support\WorkerContext;
use Illuminate\Http\JsonResponse;

/** The account, the plan, the checkout, the settings and the help requests, as the phone app draws them. */
final class MobileAccount
{
    private const WORK = ['Farm Owner', 'Agriculturist', 'Farm Worker', 'Tenant Farmer', 'Farm Manager', 'Agri Technician', 'Agronomist', 'Livestock Raiser', 'Fisherfolk', 'Agri Student', 'Agri Entrepreneur', 'Other'];

    private static function send(array $data, array $more = []): JsonResponse
    {
        return response()->json(['success' => true, 'at' => now()->toIso8601String(), 'data' => $data] + $more);
    }

    public static function said(string $message, array $data = []): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => (object) $data]);
    }

    private static function face(?User $u): string
    {
        return $u && filled($u->avatarPath) ? (string) MediaStore::url($u->avatarPath) : '';
    }

    /** The account menu: who is in, the farms they can stand in, and what waits for them. */
    public static function menu(User $u): JsonResponse
    {
        $at = WorkerContext::activeGrant();
        $farms = [];
        if (WorkerContext::grants()->isNotEmpty()) {
            $farms[] = ['id' => (int) $u->id, 'name' => 'My own farm', 'own' => true, 'on' => $at === null, 'face' => self::face($u), 'initials' => (string) ($u->initials ?: '?'),
                'says' => WorkerContext::ownsSchedules() ? 'Your own schedules and land' : 'Your own account, ready for a first schedule'];
            foreach (WorkerContext::grants() as $g) {
                $farms[] = ['id' => (int) $g->bossUserId, 'name' => (string) (optional($g->boss)->full_name ?: 'Farm'), 'own' => false, 'on' => $at !== null && (int) $at->bossUserId === (int) $g->bossUserId,
                    'face' => self::face($g->boss), 'initials' => (string) (optional($g->boss)->initials ?: '?'), 'says' => (string) $g->reachSay()];
            }
        }

        return self::send([
            'name' => (string) $u->full_name, 'first' => (string) $u->firstName, 'email' => (string) $u->email, 'face' => self::face($u), 'initials' => (string) ($u->initials ?: '?'),
            'worker' => $at !== null, 'boss' => $at ? (string) (optional($at->boss)->full_name ?: 'a farm') : '', 'farms' => $farms,
            'anee' => (bool) $u->canUseAi(),
            'aneeSay' => $u->canUseAi() ? '' : Tier::say(Tier::unlocksAt('ai'), 'Anee comes with {plan}. Her chat and analyses run on credits, sold separately.'),
            'tickets' => (int) SupportTicket::where('userId', $u->id)->where('deleteStatus', 1)->whereIn('status', ['open', 'answered'])->count(),
        ]);
    }

    /** My Account: the profile form, with the words the country asks for. */
    public static function profile(User $u): JsonResponse
    {
        $c = Region::of($u);
        $phone = Region::phone($c);
        $where = Region::address($c);
        $div = Region::divisions($c);

        return self::send([
            'name' => (string) $u->full_name, 'email' => (string) $u->email, 'face' => self::face($u), 'initials' => (string) ($u->initials ?: '?'),
            'cover' => filled($u->coverPath) ? (string) MediaStore::url($u->coverPath) : '', 'coverPos' => (int) ($u->coverPos ?? 50),
            'firstName' => (string) $u->firstName, 'lastName' => (string) $u->lastName, 'phone' => (string) $u->phone, 'city' => (string) $u->city, 'province' => (string) $u->province,
            'headline' => (string) $u->headline, 'bio' => (string) $u->bio, 'occupation' => (string) $u->occupation, 'profession' => (string) $u->profession,
            'yearsFarming' => $u->yearsFarming === null ? '' : (string) $u->yearsFarming, 'farmSize' => (string) $u->farmSize, 'cropsGrown' => (string) $u->cropsGrown, 'farmingMethod' => (string) $u->farmingMethod,
            'allowMessages' => (bool) ($u->allowMessages ?? 1),
            'flag' => Region::flag($c), 'country' => Region::name($c), 'phoneHint' => (string) ($phone['hint'] ?? ''), 'phoneEg' => (string) ($phone['placeholder'] ?? ''),
            'cityName' => (string) ($where['city']['label'] ?? 'City'), 'cityEg' => (string) ($where['city']['placeholder'] ?? ''),
            'regionName' => (string) ($where['region']['label'] ?? 'State / Region'), 'regionEg' => (string) ($where['region']['placeholder'] ?? ''),
            'regions' => $div['mode'] === 'list' ? array_values((array) $div['list']) : [],
            'headlineEg' => Region::ph() ? 'e.g. Rice farmer from Nueva Ecija · 12 years in the field' : 'e.g. Corn farmer from Iowa · 12 years in the field',
            'occupations' => collect(User::OCCUPATIONS)->map(fn ($n, $k) => ['key' => $k, 'name' => $n])->values()->all(),
            'work' => self::WORK,
        ]);
    }

    /** An offer's end in the app's own terms: how long is left, so the phone's clock being wrong does no harm. */
    private static function clock(): array
    {
        return ['left' => Offer::left()];
    }

    /** My Subscription. */
    public static function subscription(array $v): JsonResponse
    {
        $u = $v['user'];
        $tier = $u->planTier();
        $rank = ManualPay::rank($tier);
        $admin = $tier === 'admin';
        $active = $v['active'];
        $sub = $v['subscription'];
        $status = $active ? 'active' : $sub?->effective_status;
        $days = $active?->daysRemaining();
        $soon = $active && $days !== null && $days <= 7 && $v['upcoming']->isEmpty();
        $all = $active ? max(1, (int) ($active->startsAt?->copy()->startOfDay()->diffInDays($active->expiresAt) ?? $active->durationDays)) : 1;
        $cap = Tier::limit('storageGb');
        $used = round(Tier::storageUsed() / 1073741824, 2);
        $paid = $rank > 0 && ! $admin;
        $next = $admin ? null : Plans::next($paid ? $tier : 'none');
        $worker = WorkerContext::inWorkerContext();
        $grace = $active && str_starts_with((string) $active->planKey, 'grace-');
        $price = function (string $t) use ($u) {
            $now = Plans::priceFor($t, $u);
            $was = Plans::was($t);

            return ['price' => Plans::money($now), 'was' => $was > $now ? Plans::money($was) : ''];
        };
        $adds = $next ? Plans::adds($next) : [];
        $wait = $v['reviewPlan'];

        return self::send([
            'admin' => $admin, 'worker' => $worker, 'suspended' => $v['locked'] && $status === 'suspended', 'locked' => (bool) $v['locked'],
            'waiting' => $wait ? ['order' => (string) $wait->orderNumber, 'name' => $wait->shownName(), 'hours' => (int) ManualPay::settings()['reviewHours']] : null,
            'plan' => $active ? ['name' => Plans::name($tier) ?: Plans::shownName($active->planName), 'line' => Plans::shownName($active->planName) . ($active->orderNumber ? ' · ' . $active->orderNumber : ''),
                'days' => (int) $days, 'part' => max(0, min(1, ($days ?? 0) / $all)), 'soon' => (bool) $soon, 'until' => (string) $active->expiresAt?->format('M j, Y')] : null,
            'next' => $v['upcoming']->map(fn ($n) => ['name' => Plans::shownName($n->planName), 'dates' => $n->startsAt->format('M j') . ' to ' . $n->expiresAt->format('M j, Y')])->values()->all(),
            'ended' => ! $active && $status === 'expired' && $sub?->expiresAt ? 'Your ' . Plans::shownName($sub->planName) . ' ended ' . $sub->expiresAt->format('M j, Y') . '. Your data is still here.' : '',
            'storage' => $cap === 0 ? null : ['used' => $used . ' GB', 'cap' => $cap === null ? 'unlimited' : $cap . ' GB', 'part' => $cap === null ? null : min(1, $used / $cap)],
            'paid' => $paid, 'payLine' => (Region::ph() ? 'Pay from any bank or wallet app.' : 'Pay by PayPal.') . ' Nothing renews by itself.',
            'renew' => $paid ? $price($tier) + ['name' => Plans::name($tier), 'item' => $tier . ':month', 'grace' => $grace,
                'after' => $active ? (string) ($v['upcoming']->last() ?? $active)->expiresAt?->format('M j, Y') : ''] : null,
            'above' => $next ? $price($next) + ['name' => Plans::name($next), 'to' => $next, 'more' => max(0, count($adds) - 5),
                'adds' => array_map(fn ($t) => ['name' => $t['name'], 'icon' => $t['icon']], array_slice($adds, 0, 5)), 'credits' => collect($adds)->contains('credits', true) ? Plans::CREDITS_NOTE : ''] : null,
            'orders' => $v['orders']->map(fn ($o) => ['order' => (string) $o->orderNumber, 'name' => $o->shownName(), 'line' => $o->orderNumber . ' · ' . $o->methodLabel() . ' · ' . $o->created_at?->timezone('Asia/Manila')->format('M j, Y'),
                'status' => (string) $o->status, 'label' => $o->statusLabel(), 'total' => Region::money((float) $o->total)])->values()->all(),
            'history' => $v['history']->map(fn ($r) => ['name' => Plans::shownName($r->planName), 'status' => (string) $r->effective_status, 'price' => Region::money($r->price),
                'line' => ($r->orderNumber ? $r->orderNumber . ' · ' : '') . ($r->startsAt && $r->expiresAt ? $r->startsAt->format('M j, Y') . ' to ' . $r->expiresAt->format('M j, Y') : (string) $r->created_at?->format('M j, Y'))])->values()->all(),
        ] + self::clock());
    }

    /** Choosing a plan: one step for each plan from the first one offered up, with what it adds and both its prices. */
    public static function plans(array $v, ?User $u, string $mode = 'member'): JsonResponse
    {
        $ladder = Plans::ladder();
        $basic = Plans::basics();
        $count = [];
        $run = count($basic);
        foreach ($ladder as $k) {
            $run += count(Plans::adds($k));
            $count[$k] = $run;
        }
        $steps = [];
        $below = null;
        foreach (array_slice($ladder, (int) array_search($v['start'], $ladder, true)) as $i => $t) {
            $offer = Plans::offer($t);
            $was = Plans::was($t);
            $adds = Plans::adds($t);
            $cards = $below === null ? array_merge(array_values($adds), array_values($basic)) : array_values($adds);
            $steps[] = [
                'tier' => $t, 'name' => Plans::name($t), 'tag' => (string) (Plans::row($t)['tagline'] ?? ''),
                'offer' => Plans::money($offer), 'was' => Plans::money($was), 'save' => Plans::money($was - $offer), 'keep' => $u && Plans::keepsOffer($u, $t),
                'moreOffer' => $below ? Plans::money($offer - Plans::offer($below)) : '', 'moreWas' => $below ? Plans::money($was - Plans::was($below)) : '',
                'below' => $below ? Plans::name($below) : '', 'had' => $below ? $count[$below] : 0, 'new' => count($adds), 'all' => $count[$t],
                'tools' => array_map(fn ($c) => ['name' => (string) $c['name'], 'line' => (string) $c['line'], 'icon' => (string) $c['icon']], $cards),
                'credits' => collect($cards)->contains('credits', true) ? Plans::CREDITS_NOTE : '',
            ];
            $below = $t;
        }
        $wait = $v['waiting'] ?? null;
        $grace = $v['grace'] ?? null;
        $grant = WorkerContext::inWorkerContext() ? null : WorkerContext::grants();

        return self::send([
            'mode' => $mode, 'now' => (string) $v['now'], 'nowName' => (string) ($v['nowName'] ?? ''), 'ended' => (bool) ($v['ended'] ?? false), 'steps' => $steps,
            'waiting' => $wait ? ['order' => (string) $wait->orderNumber, 'name' => $wait->shownName(), 'hours' => 0] : null,
            'grace' => $grace ? ['name' => Plans::name('binhi'), 'ends' => $grace->expiresAt->timezone('Asia/Manila')->format('F j, g:i A')] : null,
            'work' => $grant && $grant->isNotEmpty() ? ['boss' => (int) $grant->first()->bossUserId,
                'says' => 'You also work at ' . ($grant->count() === 1 ? ($grant->first()->boss?->full_name ?? 'a farm') . '\'s farm' : $grant->count() . ' farms') . '.'] : null,
            'stories' => self::stories(),
        ] + self::clock());
    }

    /** Real farmers' own words only: the made up samples stay on the website until the owner writes real ones. */
    private static function stories(): array
    {
        $got = FarmerStories::get();
        if ($got['samples']) {
            return [];
        }

        return array_map(fn ($t) => ['name' => trim((string) $t['name']), 'role' => trim((string) ($t['role'] ?? '')), 'place' => trim((string) ($t['location'] ?? '')), 'result' => trim((string) ($t['result'] ?? '')),
            'quote' => trim((string) ($t['quote'] ?? '')), 'stars' => min(5, max(0, (int) ($t['rating'] ?? 0))), 'photo' => (string) LandingPage::photoUrl($t['photo'] ?? null)], array_values($got['items']));
    }

    /** The farm a worker stands in has no plan. */
    public static function farmEnded(string $farm): JsonResponse
    {
        return self::send(['farm' => $farm]);
    }

    /** The checkout, on a thing to buy or on an order already open. */
    public static function checkout(array $v): JsonResponse
    {
        $item = $v['item'];
        $order = $v['order'];
        $u = $v['user'];
        $pay = $v['pay'];
        $kind = (string) ($item['kind'] ?? $order?->kind);
        $plan = $kind === 'plan';
        $price = $order ? (float) $order->price : (float) $item['price'];
        $was = $plan && $item ? (float) Plans::was($item['tier']) : 0;
        $now = ManualPay::rank($v['current']);
        $new = $plan && $item ? ManualPay::rank($item['tier']) : 0;
        $says = '';
        if ($plan && $item) {
            $on = $u->activeSubscription();
            $grace = $on && str_starts_with((string) $on->planKey, 'grace-') ? $on : null;
            $name = Plans::name($v['current']);
            $says = match (true) {
                $grace && $new === $now => 'Starts when your free week ends on ' . $grace->expiresAt?->format('M j') . '.',
                $new > $now && $now > 0 => 'An upgrade from your ' . $name . ' plan. Starts once approved.',
                $new === $now => 'Adds 30 days after your current plan ends.',
                $new < $now => 'Starts when your current ' . $name . ' plan ends.',
                default => 'Starts once approved.',
            } . (($item['credits'] ?? 0) > 0 ? ' Comes with ' . number_format($item['credits']) . ' AI credits.' : ' AI credits are sold separately.');
        } elseif ($kind === 'addon') {
            $says = 'The Weed Control Helper, Pest Finder, Disease Finder, Nutrient Deficiency Finder and Variety Finder for 30 days. That is ' . FieldPack::perDay() . '.';
        } elseif ($item) {
            $says = 'AI credits never expire.';
        }
        $lines = fn ($s) => trim((string) $s);

        return self::send([
            'item' => (string) ($item['key'] ?? $order?->itemKey), 'kind' => $kind, 'name' => (string) ($order?->shownName() ?? $item['name']), 'says' => $says,
            'price' => Region::money($price), 'was' => $was > $price ? Region::money($was) : '', 'ph' => (bool) $v['isPh'], 'signup' => (bool) $v['signup'],
            'hours' => (int) $pay['reviewHours'], 'quick' => $plan && (bool) $pay['aiAutoApprove'],
            // PayPal's own window is a web page of theirs, so the app keeps that way locked and takes the QR and the bank.
            'ways' => collect($v['methods'])->map(fn ($m, $k) => ['key' => $k, 'name' => $m['online'] ? 'PayPal or card' : $m['label'], 'ready' => (bool) $m['ready'] && ! $m['online'],
                'fee' => (float) ($v['fees'][$k] ?? 0) > 0 ? Region::money((float) $v['fees'][$k]) : '', 'total' => Region::money($price + (float) ($v['fees'][$k] ?? 0))])->values()->all(),
            'qr' => (string) $v['qrUrl'], 'qrName' => (string) $pay['gcashName'], 'qrNumber' => ManualPay::spacedNumber(),
            'bank' => ['name' => $lines($pay['bankName']), 'holder' => $lines($pay['bankAccountName']), 'number' => $lines($pay['bankAccountNumber']), 'branch' => $lines($pay['bankBranch']), 'note' => $lines($pay['bankNote'])],
            'paypal' => ['email' => $lines($v['paypal']['email'] ?? ''), 'link' => $lines($v['paypal']['link'] ?? '')],
            'order' => $v['orderJson'],
        ]);
    }

    /** The help requests. */
    public static function tickets($rows): JsonResponse
    {
        return self::send([
            'kinds' => collect(SupportTicket::CATEGORIES)->map(fn ($n, $k) => ['key' => $k, 'name' => $n])->values()->all(),
            'rows' => $rows->map(fn ($t) => self::ticket($t) + ['line' => (SupportTicket::CATEGORIES[$t->category] ?? 'General') . ' · ' . $t->messages_count . ' ' . str('message')->plural($t->messages_count) . ' · updated ' . $t->updated_at?->diffForHumans()])->values()->all(),
        ]);
    }

    private static function ticket(SupportTicket $t): array
    {
        return ['id' => (int) $t->id, 'number' => (string) $t->ticketNumber, 'subject' => (string) $t->subject, 'status' => (string) $t->status];
    }

    /** One help request and everything said in it. */
    public static function thread(SupportTicket $t, $messages): JsonResponse
    {
        return self::send(self::ticket($t) + [
            'line' => (SupportTicket::CATEGORIES[$t->category] ?? 'General') . ' · opened ' . $t->created_at?->diffForHumans(),
            'said' => $messages->map(fn ($m) => ['id' => (int) $m->id, 'team' => $m->authorType === 'admin', 'who' => (string) ($m->authorType === 'admin' ? ($m->authorName ?: 'Support team') : ($m->authorName ?: 'You')),
                'when' => (string) $m->created_at?->diffForHumans(), 'html' => ($m->bodyFormat ?? 'text') === 'html', 'text' => (string) $m->body])->values()->all(),
        ]);
    }
}
