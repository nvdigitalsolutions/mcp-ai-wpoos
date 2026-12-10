<?php

/**
 * The channel messaging-window policy.
 *
 * The policy is deliberately provider-agnostic: it takes the last inbound
 * timestamp and a "now", and returns a verdict. The host supplies the
 * timestamp (the CRM message log on WordPress, the messages table on Laravel),
 * so the same rule runs on both runtimes and in the preview tool.
 *
 * WhatsApp's rule (Meta, verified 2026-12-10): a customer-service window opens
 * when the user messages or calls, lasts 24 hours, and resets on each inbound
 * message or call. Inside the window a business may send free-form service
 * messages; outside it, only pre-approved templates. A template is always
 * allowed, including when the window state is unknown.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

use DateTimeImmutable;
use DateTimeZone;
use Nvoos\Core\Domain\Crm\ChannelWindowStatus;

final class ChannelWindowPolicy
{
    /** The WhatsApp customer-service window, in hours. */
    public const WINDOW_HOURS = 24;

    /** The channel the policy applies to. */
    public const WHATSAPP = 'whatsapp';

    public const REASON_NOT_APPLICABLE   = 'channel_window_not_applicable';
    public const REASON_WINDOW_CLOSED    = 'whatsapp_window_closed';
    public const REASON_WINDOW_UNKNOWN   = 'whatsapp_window_unknown';
    public const REASON_TEMPLATE_REQUIRED = 'whatsapp_template_required';

    /**
     * Evaluate the window for a channel.
     *
     * @param string                 $channel        Channel slug.
     * @param DateTimeImmutable|null $lastInboundAt  The contact's last inbound message or call, if known.
     * @param DateTimeImmutable|null $at             Evaluation time; defaults to now (UTC).
     */
    public function status(
        string $channel,
        ?DateTimeImmutable $lastInboundAt,
        ?DateTimeImmutable $at = null,
    ): ChannelWindowStatus {
        if (self::WHATSAPP !== $channel) {
            return ChannelWindowStatus::open($channel, null, null, self::REASON_NOT_APPLICABLE);
        }

        if (null === $lastInboundAt) {
            return ChannelWindowStatus::unknown($channel, self::REASON_WINDOW_UNKNOWN);
        }

        $at      = $at ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $expires = $lastInboundAt->modify('+' . self::WINDOW_HOURS . ' hours');

        if ($at < $expires) {
            return ChannelWindowStatus::open($channel, $lastInboundAt, $expires);
        }

        return ChannelWindowStatus::closed($channel, $lastInboundAt, $expires, self::REASON_WINDOW_CLOSED);
    }

    /**
     * Whether a message may be sent as-is.
     *
     * A template is always allowed. A free-form message is allowed only while
     * the window is open; an unknown window is not open.
     */
    public function allowsFreeForm(ChannelWindowStatus $status, bool $isTemplate): bool
    {
        return $isTemplate || $status->isOpen();
    }

    /**
     * The stable reason code for a refused free-form message, or null when the
     * message is allowed.
     */
    public function reasonFor(ChannelWindowStatus $status, bool $isTemplate): ?string
    {
        if ($status->isOpen() || $isTemplate) {
            return null;
        }

        if ($status->isUnknown()) {
            return self::REASON_WINDOW_UNKNOWN;
        }

        return self::REASON_WINDOW_CLOSED;
    }
}
