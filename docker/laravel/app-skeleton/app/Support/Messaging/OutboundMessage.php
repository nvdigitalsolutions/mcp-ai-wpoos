<?php

namespace App\Support\Messaging;

/**
 * A channel-agnostic outbound message.
 *
 * The single `to` recipient is the common case for CourtMatch-style
 * invitations (one player per message). Brevo's multi-recipient `to`/cc/bcc is
 * deliberately not modelled yet — it can be added without changing the
 * provider interface when a broadcast needs it.
 *
 * Field relevance by channel:
 *
 *  - WhatsApp / SMS: `to` (phone, digits only) and `body`.
 *  - Email (Brevo): `to` (address), `subject`, `body` (text) and/or
 *    `htmlBody`, plus the optional `fromEmail` / `fromName` overrides that
 *    fall back to the connection's configured sender.
 */
final class OutboundMessage
{
    public function __construct(
        public readonly string $to,
        public readonly string $body,
        public readonly string $subject = '',
        public readonly ?string $htmlBody = null,
        public readonly ?string $fromEmail = null,
        public readonly ?string $fromName = null,
    ) {
    }
}
