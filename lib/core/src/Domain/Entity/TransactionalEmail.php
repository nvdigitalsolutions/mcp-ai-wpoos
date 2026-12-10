<?php

/**
 * A transactional message, provider-neutral.
 *
 * The three providers disagree about almost everything except these fields, so
 * this is the seam the send tools build once and the clients translate. It is
 * immutable because a tool must not be able to mutate a message after a client
 * has validated it.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Entity;

final readonly class TransactionalEmail
{
    /**
     * @param list<EmailAddress> $to
     * @param list<EmailAddress> $cc
     * @param list<EmailAddress> $bcc
     * @param list<string>       $tags
     */
    public function __construct(
        public EmailAddress $from,
        public array $to,
        public string $subject,
        public string $text = '',
        public string $html = '',
        public array $cc = array(),
        public array $bcc = array(),
        public ?EmailAddress $replyTo = null,
        public array $tags = array(),
    ) {
    }

    /**
     * Build and validate a message from tool arguments.
     *
     * @param list<EmailAddress> $to
     * @param list<EmailAddress> $cc
     * @param list<EmailAddress> $bcc
     * @param list<string>       $tags
     *
     * @throws \InvalidArgumentException When the message could not be sent by
     *                                   any provider anyway.
     */
    public static function create(
        EmailAddress $from,
        array $to,
        string $subject,
        string $text = '',
        string $html = '',
        array $cc = array(),
        array $bcc = array(),
        ?EmailAddress $replyTo = null,
        array $tags = array(),
    ): self {
        $subject = trim($subject);
        $text    = trim($text);
        $html    = trim($html);

        if ('' === $subject) {
            throw new \InvalidArgumentException('An email subject must be provided.');
        }

        if (array() === $to) {
            throw new \InvalidArgumentException('At least one valid recipient must be supplied.');
        }

        if ('' === $text && '' === $html) {
            throw new \InvalidArgumentException('Provide either a text or HTML message body.');
        }

        $cleanTags = array();

        foreach (array_slice($tags, 0, 10) as $tag) {
            if (is_scalar($tag)) {
                $tag = trim((string) $tag);

                if ('' !== $tag) {
                    $cleanTags[] = $tag;
                }
            }
        }

        return new self($from, $to, $subject, $text, $html, $cc, $bcc, $replyTo, $cleanTags);
    }

    /**
     * @return list<array{email: string, name?: string}>
     */
    public function recipients(): array
    {
        return array_map(
            static fn (EmailAddress $address): array => $address->toArray(),
            $this->to
        );
    }
}
