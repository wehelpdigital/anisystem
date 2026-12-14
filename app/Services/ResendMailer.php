<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The one door mail leaves by.
 *
 * Resend's own SDK is installed and used when it is there, because that is
 * what their documentation hands you and it is the thing that will keep
 * working when they change something. When it is not — a deploy that has not
 * run composer yet, the mother app on an older tree — the same call goes out
 * over their REST API, which is all the SDK is doing anyway. Either way the
 * caller gets back a message id or null, and the reason for a null is kept.
 */
class ResendMailer
{
    private ?string $lastError = null;

    /** Why the last send did not happen. */
    public function lastError(): ?string
    {
        return $this->lastError;
    }

    public function configured(): bool
    {
        return filled(config('services.resend.key'));
    }

    /**
     * Send one message.
     *
     * @param  array{from?: string, replyTo?: string, headers?: array<string, string>}  $opts  a sender of its own
     *         (the funnel's "Anee of anee.io"), a reply address, extra headers (List-Unsubscribe)
     * @return string|null Resend's id for the message, or null if it did not go.
     */
    public function send(string $toEmail, string $toName, string $subject, string $html, array $opts = []): ?string
    {
        $this->lastError = null;
        $key = (string) config('services.resend.key');

        if ($key === '') {
            $this->lastError = 'RESEND_KEY is not set, so there is nothing to send with.';

            return null;
        }

        /* The recipient goes in BARE, with no display name.
         *
         * Resend's sandbox sender only delivers to the address that owns the
         * key, and it checks that by comparing the whole `to` string — so
         * "Nena Cruz <nena@example.com>" is refused where nena@example.com is
         * accepted, and the error it returns talks about verifying a domain
         * and says nothing about a name. That cost an hour once. The
         * recipient's own mail client shows them their own name anyway; the
         * name that matters in an inbox is the one on `from`. */
        $to = $toEmail;
        $payload = [
            'from' => (string) config('services.resend.from'),
            'to' => [$to],
            'subject' => $subject,
            'html' => $html,
            // The plain-text twin, so a text-only reader (and a spam filter
            // that looks for one) gets the words and every link spelled out.
            'text' => \App\Support\EmailSkin::toText($html),
        ];
        if (! empty($opts['from'])) {
            $payload['from'] = (string) $opts['from'];
        }
        if (! empty($opts['replyTo'])) {
            $payload['reply_to'] = (string) $opts['replyTo'];
        }
        if (! empty($opts['headers']) && is_array($opts['headers'])) {
            $payload['headers'] = $opts['headers'];
        }

        try {
            if (class_exists(\Resend::class)) {
                $sent = \Resend::client($key)->emails->send($payload);
                // The SDK hands back an object on some versions and an array
                // on others; both carry the id under the same name.
                $id = is_array($sent) ? ($sent['id'] ?? null) : ($sent->id ?? null);
                if ($id) {
                    return (string) $id;
                }
                $this->lastError = 'Resend accepted the call but returned no id.';

                return null;
            }

            $res = Http::withToken($key)
                ->acceptJson()
                ->timeout(20)
                ->post('https://api.resend.com/emails', $payload);

            if ($res->successful() && $res->json('id')) {
                return (string) $res->json('id');
            }

            // Their errors are readable and worth keeping verbatim — "domain
            // is not verified" is the whole answer to why nothing arrived.
            $this->lastError = trim(($res->json('name') ?: 'HTTP ' . $res->status())
                . ': ' . ($res->json('message') ?: $res->body()));

            return null;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            Log::error('ResendMailer: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * What last happened to a message Resend took: "delivered", "bounced",
     * "complained", "opened" and so on (their `last_event`), or null when it
     * cannot be told just now. The old list's onboarding (Onboard) reads its
     * bounces and spam complaints back this way, with no webhook to set up.
     */
    public function lastEvent(string $id): ?string
    {
        $key = (string) config('services.resend.key');
        if ($key === '' || ! preg_match('~^[A-Za-z0-9-]{8,80}$~', $id)) {
            return null;
        }
        try {
            $res = Http::withToken($key)->acceptJson()->timeout(15)->get('https://api.resend.com/emails/' . $id);

            return $res->successful() && is_string($res->json('last_event')) ? strtolower($res->json('last_event')) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
