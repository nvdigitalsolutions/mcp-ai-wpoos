<?php

/**
 * In-memory TagRegistryInterface for unit tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\TagRegistryInterface;
use Nvoos\Core\Domain\Crm\Tag;

final class InMemoryTagRegistry implements TagRegistryInterface
{
    /** @var array<string, Tag> */
    public array $tags = array();

    /** @var array<string, list<int>> */
    public array $links = array();

    public function listTags(int $limit = 100, int $offset = 0): array
    {
        return array_slice(array_values($this->tags), $offset, $limit);
    }

    public function getTag(string $slug): ?Tag
    {
        return $this->tags[ $slug ] ?? null;
    }

    public function saveTag(Tag $tag): Tag
    {
        $this->tags[ $tag->slug ] = $tag;

        return $tag;
    }

    public function deleteTag(string $slug): bool
    {
        unset($this->tags[ $slug ], $this->links[ $slug ]);

        return true;
    }

    public function taggedContactIds(string $slug, int $limit = 500, int $offset = 0): array
    {
        return array_slice($this->links[ $slug ] ?? array(), $offset, $limit);
    }

    public function addTag(string $slug, array $contactIds): array
    {
        $applied = 0;
        $links   = $this->links[ $slug ] ?? array();

        foreach ($contactIds as $id) {
            if (! in_array($id, $links, true)) {
                $links[] = $id;
                ++$applied;
            }
        }

        $this->links[ $slug ] = $links;

        return array( 'applied' => $applied, 'skipped' => count($contactIds) - $applied );
    }

    public function removeTag(string $slug, array $contactIds): array
    {
        $applied = 0;
        $links   = $this->links[ $slug ] ?? array();

        foreach ($contactIds as $id) {
            $index = array_search($id, $links, true);

            if (false !== $index) {
                unset($links[ $index ]);
                ++$applied;
            }
        }

        $this->links[ $slug ] = array_values($links);

        return array( 'applied' => $applied, 'skipped' => count($contactIds) - $applied );
    }

    public function mergeTags(string $sourceSlug, string $targetSlug): int
    {
        $moved = 0;
        $links = $this->links[ $targetSlug ] ?? array();

        foreach ($this->links[ $sourceSlug ] ?? array() as $id) {
            if (! in_array($id, $links, true)) {
                $links[] = $id;
                ++$moved;
            }
        }

        $this->links[ $targetSlug ] = $links;

        return $moved;
    }
}
