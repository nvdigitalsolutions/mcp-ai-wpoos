<?php

/**
 * A sending identity and its warmup cap.
 *
 * An identity is the From/Reply-To pair a campaign sends as, plus the daily
 * cap the reputation policy may throttle. Status is paused by an operator or a
 * reputation verdict; a paused identity sends nothing until cleared.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use DateTimeImmutable;
use InvalidArgumentException;

final class SendingIdentity
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAUSED = 'paused';

    public const DEFAULT_DAILY_CAP = 200;
    public const MAX_DAILY_CAP     = 100000;

    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $fromEmail,
        public readonly string $replyTo = '',
        public readonly int $dailyCap = self::DEFAULT_DAILY_CAP,
        public readonly string $status = self::STATUS_ACTIVE,
        public readonly ?DateTimeImmutable $createdAt = null,
    ) {
        if ('' === $id || strlen($id) > 64) {
            throw new InvalidArgumentException('A sending identity needs an id of at most 64 characters.');
        }

        if ('' === trim($name)) {
            throw new InvalidArgumentException('A sending identity needs a name.');
        }

        if (false === filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A sending identity needs a valid From address.');
        }

        if ('' !== $replyTo && false === filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('The Reply-To address is not valid.');
        }

        if (! in_array($status, array(self::STATUS_ACTIVE, self::STATUS_PAUSED), true)) {
            throw new InvalidArgumentException('The identity status must be active or paused.');
        }
    }

    /**
     * @param array<string, mixed> $row Stored fields.
     */
    public static function fromArray(array $row): self
    {
        $created = null;

        if (isset($row['created_at']) && is_string($row['created_at']) && '' !== $row['created_at']) {
            try {
                $created = new DateTimeImmutable($row['created_at']);
            } catch (\Exception $exception) {
                $created = null;
            }
        }

        return new self(
            (string) ( $row['id'] ?? '' ),
            (string) ( $row['name'] ?? '' ),
            (string) ( $row['from_email'] ?? '' ),
            (string) ( $row['reply_to'] ?? '' ),
            max(0, min(self::MAX_DAILY_CAP, (int) ( $row['daily_cap'] ?? self::DEFAULT_DAILY_CAP ))),
            (string) ( $row['status'] ?? self::STATUS_ACTIVE ),
            $created
        );
    }

    public function isActive(): bool
    {
        return self::STATUS_ACTIVE === $this->status;
    }

    public function withStatus(string $status): self
    {
        return new self(
            $this->id,
            $this->name,
            $this->fromEmail,
            $this->replyTo,
            $this->dailyCap,
            $status,
            $this->createdAt
        );
    }

    public function withDailyCap(int $dailyCap): self
    {
        return new self(
            $this->id,
            $this->name,
            $this->fromEmail,
            $this->replyTo,
            max(0, min(self::MAX_DAILY_CAP, $dailyCap)),
            $this->status,
            $this->createdAt
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'id'         => $this->id,
            'name'       => $this->name,
            'from_email' => $this->fromEmail,
            'reply_to'   => $this->replyTo,
            'daily_cap'  => $this->dailyCap,
            'status'     => $this->status,
            'created_at' => null !== $this->createdAt
                ? $this->createdAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
                : null,
        );
    }
}
