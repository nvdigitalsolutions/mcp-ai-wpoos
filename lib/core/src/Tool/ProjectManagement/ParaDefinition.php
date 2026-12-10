<?php

/**
 * Shared PARA vocabulary for the project-management tools.
 *
 * PARA is Projects, Areas, Resources, Archives: deadline-driven work,
 * ongoing responsibilities, topical reference, and the inactive bucket
 * (https://fortelabs.com/blog/para/). WordPress models it as one shared
 * hierarchical taxonomy with four locked roots and auto-archives a project when
 * its status becomes completed or cancelled.
 *
 * ## What this runtime keeps, and what it flattens
 *
 * The four roots, the bucket names, the area meta and the auto-archive
 * candidate rule are kept. **Sub-buckets are not modelled**: the content store
 * exposes a term's id, name, slug and count but not its parent, so a
 * hierarchical term cannot be placed under a root or verified to descend from
 * one. A WordPress site that filed items into sub-buckets will therefore see
 * those items report no root bucket here — they are not silently reclassified,
 * but they are not aggregated under their parent either. Recorded as a
 * deviation in Proposal 164 §164.190.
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

final class ParaDefinition
{
    /** The area content type. */
    public const AREA_TYPE = 'mcp_ai_area';

    /** The project content type. */
    public const PROJECT_TYPE = 'mcp_ai_project';

    /** The shared PARA taxonomy. */
    public const TAXONOMY = 'mcp_ai_para';

    /**
     * Root bucket slug => the term name the store is asked for.
     *
     * Names, not slugs: the content store's `taxonomyInput` is a list of term
     * names, and WordPress seeded the same capitalised names.
     *
     * @var array<string, string>
     */
    public const BUCKETS = array(
        'projects'  => 'Projects',
        'areas'     => 'Areas',
        'resources' => 'Resources',
        'archives'  => 'Archives',
    );

    /** The content types PARA classifies, as in the reference. */
    public const OBJECT_TYPES = array(
        'mcp_ai_project',
        'mcp_ai_task',
        'mcp_ai_event',
        'mcp_ai_area',
        'mcp_ai_doc_tpl',
        'mcp_ai_doc_record',
    );

    public const META_STANDARD = '_para_standard';

    public const META_OWNER = '_para_owner';

    public const META_CADENCE = '_para_review_cadence';

    public const META_LAST_REVIEWED = '_para_last_reviewed';

    public const META_SOURCE_RESOURCE = '_para_source_resource_id';

    public const META_PROJECT_STATUS = '_project_status';

    public const META_PROJECT_END_DATE = '_project_end_date';

    /** Review cadences the area tools accept. */
    public const CADENCES = array('weekly', 'biweekly', 'monthly', 'quarterly', 'annually');

    /**
     * The root bucket an item sits in, or an empty string.
     *
     * The first term that matches a root name wins; a sub-bucket term matches
     * nothing, which is the flattening noted above.
     */
    public static function bucketOf(ContentItem $item): string
    {
        $names = $item->getTerms(self::TAXONOMY);

        foreach (self::BUCKETS as $bucket => $name) {
            if (in_array($name, $names, true)) {
                return $bucket;
            }
        }

        return '';
    }

    /**
     * The term name for a bucket slug, or an empty string.
     */
    public static function termFor(string $bucket): string
    {
        return self::BUCKETS[ $bucket ] ?? '';
    }

    /**
     * Normalise a cadence, defaulting an unknown value.
     *
     * The reference does the same: an unrecognised cadence becomes `monthly`
     * rather than refusing the create, so a model typo still files the area.
     */
    public static function cadence(string $value): string
    {
        $value = strtolower(trim($value));

        return in_array($value, self::CADENCES, true) ? $value : 'monthly';
    }
}
