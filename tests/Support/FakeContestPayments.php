<?php

namespace Tests\Support;

use App\Contests\ContestPayments;
use App\Models\ContestEntry;
use RuntimeException;

/** Stand-in for Stripe in contest tests: records payment pages and refunds. */
class FakeContestPayments implements ContestPayments
{
    /** @var array<string, array{paid: bool, entry_id: ?int, payment_intent: ?string}> */
    public array $sessions = [];

    /** @var list<string> */
    public array $refunds = [];

    /** Payment intents whose refund fails (like Stripe being down). */
    public array $failingRefunds = [];

    public function checkout(ContestEntry $entry, string $successUrl, string $cancelUrl): array
    {
        $id = 'cs_test_'.(count($this->sessions) + 1);
        $this->sessions[$id] = ['paid' => false, 'entry_id' => $entry->id, 'payment_intent' => 'pi_test_'.$entry->id];

        return ['id' => $id, 'url' => 'https://checkout.stripe.test/'.$id];
    }

    /** The player paid on the payment page. */
    public function pay(string $sessionId): void
    {
        $this->sessions[$sessionId]['paid'] = true;
    }

    public function session(string $sessionId): array
    {
        return $this->sessions[$sessionId] ?? throw new RuntimeException('No such checkout session');
    }

    public function refund(string $paymentIntent): void
    {
        if (in_array($paymentIntent, $this->failingRefunds, true)) {
            throw new RuntimeException('Stripe is not answering');
        }
        $this->refunds[] = $paymentIntent;
    }
}
