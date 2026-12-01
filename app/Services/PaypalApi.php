<?php

namespace App\Services;

use App\Support\PaypalPay;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * PayPal's Orders API (v2), with the account set in the mother app (PaypalPay). Only the calls: PaypalCheckout
 * decides what an answer means. The same shape as the mother app's Games PayPal.
 *
 *   createOrder()  a CAPTURE order the buyer approves in PayPal's window
 *   order()        an order as it stands
 *   capture()      takes the money of an approved order (idempotent: the PayPal-Request-Id is the order's own)
 *   test()         whether the saved client ID and secret work (asked by the mother app after a save)
 *
 * Every call answers ['ok' => bool, 'status' => int, 'json' => array, 'issue' => ?string]: the HTTP status (0 when
 * PayPal could not be reached) and PayPal's issue code on a refusal (INSTRUMENT_DECLINED, ORDER_ALREADY_CAPTURED).
 */
class PaypalApi
{
    public const BASES = [
        'sandbox' => 'https://api-m.sandbox.paypal.com',
        'live' => 'https://api-m.paypal.com',
    ];

    public function createOrder(array $body, string $requestId): array
    {
        return $this->call('POST', '/v2/checkout/orders', $body, ['PayPal-Request-Id' => $requestId, 'Prefer' => 'return=representation']);
    }

    public function order(string $orderId): array
    {
        return $this->call('GET', '/v2/checkout/orders/' . rawurlencode($orderId));
    }

    public function capture(string $orderId): array
    {
        return $this->call('POST', '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', null,
            ['PayPal-Request-Id' => 'capture-' . $orderId, 'Prefer' => 'return=representation']);
    }

    /** Whether the saved account answers, from this server (the mother app shows the answer after a save). */
    public function test(): array
    {
        $a = PaypalPay::account();
        if ($a['clientId'] === '' || $a['secret'] === '') {
            return ['ok' => false, 'mode' => $a['mode'], 'message' => 'anee.io has no ' . $a['mode'] . ' client ID and secret it can read.'
                . ($a['clientId'] !== '' ? ' The secret could not be opened: save it again, and check that both apps share the same ANISYSTEM_MEDIA_TOKEN.' : '')];
        }
        Cache::forget($this->tokenKey());
        $token = $this->token(true);

        return $token['ok']
            ? ['ok' => true, 'mode' => $a['mode'], 'message' => 'PayPal answered anee.io: the ' . $a['mode'] . ' account works.']
            : ['ok' => false, 'mode' => $a['mode'], 'message' => 'PayPal refused the ' . $a['mode'] . ' client ID and secret (' . ($token['issue'] ?: 'HTTP ' . $token['status']) . '). Check them, and that they are from a ' . $a['mode'] . ' app.'];
    }

    private function call(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $token = $this->token();
        if (! $token['ok']) {
            return $token + ['json' => []];
        }
        $answer = $this->send($method, $path, $body, $headers, (string) $token['token']);
        if ($answer['status'] === 401) {
            // A token PayPal dropped early: a new one, once.
            Cache::forget($this->tokenKey());
            $token = $this->token();
            if ($token['ok']) {
                $answer = $this->send($method, $path, $body, $headers, (string) $token['token']);
            }
        }

        return $answer;
    }

    private function send(string $method, string $path, ?array $body, array $headers, string $token): array
    {
        try {
            $request = Http::withToken($token)->acceptJson()->withHeaders($headers)->connectTimeout(8)->timeout(30);
            $response = $method === 'GET'
                ? $request->get($this->base() . $path)
                : $request->withBody($body === null ? '{}' : json_encode($body, JSON_UNESCAPED_SLASHES), 'application/json')->post($this->base() . $path);
        } catch (ConnectionException $e) {
            return ['ok' => false, 'status' => 0, 'json' => [], 'issue' => 'UNREACHABLE'];
        }
        $json = (array) ($response->json() ?? []);

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'json' => $json,
            'issue' => $response->successful() ? null : (string) ($json['details'][0]['issue'] ?? $json['name'] ?? $json['error'] ?? 'HTTP_' . $response->status()),
        ];
    }

    /** An access token, kept until shortly before PayPal says it expires. */
    private function token(bool $fresh = false): array
    {
        $key = $this->tokenKey();
        if (! $fresh && ($cached = Cache::get($key))) {
            return ['ok' => true, 'status' => 200, 'token' => $cached, 'issue' => null];
        }
        $a = PaypalPay::account();
        if ($a['clientId'] === '' || $a['secret'] === '') {
            return ['ok' => false, 'status' => 0, 'token' => null, 'issue' => 'NOT_SET_UP'];
        }
        try {
            $response = Http::asForm()->acceptJson()->withBasicAuth($a['clientId'], $a['secret'])
                ->connectTimeout(8)->timeout(20)
                ->post($this->base() . '/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        } catch (ConnectionException $e) {
            return ['ok' => false, 'status' => 0, 'token' => null, 'issue' => 'UNREACHABLE'];
        }
        $token = (string) $response->json('access_token', '');
        if (! $response->successful() || $token === '') {
            return ['ok' => false, 'status' => $response->status(), 'token' => null, 'issue' => (string) ($response->json('error') ?: 'HTTP_' . $response->status())];
        }
        Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 120));

        return ['ok' => true, 'status' => 200, 'token' => $token, 'issue' => null];
    }

    private function tokenKey(): string
    {
        $a = PaypalPay::account();

        return 'anee.paypal.token.' . md5($a['mode'] . '|' . $a['clientId'] . '|' . $a['secret']);
    }

    private function base(): string
    {
        return self::BASES[PaypalPay::account()['mode']] ?? self::BASES['sandbox'];
    }
}
