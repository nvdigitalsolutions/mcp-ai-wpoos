<?php

/**
 * The AI persona used on one channel.
 *
 * The persona id names an assistant/profile; the threshold is the confidence
 * below which a reply is routed to a human instead. A human takeover pauses the
 * bot for that contact until an operator resumes it — that pause is host state,
 * not a property of the persona.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use InvalidArgumentException;

final class BotPersona
{
    public function __construct(
        public readonly string $channel,
        public readonly string $personaId,
        public readonly float $confidenceThreshold = 0.6,
    ) {
        if ('' === $channel || strlen($channel) > 32) {
            throw new InvalidArgumentException('A bot persona needs a channel of at most 32 characters.');
        }

        if ('' === $personaId || strlen($personaId) > 64) {
            throw new InvalidArgumentException('A bot persona needs a persona id of at most 64 characters.');
        }

        if ($confidenceThreshold < 0.0 || $confidenceThreshold > 1.0) {
            throw new InvalidArgumentException('The confidence threshold must be between 0 and 1.');
        }
    }

    /**
     * @param array<string, mixed> $row Stored fields.
     */
    public static function fromArray(array $row): self
    {
        return new self(
            (string) ( $row['channel'] ?? '' ),
            (string) ( $row['persona_id'] ?? '' ),
            max(0.0, min(1.0, (float) ( $row['confidence_threshold'] ?? 0.6 )))
        );
    }

    /**
     * True when a reply should be handed to a human.
     */
    public function shouldHandover(float $confidence): bool
    {
        return $confidence < $this->confidenceThreshold;
    }

    public function withThreshold(float $threshold): self
    {
        return new self($this->channel, $this->personaId, $threshold);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'channel'              => $this->channel,
            'persona_id'           => $this->personaId,
            'confidence_threshold' => $this->confidenceThreshold,
        );
    }
}
