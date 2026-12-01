<?php

namespace App\Services;

use App\Models\AsOrder;
use App\Support\PaypalPay;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * An order paid on the spot through PayPal (2026-12-02), with a PayPal account or a debit or credit card in
 * PayPal's own window. Two steps, both asked by the checkout page's PayPal buttons:
 *
 *   open()     PayPal opens an order for exactly our order's total; its id is kept in refNumber while ours waits
 *   capture()  the buyer approved it in PayPal: the money is taken, checked against our order (the same PayPal
 *              order, the same amount and currency, our order number on it) and the purchase is approved
 *
 * The page never decides: a payment PayPal says is COMPLETED, for the right amount, is the only thing that approves.
 * A capture PayPal holds (PENDING) waits for a person like any receipt; an amount that does not match is never
 * approved. Card details never reach anee.io: they are typed into PayPal's window.
 */
class PaypalCheckout
{
    public function __construct(private PaypalApi $api, private OrderService $orders) {}

    /** PayPal's order for ours. Returns its id for the buttons. */
    public function open(AsOrder $o): string
    {
        $this->mustBePayable($o);

        $answer = $this->api->createOrder([
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $o->orderNumber,
                'custom_id' => (string) $o->id,
                'invoice_id' => $o->orderNumber,
                'description' => mb_substr('anee.io ' . $o->itemName, 0, 120),
                'amount' => ['currency_code' => $o->currency ?: 'PHP', 'value' => number_format((float) $o->total, 2, '.', '')],
            ]],
            // Smart buttons (the card button too) pay through the PayPal source; nothing is shipped.
            'payment_source' => ['paypal' => ['experience_context' => [
                'brand_name' => 'anee.io',
                'shipping_preference' => 'NO_SHIPPING',
                'user_action' => 'PAY_NOW',
            ]]],
        ], 'open-' . $o->orderNumber . '-' . Str::random(10));

        $id = (string) ($answer['json']['id'] ?? '');
        if (! $answer['ok'] || $id === '') {
            report(new RuntimeException('PayPal would not open an order for ' . $o->orderNumber . ': ' . ($answer['issue'] ?? 'HTTP ' . $answer['status'])));

            throw new RuntimeException($answer['status'] === 0
                ? 'PayPal could not be reached. Check your connection and try again.'
                : 'PayPal could not start this payment just now. Please try again in a minute.');
        }
        $o->update(['refNumber' => $id]);

        return $id;
    }

    /**
     * Take the money of the PayPal order the buyer approved, then approve ours.
     *
     * @return array{order: AsOrder, restart?: bool}  restart: the card was declined, PayPal lets the buyer pick another
     */
    public function capture(AsOrder $o, string $paypalId, ?string $fundingHint = null): array
    {
        if ($o->status === AsOrder::APPROVED && $o->proofKind === 'paypal') {
            return ['order' => $o];   // a second tab, or a double tap: already done
        }
        $this->mustBePayable($o);
        if ($paypalId === '' || ! hash_equals((string) $o->refNumber, $paypalId)) {
            throw new RuntimeException('This payment does not belong to this order. Please start again.');
        }

        $answer = $this->api->capture($paypalId);
        if (! $answer['ok'] && $answer['issue'] === 'ORDER_ALREADY_CAPTURED') {
            $answer = $this->api->order($paypalId);
        }
        if (! $answer['ok']) {
            if ($answer['issue'] === 'INSTRUMENT_DECLINED') {
                return ['order' => $o, 'restart' => true];
            }
            report(new RuntimeException('PayPal capture failed for ' . $o->orderNumber . ': ' . ($answer['issue'] ?? 'HTTP ' . $answer['status'])));

            throw new RuntimeException($answer['issue'] === 'PAYER_ACTION_REQUIRED'
                ? 'PayPal needs one more step from you. Please press the PayPal button again.'
                : 'The payment did not go through. Nothing was taken. Please try again, or pick another way to pay.');
        }

        $pp = $answer['json'];
        $unit = (array) ($pp['purchase_units'][0] ?? []);
        $cap = (array) ($unit['payments']['captures'][0] ?? []);
        $capStatus = strtoupper((string) ($cap['status'] ?? ''));
        $amount = (array) ($cap['amount'] ?? []);
        $paidCents = (int) round(((float) ($amount['value'] ?? 0)) * 100);
        $wantCents = (int) round(((float) $o->total) * 100);
        $sameMoney = $paidCents === $wantCents && strtoupper((string) ($amount['currency_code'] ?? '')) === strtoupper((string) ($o->currency ?: 'PHP'));
        $ours = ($unit['reference_id'] ?? null) === $o->orderNumber || ($cap['invoice_id'] ?? null) === $o->orderNumber
            || (string) ($cap['custom_id'] ?? $unit['custom_id'] ?? '') === (string) $o->id;

        if (in_array($capStatus, ['DECLINED', 'FAILED'], true) || $cap === []) {
            throw new RuntimeException('The payment did not go through. Nothing was taken. Please try again, or pick another way to pay.');
        }

        // How it was paid, for the staff screens and the buyer's outcome.
        $source = (array) ($pp['payment_source'] ?? []);
        $card = (array) ($source['card'] ?? []);
        $payer = (string) ($pp['payer']['email_address'] ?? $source['paypal']['email_address'] ?? '');
        $hint = preg_match('/^[a-z]{1,20}$/', (string) $fundingHint) ? $fundingHint : null;
        $by = $card ? trim(($card['brand'] ?? 'Card') . ' card' . (! empty($card['last_digits']) ? ' ending ' . $card['last_digits'] : ''))
            : ($hint === 'card' ? 'a debit or credit card' : 'a PayPal account' . ($payer !== '' ? ' (' . $payer . ')' : ''));
        $money = ($o->currency === 'PHP' ? '₱' : '') . number_format($paidCents / 100, 2) . ' ' . strtoupper((string) ($amount['currency_code'] ?? ''));
        $good = $capStatus === 'COMPLETED' && $sameMoney && $ours;

        $o->update([
            'refNumber' => mb_substr((string) ($cap['id'] ?? $paypalId), 0, 64),
            'proofKind' => 'paypal',
            'submittedAt' => now(),
            'status' => $good ? $o->status : AsOrder::REVIEW,
            'aiReport' => [
                'verdict' => $good ? 'paypal' : 'unsure',
                'summary' => $good
                    ? 'Paid through PayPal with ' . $by . '. PayPal confirmed ' . $money . '.'
                    : ($capStatus !== 'COMPLETED'
                        ? 'PayPal is holding this payment (' . strtolower($capStatus ?: 'unknown') . ($cap['status_details']['reason'] ?? null ? ', ' . strtolower((string) $cap['status_details']['reason']) : '') . '). Approve it once PayPal shows it as completed.'
                        : 'PayPal took ' . $money . ', which does not match this order. Check it in PayPal before approving.'),
                'checks' => [
                    ['label' => 'PayPal says the payment is complete', 'ok' => $capStatus === 'COMPLETED', 'detail' => 'Capture ' . ($cap['id'] ?? '?') . ': ' . ($capStatus ?: 'unknown')],
                    ['label' => 'The amount and currency match', 'ok' => $sameMoney, 'detail' => $money . ' paid, ' . number_format($wantCents / 100, 2) . ' ' . ($o->currency ?: 'PHP') . ' due'],
                    ['label' => 'It is for this order', 'ok' => $ours, 'detail' => 'PayPal order ' . $paypalId],
                    ['label' => 'Paid with', 'ok' => null, 'detail' => ucfirst($by)],
                ],
                'paypal' => [
                    'mode' => PaypalPay::account()['mode'], 'orderId' => $paypalId, 'captureId' => $cap['id'] ?? null, 'status' => $capStatus,
                    'payer' => $payer ?: null, 'card' => $card ? ['brand' => $card['brand'] ?? null, 'last' => $card['last_digits'] ?? null] : null,
                    'funding' => $card ? 'card' : ($hint ?? 'paypal'),
                ],
            ],
        ]);

        if ($good) {
            try {
                $this->orders->approve($o->fresh(), 'paypal');
            } catch (RuntimeException $e) {
                // Approved meanwhile by the other tab: fine. Anything else: it waits for a person, the money is in.
                if ($o->fresh()->status !== AsOrder::APPROVED) {
                    report($e);
                    $o->update(['status' => AsOrder::REVIEW]);
                    $this->orders->afterProof($o->fresh());
                }
            }
        } else {
            // Held or odd: a person decides, and the buyer and the team are told it arrived.
            $this->orders->afterProof($o->fresh());
        }

        return ['order' => $o->fresh()];
    }

    private function mustBePayable(AsOrder $o): void
    {
        if ($o->method !== 'paypal' || ! PaypalPay::active()) {
            throw new RuntimeException('Paying with PayPal is not open just now. Please pick another way to pay.');
        }
        if ($o->status !== AsOrder::AWAITING) {
            throw new RuntimeException('This order is no longer waiting for a payment.');
        }
    }
}
