<?php

/**
 * An in-memory content store for tool tests.
 *
 * Implements the parts of `ContentStoreInterface` the project-management tools
 * use: find, query with type/status/meta/taxonomy filters, create, update (meta
 * merged, taxonomy replaced) and the term vocabulary. It is deliberately small
 * and deterministic — no permissions, no pagination surprises — so a test
 * asserts the tool's behaviour rather than the store's.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\ContentStoreInterface;
use Nvoos\Core\Domain\Entity\ContentCollection;
use Nvoos\Core\Domain\Entity\ContentItem;
use Nvoos\Core\Domain\Entity\ContentQuery;
use Nvoos\Core\Domain\Entity\CreateContentCommand;
use Nvoos\Core\Domain\Entity\UpdateContentCommand;
use Nvoos\Core\Domain\Error\NotFoundException;

final class InMemoryContentStore implements ContentStoreInterface
{
    /** @var array<int, ContentItem> */
    private array $items = array();

    private int $nextId = 1;

    /** @var array<string, array<string, int>> taxonomy => name => term id */
    private array $terms = array();

    private int $nextTermId = 1;

    /**
     * @param list<ContentItem> $seed
     */
    public function __construct(array $seed = array())
    {
        foreach ($seed as $item) {
            $this->items[ $item->id ] = $item;
            $this->nextId             = max($this->nextId, $item->id + 1);

            foreach ($item->taxonomy as $taxonomy => $names) {
                foreach ($names as $name) {
                    $this->ensureTerm($taxonomy, $name);
                }
            }
        }
    }

    public function find(int $id, ?int $userId = null): ?ContentItem
    {
        return $this->items[ $id ] ?? null;
    }

    public function query(ContentQuery $query): ContentCollection
    {
        $rows = array();

        foreach ($this->items as $item) {
            if ($this->matches($item, $query)) {
                $rows[] = $item;
            }
        }

        usort(
            $rows,
            static function (ContentItem $a, ContentItem $b) use ($query): int {
                $left  = 'title' === $query->orderBy ? $a->title : $a->updatedAt->getTimestamp();
                $right = 'title' === $query->orderBy ? $b->title : $b->updatedAt->getTimestamp();

                $result = $left <=> $right;

                return 'ASC' === strtoupper($query->order) ? $result : -$result;
            }
        );

        $total   = count($rows);
        $perPage = max(1, $query->perPage);
        $page    = max(1, $query->page);
        $items   = array_slice($rows, ($page - 1) * $perPage, $perPage);

        return new ContentCollection(
            items: array_values($items),
            total: $total,
            page: $page,
            perPage: $perPage,
            totalPages: max(1, (int) ceil($total / $perPage)),
        );
    }

    public function create(CreateContentCommand $command): ContentItem
    {
        $taxonomy = array();

        foreach ($command->taxonomyInput as $name => $terms) {
            $taxonomy[ $name ] = array_values($terms);

            foreach ($terms as $term) {
                $this->ensureTerm($name, $term);
            }
        }

        $now  = new \DateTimeImmutable('now');
        $item = new ContentItem(
            id: $this->nextId++,
            title: $command->title,
            content: $command->content,
            status: $command->status,
            type: $command->type,
            authorId: $command->authorId,
            createdAt: $now,
            updatedAt: $now,
            meta: $command->meta,
            taxonomy: $taxonomy,
            excerpt: $command->excerpt,
        );

        $this->items[ $item->id ] = $item;

        return $item;
    }

    public function update(int $id, UpdateContentCommand $command): ContentItem
    {
        $item = $this->items[ $id ] ?? null;

        if (null === $item) {
            throw new NotFoundException('Content not found.', 'content', $id);
        }

        $meta = $item->meta;

        foreach ($command->meta as $key => $value) {
            $meta[ $key ] = $value;
        }

        $taxonomy = $item->taxonomy;

        foreach ($command->taxonomyInput as $name => $terms) {
            $taxonomy[ $name ] = array_values($terms);

            foreach ($terms as $term) {
                $this->ensureTerm($name, $term);
            }
        }

        $updated = new ContentItem(
            id: $item->id,
            title: $command->title ?? $item->title,
            content: $command->content ?? $item->content,
            status: $command->status ?? $item->status,
            type: $item->type,
            authorId: $item->authorId,
            createdAt: $item->createdAt,
            updatedAt: new \DateTimeImmutable('now'),
            meta: $meta,
            taxonomy: $taxonomy,
            excerpt: $command->excerpt ?? $item->excerpt,
            slug: $item->slug,
        );

        $this->items[ $id ] = $updated;

        return $updated;
    }

    public function delete(int $id, int $userId): void
    {
        if (! isset($this->items[ $id ])) {
            throw new NotFoundException('Content not found.', 'content', $id);
        }

        unset($this->items[ $id ]);
    }

    public function getMeta(int $id): array
    {
        return $this->items[ $id ]->meta ?? array();
    }

    public function getTaxonomyTerms(int $id): array
    {
        return $this->items[ $id ]->taxonomy ?? array();
    }

    public function listTaxonomyTerms(string $taxonomy, int $limit = 200): array
    {
        $terms = array();

        foreach ($this->terms[ $taxonomy ] ?? array() as $name => $termId) {
            $terms[] = array(
                'id'    => $termId,
                'name'  => $name,
                'slug'  => strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $name)),
                'count' => $this->countTerm($taxonomy, $name),
            );
        }

        usort($terms, static fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        return array_slice($terms, 0, max(1, $limit));
    }

    public function userCanAccess(int $id, int $userId, string $operation = 'read'): bool
    {
        return isset($this->items[ $id ]);
    }

    /**
     * Seed a term without an item, so a vocabulary test does not need content.
     */
    public function seedTerm(string $taxonomy, string $name): int
    {
        return $this->ensureTerm($taxonomy, $name);
    }

    /**
     * @return list<ContentItem>
     */
    public function all(): array
    {
        return array_values($this->items);
    }

    private function matches(ContentItem $item, ContentQuery $query): bool
    {
        if (array() !== $query->types && ! in_array($item->type, $query->types, true)) {
            return false;
        }

        if (array() !== $query->statuses && ! in_array($item->status, $query->statuses, true)) {
            return false;
        }

        foreach ($query->metaQuery as $clause) {
            if (! is_array($clause) || ! isset($clause['key'])) {
                continue;
            }

            $key      = (string) $clause['key'];
            $value    = $clause['value'] ?? null;
            $compare  = strtoupper((string) ( $clause['compare'] ?? '=' ));
            $actual   = $item->meta[ $key ] ?? null;

            if ('IN' === $compare) {
                $values = is_array($value) ? array_values($value) : array($value);

                if (! in_array($actual, $values, true) && ! in_array((string) $actual, array_map('strval', $values), true)) {
                    return false;
                }

                continue;
            }

            if ((string) $actual !== (string) $value) {
                return false;
            }
        }

        foreach ($query->taxQuery as $clause) {
            if (! is_array($clause) || ! isset($clause['taxonomy'])) {
                continue;
            }

            $taxonomy = (string) $clause['taxonomy'];
            $field    = (string) ( $clause['field'] ?? 'name' );
            $terms    = $clause['terms'] ?? array();
            $terms    = is_array($terms) ? $terms : array($terms);
            $names    = $item->taxonomy[ $taxonomy ] ?? array();

            $haystack = array();

            foreach ($names as $name) {
                $haystack[] = 'slug' === $field
                    ? strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $name))
                    : $name;
            }

            if (array() === array_intersect($haystack, array_map('strval', $terms))) {
                return false;
            }
        }

        return true;
    }

    private function ensureTerm(string $taxonomy, string $name): int
    {
        if (! isset($this->terms[ $taxonomy ][ $name ])) {
            $this->terms[ $taxonomy ][ $name ] = $this->nextTermId++;
        }

        return $this->terms[ $taxonomy ][ $name ];
    }

    private function countTerm(string $taxonomy, string $name): int
    {
        $count = 0;

        foreach ($this->items as $item) {
            if (in_array($name, $item->taxonomy[ $taxonomy ] ?? array(), true)) {
                $count++;
            }
        }

        return $count;
    }
}
