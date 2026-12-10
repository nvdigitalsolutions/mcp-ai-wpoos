<?php

/**
 * List and edit typed associations between CRM records.
 *
 * The service owns idempotency and cardinality; this tool owns the wire shape
 * and turns a refused edge into a typed validation error instead of a fatal.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Crm;

use InvalidArgumentException;
use Nvoos\Core\Application\Crm\AssociationService;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Crm\AssociationType;
use Nvoos\Core\Tool\AbstractTool;

final class ManageCrmAssociationTool extends AbstractTool
{
    public const ACTIONS = array('types', 'list', 'link', 'unlink');

    public function __construct(
        ErrorFactoryInterface $e,
        private readonly AssociationService $associations,
    ) {
        parent::__construct($e);
    }

    public function getSlug(): string
    {
        return 'manage_crm_association';
    }

    public function getName(): string
    {
        return 'Manage CRM Association';
    }

    public function getDescription(): string
    {
        return 'Lists the registered typed associations, lists a record\'s edges, and links or unlinks two CRM records. The relation vocabulary is code-owned and cardinality is enforced, so a one-to-one or many-to-one edge cannot be duplicated.';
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
                'action'    => array(
                    'type'        => 'string',
                    'description' => 'Operation to perform.',
                    'enum'        => self::ACTIONS,
                    'default'     => 'list',
                ),
                'type'      => array(
                    'type'        => 'string',
                    'description' => 'Record type for list, e.g. contact.',
                ),
                'id'        => array(
                    'type'        => 'integer',
                    'description' => 'Record id for list.',
                    'minimum'     => 1,
                ),
                'relation'  => array(
                    'type'        => 'string',
                    'description' => 'Optional relation filter for list.',
                ),
                'from_type' => array(
                    'type'        => 'string',
                    'description' => 'Source record type for link/unlink.',
                ),
                'from_id'   => array(
                    'type'        => 'integer',
                    'description' => 'Source record id for link/unlink.',
                    'minimum'     => 1,
                ),
                'to_type'   => array(
                    'type'        => 'string',
                    'description' => 'Target record type for link/unlink.',
                ),
                'to_id'     => array(
                    'type'        => 'integer',
                    'description' => 'Target record id for link/unlink.',
                    'minimum'     => 1,
                ),
                'meta'      => array(
                    'type'                 => 'object',
                    'description' => 'Optional scalar metadata, at most ' . AssociationType::MAX_META_KEYS . ' keys.',
                ),
                'dry_run'   => array(
                    'type'        => 'boolean',
                    'description' => 'Describe a link or unlink without writing.',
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

        return match ($action) {
            'types'  => $this->types(),
            'link'   => $this->link($arguments),
            'unlink' => $this->unlink($arguments),
            default  => $this->listEdges($arguments),
        };
    }

    private function types(): mixed
    {
        $types = array_map(
            static fn (AssociationType $type): array => $type->toArray(),
            $this->associations->types()
        );

        return $this->collection(sprintf('%d association type(s).', count($types)), $types, count($types));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function listEdges(array $arguments): mixed
    {
        $type = trim($this->stringParam($arguments, 'type'));
        $id   = $this->intParam($arguments, 'id', 0);

        if ('' === $type || $id <= 0) {
            return $this->errors->validationFailed(
                'A record type and id are required.',
                array(
                    'type' => array('Give the record type.'),
                    'id'   => array('Give the record id.'),
                )
            );
        }

        try {
            $edges = $this->associations->edges($type, $id, $this->stringParam($arguments, 'relation'));
        } catch (InvalidArgumentException $exception) {
            return $this->errors->validationFailed($exception->getMessage(), array('association' => array($exception->getMessage())));
        }

        return $this->collection(sprintf('%d association(s).', count($edges)), $edges, count($edges));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function link(array $arguments): mixed
    {
        $input = $this->edgeInput($arguments);
        $meta  = $this->objectParam($arguments, 'meta');

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'update',
                null,
                array_merge($input, array('meta' => $meta)),
                'Would link the two records.'
            );
        }

        try {
            $edge = $this->associations->link(
                $input['from_type'],
                $input['from_id'],
                $input['to_type'],
                $input['to_id'],
                $input['relation'],
                $meta
            );
        } catch (InvalidArgumentException $exception) {
            return $this->errors->validationFailed($exception->getMessage(), array('association' => array($exception->getMessage())));
        }

        return $this->success('Linked the records.', array('association' => $edge));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function unlink(array $arguments): mixed
    {
        $input = $this->edgeInput($arguments);

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan('delete', null, $input, 'Would unlink the two records.');
        }

        try {
            $deleted = $this->associations->unlink(
                $input['from_type'],
                $input['from_id'],
                $input['to_type'],
                $input['to_id'],
                $input['relation']
            );
        } catch (InvalidArgumentException $exception) {
            return $this->errors->validationFailed($exception->getMessage(), array('association' => array($exception->getMessage())));
        }

        return $this->success(
            $deleted ? 'Unlinked the records.' : 'No matching association existed.',
            array('deleted' => $deleted)
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{from_type: string, from_id: int, to_type: string, to_id: int, relation: string}
     */
    private function edgeInput(array $arguments): array
    {
        return array(
            'from_type' => strtolower(trim($this->stringParam($arguments, 'from_type'))),
            'from_id'   => $this->intParam($arguments, 'from_id', 0),
            'to_type'   => strtolower(trim($this->stringParam($arguments, 'to_type'))),
            'to_id'     => $this->intParam($arguments, 'to_id', 0),
            'relation'  => strtolower(trim($this->stringParam($arguments, 'relation'))),
        );
    }
}
