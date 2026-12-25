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
 *  - WhatsApp template: `template` (name + language + optional components)
 *    sends a Meta-approved template instead of free-form text. Required when
 *    the business opens the conversation outside the 24-hour customer-service
 *    window (Meta error 131047 otherwise).
 */
final class OutboundMessage
{
    /**
     * @param array{name: string, language: string, components?: list<array<string, mixed>>}|null $template
     */
    public function __construct(
        public readonly string $to,
        public readonly string $body,
        public readonly string $subject = '',
        public readonly ?string $htmlBody = null,
        public readonly ?string $fromEmail = null,
        public readonly ?string $fromName = null,
        public readonly ?array $template = null,
    ) {
    }
}
