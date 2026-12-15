<?php

/**
 * One day's opening hours.
 *
 * Three states are modelled explicitly, because a directory gets all three
 * wrong when it stores a single string:
 *
 *   open      `09:00` – `22:00`
 *   closed    closed all day (not "unknown")
 *   all day   `00:00` – `23:59` (the form schema.org uses for 24 hours)
 *
 * "Unknown" is deliberately **not** a state: a day with no entry is unknown,
 * and inventing a `closed` for it turns "we do not know" into a false claim.
 *
 * Times are the place's local wall clock. A place's timezone is a property of
 * where it is, not of its opening hours, so it is not duplicated here.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class OpeningHours implements \JsonSerializable
{
    private const CLOCK = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';

    /**
     * @param DayOfWeek   $day    The day this row describes.
     * @param string|null $opens  `HH:MM` 24-hour, or null when closed.
     * @param string|null $closes `HH:MM` 24-hour, or null when closed.
     * @param bool        $closed Closed all day.
     *
     * @throws \InvalidArgumentException When the window is malformed or ambiguous.
     */
    public function __construct(
        public DayOfWeek $day,
        public ?string $opens = null,
        public ?string $closes = null,
        public bool $closed = false,
    ) {
        if ($closed) {
            if (null !== $opens || null !== $closes) {
                throw new \InvalidArgumentException('A closed day must not carry opening times.');
            }

            return;
        }

        if (null === $opens || null === $closes) {
            throw new \InvalidArgumentException('An open day needs both an opening and a closing time.');
        }

        if (1 !== preg_match(self::CLOCK, $opens) || 1 !== preg_match(self::CLOCK, $closes)) {
            throw new \InvalidArgumentException('Opening times must use the 24-hour HH:MM format.');
        }
    }

    /**
     * A day the place is closed.
     */
    public static function closed(DayOfWeek $day): self
    {
        return new self($day, null, null, true);
    }

    /**
     * A 24-hour day, in the form schema.org renders it.
     */
    public static function allDay(DayOfWeek $day): self
    {
        return new self($day, '00:00', '23:59');
    }

    /**
     * Whether the place never closes on this day.
     */
    public function isAllDay(): bool
    {
        return !$this->closed && '00:00' === $this->opens && '23:59' === $this->closes;
    }

    /**
     * Whether the window crosses midnight (`22:00` – `02:00`).
     */
    public function crossesMidnight(): bool
    {
        return !$this->closed
            && null !== $this->opens
            && null !== $this->closes
            && $this->closes <= $this->opens;
    }

    /**
     * Whether a wall-clock time falls inside this day's window.
     *
     * The opening time is inclusive and the closing time is exclusive: a
     * `09:00`–`17:00` day covers `09:00` and not `17:00`. A window whose close
     * is not after its open crosses midnight, so `22:00`–`02:00` covers `23:30`
     * and `01:00` but not `12:00`. `00:00`–`00:00` is the schema.org spelling
     * for a closed day and covers nothing.
     *
     * @param string $clock Wall-clock time, `HH:MM`.
     *
     * @throws \InvalidArgumentException When the time is not `HH:MM`.
     */
    public function covers(string $clock): bool
    {
        if (1 !== preg_match(self::CLOCK, $clock)) {
            throw new \InvalidArgumentException('A clock value must use the 24-hour HH:MM format.');
        }

        if ($this->closed || null === $this->opens || null === $this->closes) {
            return false;
        }

        if ($this->opens === $this->closes) {
            return false;
        }

        if ($this->isAllDay()) {
            return true;
        }

        if ($this->crossesMidnight()) {
            return $clock >= $this->opens || $clock < $this->closes;
        }

        return $clock >= $this->opens && $clock < $this->closes;
    }

    /**
     * The schema.org form: a closed day is `00:00`/`00:00`.
     *
     * @return array{day: string, opens: string, closes: string}
     */
    public function toArray(): array
    {
        return array(
            'day'    => $this->day->value,
            'opens'  => $this->closed ? '00:00' : (string) $this->opens,
            'closes' => $this->closed ? '00:00' : (string) $this->closes,
        );
    }

    /**
     * @return array{day: string, opens: string, closes: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
