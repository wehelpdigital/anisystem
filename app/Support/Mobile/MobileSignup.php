<?php

namespace App\Support\Mobile;

use App\Models\AsOrder;
use App\Models\User;
use App\Support\EmailConfirm;
use App\Support\Offer;
use App\Support\Plans;
use App\Support\Region;
use App\Support\SignupAnswers;
use App\Support\SignupFlow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Signing up from the phone app: the plan, the details, the payment and the code, in the website's order and under its
 * rules (SignupFlow, RegisterController). The app has no cookie, so it says which phone it is (X-Anee-Phone, a random
 * word it made for itself) and a visitor's offer clock is kept under that.
 */
final class MobileSignup
{
    /** Whether this is the app before anyone signed in, on one of its own signup doors. */
    public static function guest(Request $request): bool
    {
        return $request->headers->has('X-Anee-App') && $request->routeIs('mobile.signup*');
    }

    /** Where this phone's offer clock is kept, or null when it did not say which phone it is. */
    public static function clockKey(Request $request): ?string
    {
        $phone = (string) $request->headers->get('X-Anee-Phone', '');

        return self::guest($request) && preg_match('/^[A-Za-z0-9\-]{16,64}$/', $phone) ? 'offer.phone.' . sha1($phone) : null;
    }

    /** The plans, walked through before there is an account. */
    public static function plans(Request $request): JsonResponse
    {
        $ladder = Plans::ladder();
        $to = Plans::alias((string) $request->query('to', ''));

        return MobileAccount::plans(['start' => in_array($to, $ladder, true) ? $to : $ladder[0], 'now' => 'none'], null, 'signup');
    }

    /** What the details form asks. */
    public static function form(): JsonResponse
    {
        $rows = fn (array $m) => array_map(fn ($k) => ['key' => (string) $k, 'name' => (string) $m[$k]], array_keys($m));
        $country = Region::intlOpen() ? Region::code() : Region::HOME;
        $phone = Region::phone($country);

        return response()->json(['success' => true, 'data' => [
            'who' => $rows(User::OCCUPATIONS), 'provinces' => SignupAnswers::PROVINCES, 'crops' => $rows(SignupAnswers::CROPS),
            'purposes' => $rows(SignupAnswers::STUDENT_PURPOSES), 'heard' => $rows(SignupAnswers::HEARD), 'country' => $country,
            'phone' => ['hint' => (string) ($phone['hint'] ?? ''), 'place' => (string) ($phone['placeholder'] ?? ''), 'error' => (string) ($phone['error'] ?? ''),
                'rule' => (string) preg_replace('#^/(.*)/[a-z]*$#s', '$1', (string) ($phone['regex'] ?? ''))],
            'first' => (string) Region::t('firstNameExample'), 'last' => (string) Region::t('lastNameExample'),
            'from' => Plans::money(Plans::startsFor()),
        ]]);
    }

    /** The account made (or found again), with the token that carries it on to the payment. */
    public static function in(User $user, Request $request, string $say): JsonResponse
    {
        // The clock they were shown is the clock they pay by.
        if (($key = self::clockKey($request)) && ($ends = (int) Cache::get($key, 0)) && ! Cache::has('offer.app.' . $user->id)) {
            Cache::put('offer.app.' . $user->id, $ends, max(60, $ends + Offer::REST_SECONDS - time()));
        }

        return response()->json(['success' => true, 'message' => $say, 'token' => MobileToken::make($user), 'user' => self::user($user, $request)]);
    }

    /** Who signed in, as the app keeps them. A step says what is still to be done before the farm opens. */
    public static function user(User $user, Request $request): array
    {
        return ['id' => (int) $user->id, 'firstName' => (string) $user->firstName, 'name' => $user->full_name, 'initials' => $user->initials, 'step' => self::step($user, $request)];
    }

    /** 'plans', 'pay', 'code', or '' once the registration is finished. */
    public static function step(User $user, Request $request): string
    {
        $pending = $user->status === 'pending';
        if (! $pending && ! EmailConfirm::needed($user)) {
            return '';
        }

        return $pending && ! SignupFlow::paid($user) ? (SignupFlow::plan($user, $request) ? 'pay' : 'plans') : 'code';
    }

    /** Where this registration stands, and all its next page shows. $rest: the new code button waits a minute. */
    public static function state(User $user, Request $request, bool $rest = false, string $say = ''): JsonResponse
    {
        $order = AsOrder::where('userId', $user->id)->where('kind', 'plan')->whereIn('status', [AsOrder::REVIEW, AsOrder::APPROVED])->latest('id')->first();
        $plan = SignupFlow::plan($user, $request);

        return response()->json(['success' => true, 'message' => $say, 'data' => [
            'step' => self::step($user, $request), 'item' => $plan ? $plan . ':month' : '', 'email' => (string) $user->email, 'existing' => $user->status === 'active',
            'reachable' => EmailConfirm::reachable($user), 'rest' => $rest ? 60 : 0, 'hours' => EmailConfirm::CODE_HOURS,
            'order' => $order ? ['approved' => $order->status === AsOrder::APPROVED, 'name' => (string) $order->itemName, 'number' => (string) $order->orderNumber] : null,
        ]])->header('Cache-Control', 'no-store');
    }
}
