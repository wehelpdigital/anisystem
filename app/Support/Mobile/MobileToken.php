<?php

namespace App\Support\Mobile;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;

/**
 * The phone app's sign in token.
 *
 * Sealed with the app key and carrying who, since when and until when, so no table is needed. It also carries a
 * print of the password: changing the password signs every phone out. It is sent only in the Authorization header,
 * which a browser never adds by itself, so a request that has one needs no form token.
 */
final class MobileToken
{
    /** Days a phone stays signed in after its last visit (the header slides it, see MobileSignIn). */
    public const DAYS = 30;

    public static function make(User $user): string
    {
        return Crypt::encryptString(json_encode([
            'v' => 1,
            'u' => (int) $user->id,
            'p' => self::print($user),
            'i' => now()->getTimestamp(),
            'e' => now()->addDays(self::DAYS)->getTimestamp(),
        ]));
    }

    /** @return array{0:User,1:int}|null  the member and when the token was made */
    public static function read(string $token): ?array
    {
        try {
            $t = json_decode(Crypt::decryptString($token), true, 4, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            return null;
        }
        if (! is_array($t) || ($t['v'] ?? 0) !== 1 || (int) ($t['e'] ?? 0) < now()->getTimestamp()) {
            return null;
        }
        $user = User::active()->find((int) ($t['u'] ?? 0));
        if (! $user || ! in_array($user->status, ['pending', 'active'], true)
            || ! hash_equals(self::print($user), (string) ($t['p'] ?? ''))) {
            return null;
        }

        return [$user, (int) $t['i']];
    }

    private static function print(User $user): string
    {
        return substr(hash_hmac('sha256', $user->id . '|' . $user->password, (string) config('app.key')), 0, 32);
    }
}
