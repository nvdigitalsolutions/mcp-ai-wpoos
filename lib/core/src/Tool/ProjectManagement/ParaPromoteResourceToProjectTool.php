<?php

/**
 * Promote a PARA Resource into a Project.
 *
 * Port of `WP_MCP_AI_Tool_PARA_Promote_Resource_To_Project` (Proposal 164
 * §164.190). The source must already sit in the Resources bucket — promoting
 * something unfiled would silently reclassify it — and the new project records
 * `_para_source_resource_id` so the derivation survives.
 *
 * The resource itself is left in place: the method's rule is to keep the
 * reference material and create the deadline-driven work beside it.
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

final class ParaPromoteResourceToProjectTool extends ParaTool
{
    public function getSlug(): string
    {
        return 'para_promote_resource_to_project';
    }

    public function getName(): string
    {
        return 'PARA: Promote Resource To Project';
    }

    public function getDescription(): string
    {
        return 'Creates a project from a post already classified as a PARA Resource, copying its description and recording the source resource id. The resource is kept.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'resource_post_id' => array(
                    'type'        => 'integer',
                    'description' => 'ID of the post classified as a Resource.',
                    'minimum'     => 1,
                ),
                'project_title'    => array(
                    'type'        => 'string',
                    'description' => 'Title for the new project. Defaults to "Project: {resource title}".',
                    'maxLength'   => 200,
                ),
                'project_status'   => array(
                    'type'        => 'string',
                    'description' => 'Initial project status (default: planning).',
                    'enum'        => array('planning', 'active'),
                    'default'     => 'planning',
                ),
                'end_date'         => array(
                    'type'        => 'string',
                    'description' => 'Optional project end date in YYYY-MM-DD format.',
                    'pattern'     => '^\d{4}-\d{2}-\d{2}$',
                ),
                'dry_run'          => array(
                    'type'        => 'boolean',
                    'description' => 'Describe the project that would be created without creating it.',
                    'default'     => false,
                ),
            ),
            'required'             => array('resource_post_id'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $resourceId = $this->intParam($arguments, 'resource_post_id');
        $resource   = $this->item($resourceId);

        if (null === $resource) {
            return $this->errors->notFound('Resource post not found.');
        }

        if ('resources' !== ParaDefinition::bucketOf($resource)) {
            return $this->errors->create(
                'not_resource',
                'Source post is not classified as a Resource.',
                array('status' => 422)
            );
        }

        $title = trim($this->stringParam($arguments, 'project_title'));

        if ('' === $title) {
            $title = sprintf('Project: %s', $resource->title);
        }

        $status = strtolower(trim($this->stringParam($arguments, 'project_status', 'planning')));

        if (! in_array($status, array('planning', 'active'), true)) {
            $status = 'planning';
        }

        $endDate = trim($this->stringParam($arguments, 'end_date'));

        if ('' !== $endDate && ! $this->isDate($endDate)) {
            return $this->errors->validationFailed(
                'The end_date must be a real calendar date in YYYY-MM-DD format.',
                array('end_date' => array('Use a date such as 2026-01-31.'))
            );
        }

        $meta = array(
            ParaDefinition::META_PROJECT_STATUS   => $status,
            ParaDefinition::META_SOURCE_RESOURCE  => $resourceId,
        );

        if ('' !== $endDate) {
            $meta[ ParaDefinition::META_PROJECT_END_DATE ] = $endDate;
        }

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'create',
                null,
                array(
                    'title'       => $title,
                    'status'      => $status,
                    'end_date'    => $endDate,
                    'resource_id' => $resourceId,
                    'bucket'      => 'projects',
                ),
                'Dry run: a project would be created from the resource and filed under Projects.'
            );
        }

        try {
            $project = $this->content->create(
                new CreateContentCommand(
                    title: $title,
                    type: ParaDefinition::PROJECT_TYPE,
                    authorId: $this->userId($context),
                    status: 'publish',
                    content: $resource->content,
                    meta: $meta,
                    taxonomyInput: array(ParaDefinition::TAXONOMY => array(ParaDefinition::termFor('projects'))),
                )
            );
        } catch (AccessDeniedException $e) {
            return $this->errors->forbidden($e->getMessage());
        } catch (\Throwable $e) {
            return $this->errors->create('create_failed', $e->getMessage());
        }

        return $this->success(
            'Resource promoted to project.',
            array('project_id' => $project->id, 'resource_id' => $resourceId)
        );
    }
}
