<?php

/**
 * Create a PARA Area — an ongoing responsibility.
 *
 * Port of `WP_MCP_AI_Tool_PARA_Create_Area` (Proposal 164 §164.190). An area is
 * an `mcp_ai_area` record with a standard, an owner and a review cadence, filed
 * under the `Areas` root; "what good looks like" is the standard, and the
 * cadence is its review rhythm (weekly…annually).
 *
 * An unrecognised cadence falls back to `monthly` rather than refusing the
 * create, matching the reference: a model typo still files the area, and the
 * reply shows the cadence that was stored.
 *
 * **Owner.** The reference checks `get_user_by()` before storing an owner. This
 * runtime has no user-directory contract, so the id is stored without an
 * existence check. Recorded in Proposal 164 §164.190.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\ProjectManagement;

use Nvoos\Core\Domain\Entity\CreateContentCommand;
use Nvoos\Core\Domain\Error\AccessDeniedException;

final class ParaCreateAreaTool extends ParaTool
{
    public function getSlug(): string
    {
        return 'para_create_area';
    }

    public function getName(): string
    {
        return 'PARA: Create Area';
    }

    public function getDescription(): string
    {
        return 'Creates a PARA Area — an ongoing responsibility with a standard to maintain, an owner, and a review cadence (weekly, biweekly, monthly, quarterly, annually). Areas have no deadline; deadline-driven work belongs in create_project.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'title'          => array(
                    'type'        => 'string',
                    'description' => 'Area title.',
                    'maxLength'   => 200,
                ),
                'description'    => array(
                    'type'        => 'string',
                    'description' => 'What the area covers.',
                    'maxLength'   => 5000,
                ),
                'standard'       => array(
                    'type'        => 'string',
                    'description' => 'The standard to maintain — what "good" looks like for this area.',
                    'maxLength'   => 1000,
                ),
                'owner_id'       => array(
                    'type'        => 'integer',
                    'description' => 'User ID responsible for the area. Defaults to the caller.',
                    'minimum'     => 1,
                ),
                'review_cadence' => array(
                    'type'        => 'string',
                    'description' => 'How often the area is reviewed (default: monthly).',
                    'enum'        => ParaDefinition::CADENCES,
                    'default'     => 'monthly',
                ),
                'dry_run'        => array(
                    'type'        => 'boolean',
                    'description' => 'Describe the area that would be created without creating it.',
                    'default'     => false,
                ),
            ),
            'required'             => array('title'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $title = trim($this->stringParam($arguments, 'title'));

        if ('' === $title) {
            return $this->errors->validationFailed(
                'Area title is required.',
                array('title' => array('This field is required.'))
            );
        }

        $ownerId = $this->intParam($arguments, 'owner_id', $this->userId($context));
        $cadence = ParaDefinition::cadence($this->stringParam($arguments, 'review_cadence', 'monthly'));

        $meta = array(
            ParaDefinition::META_STANDARD => trim($this->stringParam($arguments, 'standard')),
            ParaDefinition::META_OWNER    => $ownerId,
            ParaDefinition::META_CADENCE  => $cadence,
        );

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'create',
                null,
                array(
                    'title'          => $title,
                    'owner_id'       => $ownerId,
                    'review_cadence' => $cadence,
                    'bucket'         => 'areas',
                    'meta_keys'      => array_keys($meta),
                ),
                'Dry run: the area would be created and filed under Areas.'
            );
        }

        try {
            $item = $this->content->create(
                new CreateContentCommand(
                    title: $title,
                    type: ParaDefinition::AREA_TYPE,
                    authorId: $this->userId($context),
                    status: 'publish',
                    content: $this->stringParam($arguments, 'description'),
                    meta: $meta,
                    taxonomyInput: array(ParaDefinition::TAXONOMY => array(ParaDefinition::termFor('areas'))),
                )
            );
        } catch (AccessDeniedException $e) {
            return $this->errors->forbidden($e->getMessage());
        } catch (\Throwable $e) {
            return $this->errors->create('create_failed', $e->getMessage());
        }

        return $this->success(
            'Area created.',
            array('area_id' => $item->id, 'data' => ParaRow::area($item))
        );
    }
}
