<?php

/**
 * Builds and checks content-addressed dataset versions.
 *
 * The service is deliberately thin: identity comes from {@see EvalItem::contentHash()},
 * ordering is normalised here, and integrity is enforced by
 * {@see DatasetVersion}'s constructor. Its job is to make "which dataset was
 * this run measured against?" a hash comparison rather than a best guess.
 *
 * Duplicate items are refused. A dataset that contains the same case twice
 * inflates its own scores; the compiler already removes exact duplicates, so a
 * duplicate reaching versioning is a pipeline bug worth failing on.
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

use Nvoos\Core\Domain\Error\ValidationException;
use Nvoos\Core\Domain\ValueObject\Eval\DatasetVersion;
use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;

final class DatasetVersioner
{
    /**
     * Version a set of items.
     *
     * @param list<EvalItem>  $items      Items in any order.
     * @param string          $schemaHash Hash of the dataset item schema.
     * @param string          $tag        Version tag.
     * @param string          $createdAt  ISO 8601 timestamp.
     * @param DatasetVersion|null $parent Previous version, when this supersedes one.
     *
     * @throws \InvalidArgumentException When the set is empty or a hash is malformed.
     * @throws ValidationException       When the set contains duplicate items.
     */
    public function version(
        array $items,
        string $schemaHash,
        string $tag,
        string $createdAt,
        ?DatasetVersion $parent = null
    ): DatasetVersion {
        $hashes = $this->hashes($items);

        if (\count(\array_unique($hashes)) !== \count($hashes)) {
            throw new ValidationException(
                'Dataset contains duplicate items.',
                array('items' => array('Duplicate content hashes; compile the dataset before versioning.'))
            );
        }

        return new DatasetVersion(
            $tag,
            $schemaHash,
            $hashes,
            DatasetVersion::contentHashFor($schemaHash, $hashes),
            $parent?->contentHash,
            $createdAt
        );
    }

    /**
     * Whether a set of items still matches a version.
     *
     * @param list<EvalItem> $items Items in any order.
     */
    public function matches(DatasetVersion $version, array $items): bool
    {
        return \hash_equals(
            $version->contentHash,
            DatasetVersion::contentHashFor($version->schemaHash, $this->hashes($items))
        );
    }

    /**
     * Sorted item hashes.
     *
     * @param list<EvalItem> $items Items in any order.
     *
     * @return list<string>
     *
     * @throws \InvalidArgumentException When the set is empty.
     */
    private function hashes(array $items): array
    {
        if (array() === $items) {
            throw new \InvalidArgumentException('Cannot version an empty dataset.');
        }

        $hashes = array();

        foreach ($items as $item) {
            $hashes[] = $item->contentHash();
        }

        \sort($hashes, SORT_STRING);

        return \array_values($hashes);
    }
}
