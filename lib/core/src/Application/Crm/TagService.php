<?php

/**
 * Creates, renames, merges and applies CRM tags.
 *
 * A rename changes the label by default; the slug moves only when the caller
 * asks for it, and a slug migration recreates the tag and moves its links so
 * no contact loses the tag. Bulk operations are capped at 500 contacts and
 * report per-call applied/skipped counts.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\TagRegistryInterface;
use Nvoos\Core\Domain\Crm\Tag;

final class TagService
{
    public const MAX_BULK = 500;

    public function __construct(private readonly TagRegistryInterface $registry)
    {
    }

    /**
     * @return list<Tag>
     */
    public function listTags(int $limit = 100, int $offset = 0): array
    {
        return $this->registry->listTags(max(1, min(500, $limit)), max(0, $offset));
    }

    public function getTag(string $slug): ?Tag
    {
        return $this->registry->getTag(Tag::slugify($slug));
    }

    public function create(string $label, string $slug = ''): Tag
    {
        $slug = '' !== $slug ? Tag::slugify($slug) : Tag::slugify($label);

        if ('' === $slug) {
            throw new InvalidArgumentException('A tag needs a label or a slug.');
        }

        if (null !== $this->registry->getTag($slug)) {
            throw new InvalidArgumentException('A tag with that slug already exists.');
        }

        return $this->registry->saveTag(new Tag($slug, $label));
    }

    public function rename(string $slug, string $label, bool $migrateSlug = false): Tag
    {
        $slug  = Tag::slugify($slug);
        $found = $this->registry->getTag($slug);

        if (null === $found) {
            throw new InvalidArgumentException('No tag with that slug exists.');
        }

        if (! $migrateSlug) {
            return $this->registry->saveTag($found->withLabel($label));
        }

        $next = Tag::slugify($label);

        if ('' === $next) {
            throw new InvalidArgumentException('The new label produces an empty slug.');
        }

        if ($next === $slug) {
            return $this->registry->saveTag($found->withLabel($label));
        }

        if (null !== $this->registry->getTag($next)) {
            throw new InvalidArgumentException('The target slug already exists; merge the tags instead.');
        }

        $created = $this->registry->saveTag(new Tag($next, $label));
        $this->registry->mergeTags($slug, $next);
        $this->registry->deleteTag($slug);

        return $created;
    }

    /**
     * Merge source into target; returns the moved link count.
     */
    public function merge(string $sourceSlug, string $targetSlug): int
    {
        $source = Tag::slugify($sourceSlug);
        $target = Tag::slugify($targetSlug);

        if ('' === $source || '' === $target || $source === $target) {
            throw new InvalidArgumentException('Merge needs two different tags.');
        }

        if (null === $this->registry->getTag($source)) {
            throw new InvalidArgumentException('No source tag with that slug exists.');
        }

        if (null === $this->registry->getTag($target)) {
            throw new InvalidArgumentException('No target tag with that slug exists.');
        }

        $moved = $this->registry->mergeTags($source, $target);
        $this->registry->deleteTag($source);

        return $moved;
    }

    /**
     * @param array<mixed, mixed> $contactIds Contact ids.
     * @return array{applied: int, skipped: int}
     */
    public function add(string $slug, array $contactIds): array
    {
        return $this->registry->addTag(Tag::slugify($slug), $this->contactIds($contactIds));
    }

    /**
     * @param array<mixed, mixed> $contactIds Contact ids.
     * @return array{applied: int, skipped: int}
     */
    public function remove(string $slug, array $contactIds): array
    {
        return $this->registry->removeTag(Tag::slugify($slug), $this->contactIds($contactIds));
    }

    /**
     * @param array<mixed, mixed> $contactIds Raw ids.
     * @return list<int>
     */
    private function contactIds(array $contactIds): array
    {
        $clean = array();

        foreach ($contactIds as $id) {
            $id = (int) $id;

            if ($id > 0 && ! in_array($id, $clean, true)) {
                $clean[] = $id;
            }
        }

        if (array() === $clean) {
            throw new InvalidArgumentException('Give at least one contact id.');
        }

        if (count($clean) > self::MAX_BULK) {
            throw new InvalidArgumentException(sprintf('A bulk tag operation may touch at most %d contacts.', self::MAX_BULK));
        }

        return $clean;
    }
}
