<?php

namespace App\Listeners;

use App\Contests\ContestService;
use App\Models\ContestEntry;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * Backup for contest payments: Stripe's webhook marks the entry paid even if the player never
 * came back to the site after paying. (The return page does the same; doing it twice is safe.)
 */
class ConfirmContestPayment
{
    public function __construct(private ContestService $contests) {}

    public function handle(WebhookReceived $event): void
    {
        $type = $event->payload['type'] ?? null;
        if (! in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            return;
        }

        $session = $event->payload['data']['object'] ?? [];
        $entryId = $session['metadata']['contest_entry_id'] ?? null;
        if (! $entryId || ($session['payment_status'] ?? null) !== 'paid') {
            return;
        }

        if ($entry = ContestEntry::find((int) $entryId)) {
            $this->contests->markPaid($entry, $session['payment_intent'] ?? null);
        }
    }
}
