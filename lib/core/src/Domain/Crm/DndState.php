<?php

/**
 * A contact's do-not-disturb state.
 *
 * One record answers three questions the gate must never guess: whether the
 * contact is blocked, which channels the block covers and whether it applies to
 * outbound, inbound or both. `unknown` is a first-class state: a stored record
 * that cannot be read is never treated as clearance, while the absence of a
 * record is the normal clear state.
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

final class DndState
{
    public const STATUS_CLEAR   = 'clear';
    public const STATUS_BLOCKED = 'blocked';
    public const STATUS_UNKNOWN = 'unknown';

    public const SCOPE_GLOBAL  = 'global';
    public const SCOPE_CHANNEL = 'channel';

    public const DIRECTION_OUTBOUND = 'outbound';
    public const DIRECTION_INBOUND  = 'inbound';
    public const DIRECTION_BOTH     = 'both';

    /** The reason pack the console and the audit trail share. */
    public const REASON_CODES = array(
        'customer_request',
        'complaint',
        'legal',
        'regulatory',
        'spam',
        'manual',
        'other',
    );

    public const MAX_CHANNELS = 20;
    public const MAX_NOTE     = 500;

    /**
     * @param string             $status     clear|blocked|unknown.
     * @param string             $scope      global|channel.
     * @param string             $direction  outbound|inbound|both.
     * @param list<string>       $channels   Covered channels when scope is channel.
     * @param string             $reasonCode A slug from the pack (kept verbatim on read).
     * @param string             $note       Operator note.
     * @param int                $setBy      User id that wrote the state.
     * @param DateTimeImmutable|null $updatedAt Last write.
     */
    public function __construct(
        public readonly string $status,
        public readonly string $scope = self::SCOPE_GLOBAL,
        public readonly string $direction = self::DIRECTION_BOTH,
        public readonly array $channels = array(),
        public readonly string $reasonCode = '',
        public readonly string $note = '',
        public readonly int $setBy = 0,
        public readonly ?DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function clear(int $setBy = 0): self
    {
        return new self(self::STATUS_CLEAR, self::SCOPE_GLOBAL, self::DIRECTION_BOTH, array(), '', '', $setBy, new DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }

    /**
     * No stored record exists: the contact is clear and nothing was written.
     *
     * Read surfaces use this instead of clear() so a missing row does not
     * invent a write timestamp or a set_by actor.
     */
    public static function unrecorded(): self
    {
        return new self(self::STATUS_CLEAR, self::SCOPE_GLOBAL, self::DIRECTION_BOTH, array(), '', '', 0, null);
    }

    /**
     * @param list<string> $channels Covered channels when scope is channel.
     */
    public static function blocked(
        string $scope,
        string $direction,
        array $channels,
        string $reasonCode,
        string $note = '',
        int $setBy = 0,
    ): self {
        $scope     = strtolower(trim($scope));
        $direction = strtolower(trim($direction));

        if (! in_array($scope, array(self::SCOPE_GLOBAL, self::SCOPE_CHANNEL), true)) {
            throw new InvalidArgumentException('The DND scope must be global or channel.');
        }

        if (! in_array($direction, array(self::DIRECTION_OUTBOUND, self::DIRECTION_INBOUND, self::DIRECTION_BOTH), true)) {
            throw new InvalidArgumentException('The DND direction must be outbound, inbound or both.');
        }

        $channels = self::normaliseChannels($channels);

        if (self::SCOPE_CHANNEL === $scope && array() === $channels) {
            throw new InvalidArgumentException('A channel-scoped DND needs at least one channel.');
        }

        $reasonCode = self::normaliseReason($reasonCode);

        if ('' === $reasonCode) {
            throw new InvalidArgumentException('A DND block needs a reason code.');
        }

        if (! in_array($reasonCode, self::REASON_CODES, true)) {
            throw new InvalidArgumentException('The DND reason must come from the shared pack.');
        }

        if (strlen($note) > self::MAX_NOTE) {
            throw new InvalidArgumentException(sprintf('A DND note may be at most %d characters.', self::MAX_NOTE));
        }

        return new self(
            self::STATUS_BLOCKED,
            $scope,
            $direction,
            self::SCOPE_CHANNEL === $scope ? $channels : array(),
            $reasonCode,
            $note,
            $setBy,
            new DateTimeImmutable('now', new \DateTimeZone('UTC'))
        );
    }

    public static function unknown(string $reasonCode = ''): self
    {
        return new self(self::STATUS_UNKNOWN, self::SCOPE_GLOBAL, self::DIRECTION_BOTH, array(), $reasonCode);
    }

    /**
     * Read a stored row defensively.
     *
     * A row that cannot be understood is `unknown`, never `clear` — the whole
     * point of the state is that a broken store fails closed.
     *
     * @param array<string, mixed> $row Stored fields.
     */
    public static function fromArray(array $row): self
    {
        $status = isset($row['status']) && is_scalar($row['status'])
            ? strtolower(trim((string) $row['status']))
            : self::STATUS_UNKNOWN;

        if (! in_array($status, array(self::STATUS_CLEAR, self::STATUS_BLOCKED, self::STATUS_UNKNOWN), true)) {
            return self::unknown('invalid_status');
        }

        $scope = isset($row['scope']) && is_scalar($row['scope'])
            ? strtolower(trim((string) $row['scope']))
            : self::SCOPE_GLOBAL;

        if (! in_array($scope, array(self::SCOPE_GLOBAL, self::SCOPE_CHANNEL), true)) {
            $scope = self::SCOPE_GLOBAL;
        }

        $direction = isset($row['direction']) && is_scalar($row['direction'])
            ? strtolower(trim((string) $row['direction']))
            : self::DIRECTION_BOTH;

        if (! in_array($direction, array(self::DIRECTION_OUTBOUND, self::DIRECTION_INBOUND, self::DIRECTION_BOTH), true)) {
            $direction = self::DIRECTION_BOTH;
        }

        $channels = isset($row['channels']) && is_array($row['channels'])
            ? self::normaliseChannels($row['channels'])
            : array();

        if (self::STATUS_BLOCKED === $status && self::SCOPE_CHANNEL === $scope && array() === $channels) {
            return self::unknown('missing_channels');
        }

        $updated = null;

        if (isset($row['updated_at']) && is_string($row['updated_at']) && '' !== $row['updated_at']) {
            try {
                $updated = new DateTimeImmutable($row['updated_at']);
            } catch (\Exception $exception) {
                $updated = null;
            }
        }

        return new self(
            $status,
            $scope,
            $direction,
            self::SCOPE_CHANNEL === $scope ? $channels : array(),
            isset($row['reason_code']) && is_scalar($row['reason_code']) ? self::normaliseReason((string) $row['reason_code']) : '',
            isset($row['note']) && is_scalar($row['note']) ? substr((string) $row['note'], 0, self::MAX_NOTE) : '',
            isset($row['set_by']) ? max(0, (int) $row['set_by']) : 0,
            $updated
        );
    }

    public function isClear(): bool
    {
        return self::STATUS_CLEAR === $this->status;
    }

    public function isBlocked(): bool
    {
        return self::STATUS_BLOCKED === $this->status;
    }

    public function isUnknown(): bool
    {
        return self::STATUS_UNKNOWN === $this->status;
    }

    /**
     * Whether a free-form outbound message to a channel is blocked.
     *
     * `unknown` answers false here; the caller decides whether unknown blocks
     * (strict) or warns (legacy). That keeps the policy in the gate, not in the
     * value object.
     */
    public function blocksOutbound(string $channel): bool
    {
        if (! $this->isBlocked()) {
            return false;
        }

        if (self::DIRECTION_INBOUND === $this->direction) {
            return false;
        }

        if (self::SCOPE_GLOBAL === $this->scope) {
            return true;
        }

        $channel = strtolower(trim($channel));

        return in_array($channel, $this->channels, true);
    }

    public function blocksInbound(): bool
    {
        return $this->isBlocked()
            && in_array($this->direction, array(self::DIRECTION_INBOUND, self::DIRECTION_BOTH), true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'status'         => $this->status,
            'scope'          => $this->scope,
            'direction'      => $this->direction,
            'channels'       => array_values($this->channels),
            'reason_code'    => $this->reasonCode,
            'note'           => $this->note,
            'set_by'         => $this->setBy,
            'updated_at'     => null !== $this->updatedAt
                ? $this->updatedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
                : null,
            'is_blocked'     => $this->isBlocked(),
            'is_unknown'     => $this->isUnknown(),
            'blocks_inbound' => $this->blocksInbound(),
        );
    }

    /**
     * @param array<mixed, mixed> $channels Channel slugs.
     * @return list<string>
     */
    private static function normaliseChannels(array $channels): array
    {
        $clean = array();

        foreach ($channels as $channel) {
            if (! is_scalar($channel)) {
                continue;
            }

            $slug = strtolower(trim((string) $channel));
            $slug = (string) preg_replace('/[^a-z0-9_-]+/', '-', $slug);
            $slug = trim($slug, '-_');

            if ('' !== $slug && ! in_array($slug, $clean, true)) {
                $clean[] = $slug;
            }
        }

        return array_slice($clean, 0, self::MAX_CHANNELS);
    }

    private static function normaliseReason(string $reasonCode): string
    {
        $slug = strtolower(trim($reasonCode));
        $slug = (string) preg_replace('/[^a-z0-9_-]+/', '_', $slug);

        return substr(trim($slug, '_'), 0, 64);
    }
}
