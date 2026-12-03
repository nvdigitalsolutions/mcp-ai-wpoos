<?php

/**
 * The frozen catalogue of Place tool slugs and their required capabilities.
 *
 * Every Place tool — the thirteen in the Pro toolkit today, and any host that
 * re-implements them — is addressed by the same slug and gated by the same
 * capability. That is not a detail: an assistant's saved tool allow-list, a
 * workflow node, and an MCP client's `tools/call` all break silently when a
 * slug changes, and a capability that loosens from `edit_posts` to `read` is a
 * permission regression.
 *
 * Keeping the list here, in the MIT kernel, gives the migration a single oracle:
 * the WordPress adapter's parity test asserts its classes against this map, and
 * a future Laravel host implements against the same names. Adding, renaming or
 * re-gating a tool now requires editing this file and its test — which is the
 * point.
 *
 * Slugs, not classes: the class namespace is host-specific, the tool identity is
 * not.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Places;

final class PlaceToolCatalog
{
    public const EDIT_POSTS = 'edit_posts';
    public const READ       = 'read';

    /**
     * slug => the capability required to execute it.
     *
     * `find_bookable_places` is a read-only lookup and stays at `read`; every
     * other tool creates or mutates a listing and requires `edit_posts`.
     *
     * @var array<string, string>
     */
    public const TOOLS = array(
        'create_place'              => self::EDIT_POSTS,
        'get_place'                 => self::EDIT_POSTS,
        'list_places'               => self::EDIT_POSTS,
        'update_place'              => self::EDIT_POSTS,
        'delete_place'              => self::EDIT_POSTS,
        'research_place'            => self::EDIT_POSTS,
        'search_and_save_places'    => self::EDIT_POSTS,
        'enrich_place_details'      => self::EDIT_POSTS,
        'enrich_place_coordinates'  => self::EDIT_POSTS,
        'import_places'             => self::EDIT_POSTS,
        'import_places_from_html'   => self::EDIT_POSTS,
        'place_providers'           => self::EDIT_POSTS,
        'find_bookable_places'      => self::READ,
    );

    /**
     * Every Place tool slug, in catalogue order.
     *
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_values(array_map('strval', array_keys(self::TOOLS)));
    }

    /**
     * The capability a slug requires, or null when it is not a Place tool.
     */
    public static function capabilityFor(string $slug): ?string
    {
        return self::TOOLS[$slug] ?? null;
    }

    /**
     * Whether a slug belongs to this toolkit.
     */
    public static function isPlaceTool(string $slug): bool
    {
        return isset(self::TOOLS[$slug]);
    }
}
