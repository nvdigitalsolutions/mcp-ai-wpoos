<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A verified inbound WhatsApp webhook.
 *
 * Dispatched only after the `X-Hub-Signature-256` has been validated and the
 * payload's `object` confirmed as `whatsapp_business_account`. The estate
 * skeleton does not reply itself — a consumer (the CourtMatch fork's
 * invite-reply handler) listens for this, dedupes by the Meta message id, and
 * maps the inbound message to its own domain.
 */
final class WhatsAppWebhookReceived
{
    use Dispatchable;

    public function __construct(
        public readonly string $connectionId,
        public readonly array $payload,
    ) {
    }
}
