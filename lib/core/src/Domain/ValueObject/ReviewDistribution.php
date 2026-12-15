<?php

/**
 * Per-star review counts, keyed 1–5 with five as the best score.
 *
 * The reference kept this as a meta object and normalised it in a private helper
 * at write time. Modelling it as a value object makes the direction explicit
 * once: the key is the star, the value is how many reviews gave it. A plain list
 * is rejected, because `[3, 1, 0, 0, 5]` has no documented direction and the two
 * plausible readings invert the histogram a visitor reads.
 *
 * A distribution whose counts are all zero is not a distribution — it is the
 * absence of one — so `fromArray()` answers null, exactly as the reference
 * helper refused to store it.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class ReviewDistribution implements \JsonSerializable
{
    /**
     * The counts, always keyed 1 … 5.
     *
     * @var array<int, int>
     */
    public array $counts;

    /**
     * @param array<int, int> $counts Complete five-key map.
     */
    private function __construct(array $counts)
    {
        $this->counts = $counts;
    }

    /**
     * Normalise a per-star map, or null when it carries no counts.
     *
     * Unknown star keys and non-numeric counts are dropped rather than guessed;
     * a negative count is clamped to zero.
     *
     * @param array<array-key, mixed> $value Raw distribution.
     *
     * @throws \InvalidArgumentException When the value is a list.
     */
    public static function fromArray(array $value): ?self
    {
        if (array() === $value) {
            return null;
        }

        if (array_is_list($value)) {
            throw new \InvalidArgumentException(
                'A review distribution must be keyed by star (1-5); a list has no documented direction.'
            );
        }

        $counts = array(1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0);
        $total  = 0;

        foreach ($value as $stars => $count) {
            if (!is_numeric($stars)) {
                continue;
            }

            $stars = (int) $stars;

            if ($stars < 1 || $stars > 5 || !is_numeric($count)) {
                continue;
            }

            $counts[ $stars ] = max(0, (int) $count);
            $total           += $counts[ $stars ];
        }

        return 0 === $total ? null : new self($counts);
    }

    /**
     * Normalise a raw value: an array, or the JSON-object string a migration
     * feed carries. Anything else is absent rather than invalid.
     *
     * @throws \InvalidArgumentException When an array is a list.
     */
    public static function fromValue(mixed $value): ?self
    {
        if (is_string($value)) {
            $value = trim($value);

            if ('' === $value || '{' !== substr($value, 0, 1)) {
                return null;
            }

            $decoded = json_decode($value, true);

            if (!is_array($decoded)) {
                return null;
            }

            $value = $decoded;
        }

        if (!is_array($value)) {
            return null;
        }

        return self::fromArray($value);
    }

    /**
     * How many reviews the distribution accounts for.
     */
    public function total(): int
    {
        return array_sum($this->counts);
    }

    /**
     * @return array<int, int>
     */
    public function toArray(): array
    {
        return $this->counts;
    }

    /**
     * @return array<int, int>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
