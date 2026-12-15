<?php

/**
 * CRM tag storage and contact links.
 *
 * The registry owns persistence; the service owns slug normalisation, the bulk
 * ceiling and merge semantics. `mergeTags()` moves every link from the source
 * to the target and returns how many it moved; deleting the source is the
 * service's explicit next step.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Crm\Tag;

interface TagRegistryInterface
{
    /**
     * @return list<Tag>
     */
    public function listTags(int $limit = 100, int $offset = 0): array;

    public function getTag(string $slug): ?Tag;

    public function saveTag(Tag $tag): Tag;

    public function deleteTag(string $slug): bool;

    /**
     * @return list<int>
     */
    public function taggedContactIds(string $slug, int $limit = 500, int $offset = 0): array;

    /**
     * @param list<int> $contactIds Contact ids.
     * @return array{applied: int, skipped: int}
     */
    public function addTag(string $slug, array $contactIds): array;

    /**
     * @param list<int> $contactIds Contact ids.
     * @return array{applied: int, skipped: int}
     */
    public function removeTag(string $slug, array $contactIds): array;

    /**
     * Move every link from source to target and return the moved count.
     */
    public function mergeTags(string $sourceSlug, string $targetSlug): int;
}
