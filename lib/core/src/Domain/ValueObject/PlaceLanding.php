<?php

/**
 * One crawlable landing page: a category or a location with its place count.
 *
 * A landing exists only when it has at least one place. The search-quality floor
 * (how many places justify a page at all) belongs to the application policy, not
 * to this type — but a zero-place landing is never representable, because a page
 * that lists nothing is the thin-content pattern Google's scaled-content-abuse
 * policy exists to catch.
 *
 * `path` is absolute (`/what-to-do/restaurant/`) and includes the configured
 * base, so a sitemap and a link can both be written without knowing the config.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class PlaceLanding implements \JsonSerializable
{
    /**
     * @param PlaceLandingKind $kind  Category or location.
     * @param string           $slug  Term slug.
     * @param string           $label Term name.
     * @param string           $path  Absolute landing path.
     * @param int              $count Number of places behind it.
     *
     * @throws \InvalidArgumentException When the landing is empty or malformed.
     */
    public function __construct(
        public PlaceLandingKind $kind,
        public string $slug,
        public string $label,
        public string $path,
        public int $count,
    ) {
        if ('' === trim($slug)) {
            throw new \InvalidArgumentException('A landing needs a slug.');
        }

        if ('' === trim($label)) {
            throw new \InvalidArgumentException('A landing needs a label.');
        }

        if (1 !== preg_match('#^/#', $path)) {
            throw new \InvalidArgumentException('A landing path must be absolute.');
        }

        if ($count < 1) {
            throw new \InvalidArgumentException('A landing must have at least one place.');
        }
    }

    /**
     * The map key: the kind and slug, e.g. `category:restaurant`.
     */
    public function key(): string
    {
        return $this->kind->value . ':' . $this->slug;
    }

    /**
     * @return array{kind: string, slug: string, label: string, path: string, count: int}
     */
    public function toArray(): array
    {
        return array(
            'kind'  => $this->kind->value,
            'slug'  => $this->slug,
            'label' => $this->label,
            'path'  => $this->path,
            'count' => $this->count,
        );
    }

    /**
     * @return array{kind: string, slug: string, label: string, path: string, count: int}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
