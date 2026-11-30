<?php

namespace App\Contests;

use App\Models\ContestEntry;

/**
 * Money for contest entries (one-time charges). Stripe in the app; a fake in tests.
 */
interface ContestPayments
{
    /**
     * Opens a payment page for the entry fee.
     *
     * @return array{id: string, url: string}
     */
    public function checkout(ContestEntry $entry, string $successUrl, string $cancelUrl): array;

    /**
     * Looks up a payment page after the player comes back.
     *
     * @return array{paid: bool, entry_id: ?int, payment_intent: ?string}
     */
    public function session(string $sessionId): array;

    /** Gives the whole entry fee back. Already-refunded payments count as done. */
    public function refund(string $paymentIntent): void;
}
