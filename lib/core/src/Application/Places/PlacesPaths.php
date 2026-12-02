<?php

/**
 * Where a Places site serves its catalogue and its landings.
 *
 * One value object for the three prefixes, because every caller that needs one
 * needs the relationship between them: a landing path is `<base>/<slug>/`, and
 * a redirect map that pointed at a different shape than the routes emit is a
 * real failure the forge has already shipped once.
 *
 * Prefixes are normalised to a leading slash with no trailing slash, so
 * `places`, `/places/` and ` places ` all produce `/places`. That is not
 * cosmetic: `//places//restaurant//` is a different URL to a crawler.
 *
 * `hideLocations` is a SITE fact (a source with no location taxonomy), not a
 * per-render decision, so it lives with the paths rather than in a template.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Places;

final readonly class PlacesPaths
{
    public string $basePath;
    public string $categoryBasePath;
    public string $locationBasePath;

    /**
     * @param string $basePath         Catalogue prefix.
     * @param string $categoryBasePath Category landing prefix.
     * @param string $locationBasePath Location landing prefix.
     * @param bool   $hideLocations    The source has no location facet.
     *
     * @throws \InvalidArgumentException When a prefix normalises to nothing.
     */
    public function __construct(
        string $basePath = '/places',
        string $categoryBasePath = '/what-to-do',
        string $locationBasePath = '/where-to-go',
        public bool $hideLocations = false,
    ) {
        $this->basePath         = self::normalize($basePath, 'a catalogue base path');
        $this->categoryBasePath = self::normalize($categoryBasePath, 'a category base path');
        $this->locationBasePath = self::normalize($locationBasePath, 'a location base path');
    }

    /**
     * A place's detail URL.
     */
    public function placePath(string $slug): string
    {
        return $this->basePath . '/' . self::slug($slug) . '/';
    }

    /**
     * A category landing URL.
     */
    public function categoryPath(string $slug): string
    {
        return $this->categoryBasePath . '/' . self::slug($slug) . '/';
    }

    /**
     * A location landing URL.
     */
    public function locationPath(string $slug): string
    {
        return $this->locationBasePath . '/' . self::slug($slug) . '/';
    }

    private static function normalize(string $value, string $what): string
    {
        $trimmed = trim($value);
        $trimmed = '/' . ltrim($trimmed, '/');
        $trimmed = rtrim($trimmed, '/');

        if ('' === trim($trimmed, '/')) {
            throw new \InvalidArgumentException('PlacesPaths needs ' . $what . '.');
        }

        return $trimmed;
    }

    private static function slug(string $slug): string
    {
        $trimmed = trim($slug, '/');

        if ('' === $trimmed) {
            throw new \InvalidArgumentException('A place slug cannot be blank.');
        }

        return $trimmed;
    }
}
