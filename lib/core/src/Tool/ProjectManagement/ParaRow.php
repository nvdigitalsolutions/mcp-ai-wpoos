<?php

/**
 * Area row assembler — the `mcp_ai_area` wire shape.
 *
 * Mirrors `WP_MCP_AI_PARA_Area_CPT::get_area()` field for field, so a model
 * that learned the tool on WordPress sees the same keys here. Shared by the
 * create, update and list paths for the same reason `TaskRow` exists: one
 * projection means a read and a write cannot disagree about an area.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\ProjectManagement;

use Nvoos\Core\Domain\Entity\ContentItem;

final class ParaRow
{
    /**
     * @return array<string, mixed>
     */
    public static function area(ContentItem $item): array
    {
        $meta = $item->meta;

        return array(
            'id'             => $item->id,
            'title'          => $item->title,
            'description'    => $item->content,
            'standard'       => (string) ( $meta[ ParaDefinition::META_STANDARD ] ?? '' ),
            'owner_id'       => (int) ( $meta[ ParaDefinition::META_OWNER ] ?? 0 ),
            'review_cadence' => (string) ( $meta[ ParaDefinition::META_CADENCE ] ?? '' ),
            'last_reviewed'  => (string) ( $meta[ ParaDefinition::META_LAST_REVIEWED ] ?? '' ),
            'status'         => $item->status,
        );
    }
}
