<?php

/**
 * A taxonomy term a place belongs to.
 *
 * One type for categories, locations and tags, because they are the same fact
 * on three axes — an id, a display name and a URL slug — and three near-
 * identical classes would only multiply the adapter work. `id` is 0 when the
 * source has no storage id (an imported legacy label), which is why it is not
 * an `int<1, max>`.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class PlaceTerm implements \JsonSerializable
{
    /**
     * @param int    $id   Storage id, 0 when the term is not persisted.
     * @param string $name Display name.
     * @param string $slug URL slug.
     *
     * @throws \InvalidArgumentException When the name or slug is blank.
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
    ) {
        if ('' === trim($name)) {
            throw new \InvalidArgumentException('A place term must have a name.');
        }

        if ('' === trim($slug)) {
            throw new \InvalidArgumentException('A place term must have a slug.');
        }

        if ($id < 0) {
            throw new \InvalidArgumentException('A place term id cannot be negative.');
        }
    }

    /**
     * @return array{id: int, name: string, slug: string}
     */
    public function toArray(): array
    {
        return array(
            'id'   => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
        );
    }

    /**
     * @return array{id: int, name: string, slug: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
