<?php

namespace App\Support;

use App\Models\AsSiteSetting;

/**
 * PayPal paid on the spot (2026-12-02, the owner: "let's add PayPal (and accept cc using PayPal as well) ... have a
 * settings added in the mother app to enable it"). The buyer pays inside PayPal's own window, with a PayPal account
 * or a debit or credit card, and the plan or credits turn on the moment PayPal says the money is in: no receipt,
 * nobody checking by hand.
 *
 * The switch, the account and the fee are set in the mother app (AniSystem > Orders > Payment settings) and kept on
 * the settings shelf under `pay.paypalApi`. A client ID and secret for each of PayPal's two worlds are kept, sandbox
 * for trying it and live for real money, and `mode` says which one is used. The secrets are sealed with a key both
 * apps derive from the token they already share (mother.media_token here, services.anisystem_media.token there),
 * so the shared database alone never gives them away. The mother app's twin is
 * AnisystemOrdersController::PAYPAL_DEFAULTS and its seal(); keep them alike.
 *
 * Not to be confused with `pay.paypal` (Region::paypal()): the PayPal address abroad buyers once sent money to by
 * hand, with a receipt after.
 */
class PaypalPay
{
    public const KEY = 'pay.paypalApi';

    public const DEFAULTS = [
        'enabled' => false,
        'mode' => 'sandbox',            // sandbox | live
        'sandboxClientId' => '',
        'sandboxSecret' => '',          // sealed
        'liveClientId' => '',
        'liveSecret' => '',             // sealed
        // What a PayPal order adds on top of the price, if anything: a share of it and a fixed amount (pesos).
        'feePercent' => 0,
        'feeFixed' => 0,
    ];

    /** The shelf as it is stored, the secrets still sealed. */
    public static function settings(): array
    {
        $stored = json_decode((string) AsSiteSetting::get(self::KEY, ''), true);
        $s = array_replace(self::DEFAULTS, is_array($stored) ? array_intersect_key($stored, self::DEFAULTS) : []);
        $s['enabled'] = filter_var($s['enabled'], FILTER_VALIDATE_BOOLEAN);
        $s['mode'] = $s['mode'] === 'live' ? 'live' : 'sandbox';
        $s['feePercent'] = max(0, min(20, round((float) $s['feePercent'], 2)));
        $s['feeFixed'] = max(0, min(500, round((float) $s['feeFixed'], 2)));

        return $s;
    }

    /**
     * The account in use: its world, client ID and secret (opened).
     *
     * @return array{mode: string, clientId: string, secret: string}
     */
    public static function account(): array
    {
        $s = self::settings();
        $mode = $s['mode'];

        return [
            'mode' => $mode,
            'clientId' => trim((string) $s[$mode . 'ClientId']),
            'secret' => self::open((string) $s[$mode . 'Secret']),
        ];
    }

    /** Switched on, with a client ID and a secret that opens: buyers are offered it. */
    public static function active(): bool
    {
        if (! self::settings()['enabled']) {
            return false;
        }
        $a = self::account();

        return $a['clientId'] !== '' && $a['secret'] !== '';
    }

    /** What a PayPal order adds to this price. */
    public static function fee(float $price): float
    {
        $s = self::settings();

        return round($price * $s['feePercent'] / 100 + $s['feeFixed'], 2);
    }

    /** PayPal's own script for the buttons, in pesos, for the account in use. */
    public static function sdkUrl(string $currency = 'PHP'): string
    {
        return 'https://www.paypal.com/sdk/js?' . http_build_query([
            'client-id' => self::account()['clientId'],
            'currency' => strtoupper($currency),
            'intent' => 'capture',
            'components' => 'buttons',
            // Pay Later and Venmo are not for a farmer in the Philippines; PayPal and the card button stay.
            'disable-funding' => 'paylater,venmo',
        ]);
    }

    // ------------------------------------------------------------------
    // The seal on the secrets (the mother app seals, this app opens)
    // ------------------------------------------------------------------

    public static function seal(string $plain): string
    {
        $key = self::sealKey();
        if ($plain === '' || $key === null) {
            return '';
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        return $cipher === false ? '' : 'v1.' . base64_encode($iv . $tag . $cipher);
    }

    /** A sealed secret, opened; '' when it is empty, not sealed by us, or sealed with another token. */
    public static function open(string $sealed): string
    {
        $key = self::sealKey();
        if (! str_starts_with($sealed, 'v1.') || $key === null) {
            return '';
        }
        $raw = base64_decode(substr($sealed, 3), true);
        if ($raw === false || strlen($raw) <= 28) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

        return $plain === false ? '' : $plain;
    }

    private static function sealKey(): ?string
    {
        $token = (string) config('mother.media_token');

        return $token === '' ? null : hash('sha256', 'anee.io paypal|' . $token, true);
    }
}
