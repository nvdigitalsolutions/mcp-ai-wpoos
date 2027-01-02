<?php

/**
 * Deterministic dataset compiler: dedupe, stratify, and split eval items.
 *
 * A dataset that is deduped differently on every run cannot be compared across
 * runs, so every step here is order-independent and seed-stable:
 *
 *   - identity is the canonical hash of input plus expected output;
 *   - two items with the same input and *different* outputs are a **conflict**,
 *     reported rather than silently collapsed;
 *   - stratification groups items by a metadata path (default
 *     `metadata.flow`) so every flow is represented in every split;
 *   - splitting is a seeded ranking of item ids, not a call to `shuffle()`,
 *     so the same seed always produces the same partition regardless of input
 *     order.
 *
 * Allocation is largest-remainder with a coverage repair: when a stratum has at
 * least as many items as non-zero splits, every split receives one item before
 * the remainder is distributed proportionally. A three-item flow therefore
 * lands 1/1/1 instead of 2/1/0 — a pilot needs each split to see each flow.
 *
 * The holdout split is sealed: {@see trainingSplits()} returns train and dev
 * only, so a training loop cannot accidentally optimise against it.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

// phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames.evalFound -- False positive: PHP 8.0+ allows reserved keywords as namespace segments.
namespace Nvoos\Core\Domain\Service\Eval;

use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;
use Nvoos\Core\Support\CanonicalJson;

final class EvalDatasetCompiler
{
    private const DEFAULT_STRATUM = 'unassigned';

    /** @var list<string> */
    private const SPLITS = array(
        EvalItem::SPLIT_TRAIN,
        EvalItem::SPLIT_DEV,
        EvalItem::SPLIT_HOLDOUT,
    );

    /**
     * Drop exact duplicates and report conflicting inputs.
     *
     * Exact duplicates share both the input hash and the output hash; the
     * first item in id order is kept. A group with more than one output hash
     * is a conflict: the first item is kept so compilation can continue, and
     * every id in the group is reported so a human can adjudicate.
     *
     * @param list<EvalItem> $items Items in any order.
     *
     * @return array{
     *     items: list<EvalItem>,
     *     duplicates: int,
     *     duplicate_ids: list<string>,
     *     conflicts: int,
     *     conflict_ids: list<string>
     * }
     */
    public function dedupe(array $items): array
    {
        /** @var array<string, list<EvalItem>> $byInput */
        $byInput = array();

        foreach ($this->sorted($items) as $item) {
            $byInput[ $this->inputHash($item) ][] = $item;
        }

        $kept          = array();
        $duplicateIds  = array();
        $conflictIds   = array();

        foreach ($byInput as $group) {
            $kept[] = $group[0];

            $outputHashes = array();

            foreach ($group as $item) {
                $outputHashes[ $this->outputHash($item) ] = true;
            }

            if (\count($outputHashes) > 1) {
                foreach ($group as $item) {
                    $conflictIds[] = $item->id;
                }

                continue;
            }

            foreach (\array_slice($group, 1) as $item) {
                $duplicateIds[] = $item->id;
            }
        }

        \sort($duplicateIds, SORT_STRING);
        \sort($conflictIds, SORT_STRING);

        return array(
            'items'         => $this->sorted($kept),
            'duplicates'    => \count($duplicateIds),
            'duplicate_ids' => \array_values(\array_unique($duplicateIds)),
            'conflicts'     => \count($conflictIds),
            'conflict_ids'  => \array_values(\array_unique($conflictIds)),
        );
    }

    /**
     * Group items by a dotted item path.
     *
     * Unresolvable or non-scalar values fall back to `unassigned`, so a missing
     * `metadata.flow` cannot silently drop an item from the split.
     *
     * @param list<EvalItem> $items Items in any order.
     *
     * @return array<string, list<EvalItem>> Groups keyed by stratum, both sorted.
     */
    public function stratify(array $items, string $by = 'metadata.flow'): array
    {
        /** @var array<string, list<EvalItem>> $groups */
        $groups = array();

        foreach ($items as $item) {
            $value = $this->path($item, $by);
            $key   = \is_scalar($value) ? (string) $value : self::DEFAULT_STRATUM;

            if ('' === \trim($key)) {
                $key = self::DEFAULT_STRATUM;
            }

            $groups[ $key ][] = $item;
        }

        \ksort($groups, SORT_STRING);

        foreach ($groups as $key => $group) {
            $groups[ $key ] = $this->sorted($group);
        }

        return $groups;
    }

    /**
     * Assign every item to train, dev, or holdout.
     *
     * Ordering inside a stratum is a seeded hash of the stratum key and item
     * id, so the same seed produces the same partition for the same set in any
     * input order.
     *
     * @param list<EvalItem> $items Items in any order.
     *
     * @return array{train: list<EvalItem>, dev: list<EvalItem>, holdout: list<EvalItem>}
     *
     * @throws \InvalidArgumentException When the ratios are outside their domain.
     */
    public function split(
        array $items,
        float $train = 0.6,
        float $dev = 0.2,
        float $holdout = 0.2,
        int $seed = 42
    ): array {
        $this->assertRatios($train, $dev, $holdout);

        /** @var array{train: list<EvalItem>, dev: list<EvalItem>, holdout: list<EvalItem>} $result */
        $result = array(
            EvalItem::SPLIT_TRAIN   => array(),
            EvalItem::SPLIT_DEV     => array(),
            EvalItem::SPLIT_HOLDOUT => array(),
        );

        foreach ($this->stratify($items) as $stratum => $groupItems) {
            $ordered = $this->seededOrder($groupItems, $stratum, $seed);
            $counts  = $this->allocate(\count($ordered), $train, $dev, $holdout);
            $offset  = 0;

            foreach ($counts as $split => $count) {
                foreach (\array_slice($ordered, $offset, $count) as $item) {
                    $result[ $split ][] = $this->withSplit($item, $split);
                }

                $offset += $count;
            }
        }

        foreach (self::SPLITS as $split) {
            $result[ $split ] = $this->sorted($result[ $split ]);
        }

        return $result;
    }

    /**
     * Compile a raw item list end to end.
     *
     * @param list<EvalItem> $items Items in any order.
     * @param array<string, mixed> $options `by`, `train`, `dev`, `holdout`, `seed`.
     *
     * @return array{
     *     train: list<EvalItem>,
     *     dev: list<EvalItem>,
     *     holdout: list<EvalItem>,
     *     duplicates: int,
     *     duplicate_ids: list<string>,
     *     conflicts: int,
     *     conflict_ids: list<string>,
     *     groups: array<string, int>
     * }
     *
     * @throws \InvalidArgumentException When a ratio is invalid or the default stratum path is empty.
     */
    public function compile(array $items, array $options = array()): array
    {
        $by = $this->optionString($options, 'by', 'metadata.flow');

        if ('' === \trim($by)) {
            throw new \InvalidArgumentException('The stratification path cannot be empty.');
        }

        $deduped = $this->dedupe($items);
        $split   = $this->split(
            $deduped['items'],
            $this->optionFloat($options, 'train', 0.6),
            $this->optionFloat($options, 'dev', 0.2),
            $this->optionFloat($options, 'holdout', 0.2),
            $this->optionInt($options, 'seed', 42)
        );

        $groupCounts = array();

        foreach ($this->stratify($deduped['items'], $by) as $stratum => $groupItems) {
            $groupCounts[ $stratum ] = \count($groupItems);
        }

        return array(
            'train'         => $split[ EvalItem::SPLIT_TRAIN ],
            'dev'           => $split[ EvalItem::SPLIT_DEV ],
            'holdout'       => $split[ EvalItem::SPLIT_HOLDOUT ],
            'duplicates'    => $deduped['duplicates'],
            'duplicate_ids' => $deduped['duplicate_ids'],
            'conflicts'     => $deduped['conflicts'],
            'conflict_ids'  => $deduped['conflict_ids'],
            'groups'        => $groupCounts,
        );
    }

    /**
     * The splits a training loop may see — everything except the sealed holdout.
     *
     * @param array{train: list<EvalItem>, dev: list<EvalItem>, holdout: list<EvalItem>} $compiled
     *
     * @return array{train: list<EvalItem>, dev: list<EvalItem>}
     */
    public function trainingSplits(array $compiled): array
    {
        return array(
            'train' => $compiled[ EvalItem::SPLIT_TRAIN ],
            'dev'   => $compiled[ EvalItem::SPLIT_DEV ],
        );
    }

    /**
     * @throws \InvalidArgumentException When a ratio is outside [0, 1] or the three do not sum to 1.
     */
    private function assertRatios(float $train, float $dev, float $holdout): void
    {
        foreach (array('train' => $train, 'dev' => $dev, 'holdout' => $holdout) as $name => $ratio) {
            if ($ratio < 0.0 || $ratio > 1.0) {
                throw new \InvalidArgumentException(
                    \sprintf('The %s ratio must be between 0 and 1.', $name)
                );
            }
        }

        if (\abs(($train + $dev + $holdout) - 1.0) > 0.001) {
            throw new \InvalidArgumentException('The train, dev, and holdout ratios must sum to 1.');
        }

        if ($train + $dev + $holdout <= 0.0) {
            throw new \InvalidArgumentException('At least one split must receive items.');
        }
    }

    /**
     * Allocate a stratum's items across the splits.
     *
     * Largest remainder first, then a coverage repair: when the stratum can
     * spare one item per non-zero split, a split that rounded to zero steals
     * from the largest donor. This keeps small flows visible in every split
     * without distorting large ones.
     *
     * @return array{train: int, dev: int, holdout: int}
     */
    private function allocate(int $count, float $train, float $dev, float $holdout): array
    {
        /** @var array<string, float> $ratios */
        $ratios = array(
            EvalItem::SPLIT_TRAIN   => $train,
            EvalItem::SPLIT_DEV     => $dev,
            EvalItem::SPLIT_HOLDOUT => $holdout,
        );

        /** @var array<string, int> $counts */
        $counts    = array_fill_keys(self::SPLITS, 0);
        $fractions = array();

        foreach ($ratios as $split => $ratio) {
            $quota             = $count * $ratio;
            $floor             = (int) \floor($quota);
            $counts[ $split ]  = $floor;
            $fractions[ $split ] = $quota - $floor;
        }

        $left = $count - (int) \array_sum($counts);
        $order = self::SPLITS;
        $index = array_flip($order);

        \usort(
            $order,
            static function (string $left, string $right) use ($fractions, $index): int {
                $cmp = $fractions[ $right ] <=> $fractions[ $left ];

                return 0 !== $cmp ? $cmp : $index[ $left ] <=> $index[ $right ];
            }
        );

        if ($left < 0) {
            // Floating drift above the tolerance can floor one seat too many.
            // Take it back from the split with the smallest remainder first.
            $reverse = \array_reverse($order);

            for ($seat = 0; $seat < -$left; ++$seat) {
                $target = $reverse[ $seat % \count($reverse) ];

                if ($counts[ $target ] > 0) {
                    --$counts[ $target ];
                }
            }

            $left = 0;
        }

        for ($seat = 0; $seat < $left; ++$seat) {
            ++$counts[ $order[ $seat % \count($order) ] ];
        }

        $active = array_keys(\array_filter($ratios, static fn (float $ratio): bool => $ratio > 0.0));

        if ($count >= \count($active)) {
            foreach ($active as $split) {
                if ($counts[ $split ] > 0) {
                    continue;
                }

                $donor = null;

                foreach ($active as $candidate) {
                    if ($counts[ $candidate ] <= 1) {
                        continue;
                    }

                    if (null === $donor || $counts[ $candidate ] > $counts[ $donor ]) {
                        $donor = $candidate;
                    }
                }

                if (null !== $donor) {
                    --$counts[ $donor ];
                    ++$counts[ $split ];
                }
            }
        }

        return array(
            EvalItem::SPLIT_TRAIN   => $counts[ EvalItem::SPLIT_TRAIN ],
            EvalItem::SPLIT_DEV     => $counts[ EvalItem::SPLIT_DEV ],
            EvalItem::SPLIT_HOLDOUT => $counts[ EvalItem::SPLIT_HOLDOUT ],
        );
    }

    /**
     * Seed-stable ordering: rank by a hash of stratum, seed, and id.
     *
     * @param list<EvalItem> $items Items in any order.
     *
     * @return list<EvalItem>
     */
    private function seededOrder(array $items, string $stratum, int $seed): array
    {
        $ranked = array();

        foreach ($items as $item) {
            $ranked[] = array(
                'rank' => \hash('sha256', \sprintf('%d|%s|%s', $seed, $stratum, $item->id)),
                'item' => $item,
            );
        }

        \usort(
            $ranked,
            static function (array $left, array $right): int {
                $cmp = \strcmp($left['rank'], $right['rank']);

                return 0 !== $cmp ? $cmp : \strcmp($left['item']->id, $right['item']->id);
            }
        );

        return \array_values(\array_map(static fn (array $entry): EvalItem => $entry['item'], $ranked));
    }

    /**
     * Resolve a dotted path against an item.
     */
    private function path(EvalItem $item, string $path): mixed
    {
        $segments = \explode('.', $path);
        $root     = \array_shift($segments);

        $value = match ($root) {
            'id'              => $item->id,
            'input'           => $item->input,
            'expected_output' => $item->expectedOutput,
            'split'           => $item->split,
            'provenance'      => $item->provenance,
            'metadata'        => $item->metadata,
            'rubric_version'  => $item->rubricVersion,
            default           => null,
        };

        foreach ($segments as $segment) {
            if (! \is_array($value) || ! \array_key_exists($segment, $value)) {
                return null;
            }

            $value = $value[ $segment ];
        }

        return $value;
    }

    private function withSplit(EvalItem $item, string $split): EvalItem
    {
        if ($split === $item->split) {
            return $item;
        }

        return new EvalItem(
            $item->id,
            $item->input,
            $item->expectedOutput,
            $split,
            $item->provenance,
            $item->metadata,
            $item->rubricVersion
        );
    }

    private function inputHash(EvalItem $item): string
    {
        return $this->hashPayload($item->input);
    }

    private function outputHash(EvalItem $item): string
    {
        return $this->hashPayload($item->expectedOutput);
    }

    /**
     * Canonical hash of a payload.
     *
     * Floats are outside canonical v1, so they are normalised to a
     * round-trippable string first. Two equal doubles render identically, which
     * is all dedupe needs.
     */
    private function hashPayload(mixed $payload): string
    {
        return \hash('sha256', CanonicalJson::encode($this->normalise($payload)));
    }

    private function normalise(mixed $value): mixed
    {
        if (\is_float($value)) {
            return 'float:' . \sprintf('%.17g', $value);
        }

        if (\is_array($value)) {
            $out = array();

            foreach ($value as $key => $item) {
                $out[ $key ] = $this->normalise($item);
            }

            return $out;
        }

        return $value;
    }

    /**
     * Stable order for dedupe results and split outputs.
     *
     * @param list<EvalItem> $items Items in any order.
     *
     * @return list<EvalItem>
     */
    private function sorted(array $items): array
    {
        \usort($items, fn (EvalItem $left, EvalItem $right): int => $this->compare($left, $right));

        return \array_values($items);
    }

    private function compare(EvalItem $left, EvalItem $right): int
    {
        $cmp = \strcmp($left->id, $right->id);

        if (0 !== $cmp) {
            return $cmp;
        }

        return \strcmp(
            $this->inputHash($left) . $this->outputHash($left),
            $this->inputHash($right) . $this->outputHash($right)
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    private function optionString(array $options, string $key, string $default): string
    {
        $value = $options[ $key ] ?? null;

        return \is_string($value) ? $value : $default;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function optionFloat(array $options, string $key, float $default): float
    {
        $value = $options[ $key ] ?? null;

        if (\is_float($value)) {
            return $value;
        }

        return \is_int($value) ? (float) $value : $default;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function optionInt(array $options, string $key, int $default): int
    {
        $value = $options[ $key ] ?? null;

        return \is_int($value) ? $value : $default;
    }
}
