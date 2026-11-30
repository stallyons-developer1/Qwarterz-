<?php

namespace App\Contests;

use App\Models\ContestEntry;
use Laravel\Cashier\Cashier;
use Stripe\Exception\InvalidRequestException;

/**
 * Contest entry fees through Stripe Checkout (one-time charge via Cashier).
 */
class StripeContestPayments implements ContestPayments
{
    public function checkout(ContestEntry $entry, string $successUrl, string $cancelUrl): array
    {
        if (! config('cashier.secret')) {
            throw new ContestError('Payments are not set up yet. Please try again later.');
        }

        $contest = $entry->contest;
        $metadata = ['contest_entry_id' => (string) $entry->id, 'contest_id' => (string) $contest->id];

        // Stripe allows a payment page to live 30 minutes to 24 hours. Late payments are refunded.
        $expires = now()->addDay()->subMinute();
        if ($contest->starts_at->lt($expires)) {
            $expires = $contest->starts_at->max(now()->addMinutes(31));
        }

        $checkout = $entry->user->checkoutCharge($entry->amount, "Dash Contest entry: {$contest->title}", 1, [
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) $entry->id,
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
            'expires_at' => $expires->getTimestamp(),
        ]);

        return ['id' => $checkout->id, 'url' => $checkout->url];
    }

    public function session(string $sessionId): array
    {
        $session = Cashier::stripe()->checkout->sessions->retrieve($sessionId);
        $intent = $session->payment_intent;

        return [
            'paid' => $session->payment_status === 'paid',
            'entry_id' => isset($session->metadata['contest_entry_id']) ? (int) $session->metadata['contest_entry_id'] : null,
            'payment_intent' => is_string($intent) ? $intent : $intent?->id,
        ];
    }

    public function refund(string $paymentIntent): void
    {
        try {
            Cashier::stripe()->refunds->create(
                ['payment_intent' => $paymentIntent, 'reason' => 'requested_by_customer'],
                ['idempotency_key' => 'contest-refund-'.$paymentIntent],
            );
        } catch (InvalidRequestException $e) {
            if ($e->getStripeCode() !== 'charge_already_refunded') {
                throw $e;
            }
        }
    }
}
