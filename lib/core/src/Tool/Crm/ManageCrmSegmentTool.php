<?php

/**
 * Create, read and preview CRM segments.
 *
 * A segment is a saved rule, never a list of ids. Saving validates the closed
 * field/operator vocabulary, so a rule the evaluator cannot run is refused at
 * write time rather than discovered at send time.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Crm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\SegmentStoreInterface;
use Nvoos\Core\Domain\Crm\SegmentCondition;
use Nvoos\Core\Domain\Crm\SegmentGroup;
use Nvoos\Core\Domain\Crm\SegmentRule;
use Nvoos\Core\Tool\AbstractTool;

final class ManageCrmSegmentTool extends AbstractTool
{
    public const ACTIONS = array('list', 'get', 'save', 'delete', 'preview');
    public const MAX_NAME = 120;
    public const MAX_ID = 64;

    public function __construct(
        ErrorFactoryInterface $e,
        private readonly SegmentStoreInterface $segments,
    ) {
        parent::__construct($e);
    }

    public function getSlug(): string
    {
        return 'manage_crm_segment';
    }

    public function getName(): string
    {
        return 'Manage CRM Segment';
    }

    public function getDescription(): string
    {
        return 'Lists, reads, saves, deletes and previews CRM segments. A segment is an all/any rule over the CRM vocabulary (lifecycle stage, scores, tags, consent, source, recency); previews count and sample the matching contacts without sending.';
    }

    public function getRequiredCapability(): string
    {
        return 'edit_posts';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'action'     => array(
                    'type'        => 'string',
                    'description' => 'Operation to perform.',
                    'enum'        => self::ACTIONS,
                ),
                'id'         => array(
                    'type'        => 'string',
                    'description' => 'Segment id. Required for get, delete and preview.',
                    'maxLength'   => self::MAX_ID,
                ),
                'name'       => array(
                    'type'        => 'string',
                    'description' => 'Segment name. Required for save.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'description' => array(
                    'type'        => 'string',
                    'description' => 'Optional human description.',
                    'maxLength'   => 500,
                ),
                'match'      => array(
                    'type'        => 'string',
                    'description' => 'How groups combine. Default: all.',
                    'enum'        => array(SegmentGroup::MATCH_ALL, SegmentGroup::MATCH_ANY),
                    'default'     => SegmentGroup::MATCH_ALL,
                ),
                'groups'     => array(
                    'type'        => 'array',
                    'description' => 'Groups of conditions. Each group has match (all/any) and conditions.',
                    'maxItems'    => SegmentRule::MAX_GROUPS,
                    'items'       => array(
                        'type'       => 'object',
                        'properties' => array(
                            'match'      => array(
                                'type' => 'string',
                                'enum' => array(SegmentGroup::MATCH_ALL, SegmentGroup::MATCH_ANY),
                            ),
                            'conditions' => array(
                                'type'  => 'array',
                                'items' => $this->conditionSchema(),
                            ),
                        ),
                    ),
                ),
                'conditions' => array(
                    'type'        => 'array',
                    'description' => 'Convenience flat list; becomes one all-group when groups is omitted.',
                    'maxItems'    => SegmentRule::MAX_CONDITIONS,
                    'items'       => $this->conditionSchema(),
                ),
                'status'     => array(
                    'type'        => 'string',
                    'description' => 'Optional lifecycle label, e.g. active or archived.',
                    'maxLength'   => 32,
                ),
                'limit'      => array(
                    'type'        => 'integer',
                    'description' => 'Rows for list, sample size for preview. Default: 10 for preview, 50 for list.',
                    'minimum'     => 1,
                    'maximum'     => 200,
                ),
                'offset'     => array(
                    'type'        => 'integer',
                    'description' => 'Offset for list.',
                    'minimum'     => 0,
                    'maximum'     => 10000,
                    'default'     => 0,
                ),
                'max_scan'   => array(
                    'type'        => 'integer',
                    'description' => 'Preview scan bound. Default 2000.',
                    'minimum'     => 1,
                    'maximum'     => 5000,
                    'default'     => 2000,
                ),
                'dry_run'    => array(
                    'type'        => 'boolean',
                    'description' => 'Describe a save or delete without writing.',
                    'default'     => false,
                ),
            ),
            'required'             => array('action'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $action = strtolower(trim($this->stringParam($arguments, 'action', 'list')));

        if (! in_array($action, self::ACTIONS, true)) {
            return $this->errors->validationFailed(
                'Unknown action.',
                array('action' => array('Use one of: ' . implode(', ', self::ACTIONS) . '.'))
            );
        }

        $id = trim($this->stringParam($arguments, 'id'));

        if (in_array($action, array('get', 'delete', 'preview'), true) && '' === $id) {
            return $this->errors->validationFailed(
                'A segment id is required.',
                array('id' => array('Give the segment id.'))
            );
        }

        return match ($action) {
            'get'     => $this->get($id),
            'save'    => $this->save($arguments),
            'delete'  => $this->delete($id, $this->isDryRun($arguments)),
            'preview' => $this->preview($id, $arguments),
            default   => $this->listSegments($arguments),
        };
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function listSegments(array $arguments): mixed
    {
        $limit  = min(max($this->intParam($arguments, 'limit', 50), 1), 200);
        $offset = max(0, $this->intParam($arguments, 'offset', 0));
        $rows   = $this->segments->listSegments($limit, $offset);

        return $this->collection(
            sprintf('Found %d segment(s).', count($rows)),
            $rows,
            count($rows)
        );
    }

    private function get(string $id): mixed
    {
        $row = $this->segments->getSegment($id);

        if (null === $row) {
            return $this->errors->notFound('No segment with that id exists.');
        }

        return $this->success(sprintf('Segment "%s".', $id), array('segment' => $row));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function save(array $arguments): mixed
    {
        $name = trim($this->stringParam($arguments, 'name'));

        if ('' === $name) {
            return $this->errors->validationFailed(
                'A segment name is required.',
                array('name' => array('Give the segment a name.'))
            );
        }

        if (strlen($name) > self::MAX_NAME) {
            return $this->errors->validationFailed(
                sprintf('A segment name may be at most %d characters.', self::MAX_NAME),
                array('name' => array('Shorten the name.'))
            );
        }

        $match = strtolower(trim($this->stringParam($arguments, 'match', SegmentGroup::MATCH_ALL)));

        try {
            $rule = SegmentRule::fromArray($this->ruleInput($arguments, $match));
        } catch (InvalidArgumentException $exception) {
            return $this->errors->validationFailed(
                $exception->getMessage(),
                array('rule' => array($exception->getMessage()))
            );
        }

        if (array() === $rule->groups) {
            return $this->errors->validationFailed(
                'A segment needs at least one condition.',
                array('conditions' => array('Add a condition so the segment does not match everyone.'))
            );
        }

        $id = $this->segmentId(trim($this->stringParam($arguments, 'id')), $name);

        $row = array(
            'id'          => $id,
            'name'        => $name,
            'description' => trim($this->stringParam($arguments, 'description')),
            'rule'        => $rule->toArray(),
            'status'      => trim($this->stringParam($arguments, 'status', 'active')),
        );

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                null === $this->segments->getSegment($id) ? 'create' : 'update',
                null,
                $row,
                sprintf('Would save segment "%s".', $id)
            );
        }

        $stored = $this->segments->saveSegment($row);

        if (null === $stored) {
            return $this->errors->create('segment_rejected', 'The segment store refused the rule.');
        }

        return $this->success(sprintf('Saved segment "%s".', $id), array('segment' => $stored));
    }

    private function delete(string $id, bool $dryRun): mixed
    {
        if (null === $this->segments->getSegment($id)) {
            return $this->errors->notFound('No segment with that id exists.');
        }

        if ($dryRun) {
            return $this->dryRunPlan('delete', null, array('id' => $id), sprintf('Would delete segment "%s".', $id));
        }

        if (! $this->segments->deleteSegment($id)) {
            return $this->errors->create('segment_not_deleted', 'The segment could not be deleted.');
        }

        return $this->success(sprintf('Deleted segment "%s".', $id), array('id' => $id, 'deleted' => true));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function preview(string $id, array $arguments): mixed
    {
        $limit   = min(max($this->intParam($arguments, 'limit', 10), 1), 50);
        $maxScan = min(max($this->intParam($arguments, 'max_scan', 2000), 1), 5000);

        $snapshot = $this->segments->snapshotSegment($id, $limit, $maxScan);

        if (null === $snapshot) {
            return $this->errors->notFound('No segment with that id exists.');
        }

        $data = $snapshot->toArray();

        return $this->success(
            sprintf('Segment "%s" matches %d contact(s).', $id, $snapshot->count),
            $data
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function ruleInput(array $arguments, string $match): array
    {
        $input = array('match' => $match);
        $groups = $arguments['groups'] ?? null;

        if (is_array($groups) && array() !== $groups) {
            $input['groups'] = $groups;
        } elseif (isset($arguments['conditions']) && is_array($arguments['conditions'])) {
            $input['conditions'] = $arguments['conditions'];
        }

        return $input;
    }

    private function segmentId(string $requested, string $name): string
    {
        $id = '' !== $requested ? $requested : $name;
        $id = strtolower($id);
        $id = (string) preg_replace('/[^a-z0-9_-]+/', '-', $id);
        $id = trim($id, '-_');

        if ('' === $id) {
            $id = 'seg-' . substr(hash('sha256', $name), 0, 8);
        }

        return substr($id, 0, self::MAX_ID);
    }

    /**
     * @return array<string, mixed>
     */
    private function conditionSchema(): array
    {
        return array(
            'type'       => 'object',
            'properties' => array(
                'field'    => array(
                    'type' => 'string',
                    'enum' => SegmentCondition::FIELDS,
                ),
                'operator' => array(
                    'type' => 'string',
                    'enum' => SegmentCondition::OPERATORS,
                ),
                'value'    => array(
                    'description' => 'Scalar, list, or two-item range for between.',
                ),
            ),
            'required'   => array('field', 'operator'),
        );
    }
}
