<?php

/**
 * What a provider said after accepting or refusing a send.
 *
 * The identifier is a string on purpose: Brevo returns a message id, Mailjet a
 * per-recipient id and Mailgun a queue id, and none of them is an integer this
 * runtime may format.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Entity;

final readonly class EmailSendResult
{
    /**
     * @param list<string>                               $accepted Recipients the provider took.
     * @param list<array{email: string, reason: string}> $rejected Recipients the provider refused.
     * @param array<string, mixed>                        $raw      Provider payload, for diagnostics.
     */
    public function __construct(
        public string $provider,
        public string $messageId,
        public array $accepted = array(),
        public array $rejected = array(),
        public array $raw = array(),
    ) {
    }

    /**
     * The shape a tool returns. `raw` stays out: it is provider chatter, not a
     * stable contract.
     *
     * @return array{
     *     provider: string,
     *     message_id: string,
     *     accepted: list<string>,
     *     rejected: list<array{email: string, reason: string}>
     * }
     */
    public function toArray(): array
    {
        return array(
            'provider'   => $this->provider,
            'message_id' => $this->messageId,
            'accepted'   => $this->accepted,
            'rejected'   => $this->rejected,
        );
    }
}
