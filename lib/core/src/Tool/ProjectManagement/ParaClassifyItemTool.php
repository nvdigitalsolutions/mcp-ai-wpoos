<?php

/**
 * Classify an item into a PARA bucket.
 *
 * Port of `WP_MCP_AI_Tool_PARA_Classify_Item` (Proposal 164 §164.190). Moves a
 * project, task, event, area or document record to one of the four locked
 * roots. `taxonomyInput` is a complete set, so the assignment replaces the old
 * bucket rather than adding a second one.
 *
 * `term_id` is accepted for parity: the reference lets a caller name a
 * sub-bucket by id. This runtime has no term-parent API, so a term that is not
 * one of the four roots is still assignable — it is stored as given and
 * `bucket` comes back empty, because it belongs to no root the port can see.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\ProjectManagement;

use Nvoos\Core\Domain\Entity\UpdateContentCommand;
use Nvoos\Core\Domain\Error\AccessDeniedException;

final class ParaClassifyItemTool extends ParaTool
{
    public function getSlug(): string
    {
        return 'para_classify_item';
    }

    public function getName(): string
    {
        return 'PARA: Classify Item';
    }

    public function getDescription(): string
    {
        return 'Classifies a post, project, task, event, area or document record into a PARA bucket: projects, areas, resources or archives.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'post_id' => array(
                    'type'        => 'integer',
                    'description' => 'ID of the item to classify.',
                    'minimum'     => 1,
                ),
                'bucket'  => array(
                    'type'        => 'string',
                    'description' => 'PARA root bucket slug.',
                    'enum'        => array_keys(ParaDefinition::BUCKETS),
                ),
                'term_id' => array(
                    'type'        => 'integer',
                    'description' => 'Alternative to bucket: the id of a PARA term.',
                    'minimum'     => 1,
                ),
                'reason'  => array(
                    'type'        => 'string',
                    'description' => 'Optional reason, echoed in the reply (not persisted).',
                    'maxLength'   => 500,
                ),
                'dry_run' => array(
                    'type'        => 'boolean',
                    'description' => 'Describe the classification without applying it.',
                    'default'     => false,
                ),
            ),
            'required'             => array('post_id'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $postId = $this->intParam($arguments, 'post_id');

        if ($postId <= 0) {
            return $this->errors->validationFailed(
                'A valid post_id is required.',
                array('post_id' => array('Provide the item ID.'))
            );
        }

        $item = $this->item($postId);

        if (null === $item) {
            return $this->errors->notFound('Item not found.');
        }

        $bucket   = $this->bucketArgument($arguments);
        $termName = '' === $bucket ? '' : ParaDefinition::termFor($bucket);

        if ('' === $termName) {
            $termId = $this->intParam($arguments, 'term_id');

            if ($termId > 0) {
                $termName = $this->termName($termId);

                if ('' === $termName) {
                    return $this->errors->create(
                        'invalid_term',
                        'The term is not a term in the PARA taxonomy.',
                        array('status' => 422)
                    );
                }
            }
        }

        if ('' === $termName) {
            return $this->errors->validationFailed(
                'Either bucket or term_id is required.',
                array(
                    'bucket'  => array('Name one of the four PARA roots.'),
                    'term_id' => array('Or name a PARA term id.'),
                )
            );
        }

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'update',
                $postId,
                array(
                    'post_id'  => $postId,
                    'previous' => ParaDefinition::bucketOf($item),
                    'bucket'   => $bucket,
                    'term'     => $termName,
                ),
                sprintf('Dry run: the item would be filed under "%s".', $termName)
            );
        }

        try {
            $updated = $this->content->update(
                $postId,
                new UpdateContentCommand(
                    userId: $this->userId($context),
                    taxonomyInput: array(ParaDefinition::TAXONOMY => array($termName)),
                )
            );
        } catch (AccessDeniedException $e) {
            return $this->errors->forbidden($e->getMessage());
        } catch (\Throwable $e) {
            return $this->errors->create('update_failed', $e->getMessage());
        }

        $assigned = ParaDefinition::bucketOf($updated);
        $reason   = trim($this->stringParam($arguments, 'reason'));

        return $this->success(
            '' === $reason ? 'Item classified.' : 'Item classified: ' . $reason,
            array(
                'post_id' => $postId,
                'bucket'  => '' !== $assigned ? $assigned : $bucket,
                'term'    => $termName,
            )
        );
    }

    /**
     * Resolve a PARA term id to its name through the vocabulary.
     */
    private function termName(int $termId): string
    {
        try {
            $terms = $this->content->listTaxonomyTerms(ParaDefinition::TAXONOMY, 200);
        } catch (\Throwable $e) {
            return '';
        }

        foreach ($terms as $term) {
            if ((int) ( $term['id'] ?? 0 ) === $termId) {
                return (string) ( $term['name'] ?? '' );
            }
        }

        return '';
    }
}
