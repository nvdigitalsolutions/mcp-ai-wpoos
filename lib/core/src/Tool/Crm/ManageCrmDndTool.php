<?php

/**
 * Read and set a contact's do-not-disturb state.
 *
 * The tool is the audited writer: `set` blocks with a reason from the shared
 * pack, `clear` writes a clear record (so history survives) and `get` reports
 * `clear` when no record exists. An unreadable stored row is reported as
 * `unknown`. It never deletes silently.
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
use Nvoos\Core\Domain\Contract\DndStoreInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Crm\DndState;
use Nvoos\Core\Tool\AbstractTool;

final class ManageCrmDndTool extends AbstractTool
{
    public const ACTIONS = array('get', 'set', 'clear');
    public const MAX_NOTE = DndState::MAX_NOTE;

    public function __construct(
        ErrorFactoryInterface $e,
        private readonly DndStoreInterface $dnd,
    ) {
        parent::__construct($e);
    }

    public function getSlug(): string
    {
        return 'manage_crm_dnd';
    }

    public function getName(): string
    {
        return 'Manage CRM Do Not Disturb';
    }

    public function getDescription(): string
    {
        return 'Reads, sets and clears a contact\'s do-not-disturb state. A block has a scope (global or named channels), a direction (outbound, inbound or both) and a reason from the shared pack; a stored state that cannot be read is reported as unknown, never as clearance, while a contact with no record is clear.';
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
                'action'      => array(
                    'type'        => 'string',
                    'description' => 'Operation to perform.',
                    'enum'        => self::ACTIONS,
                    'default'     => 'get',
                ),
                'contact_id'  => array(
                    'type'        => 'integer',
                    'description' => 'CRM contact or lead id.',
                    'minimum'     => 1,
                ),
                'scope'       => array(
                    'type'        => 'string',
                    'description' => 'Whether the block covers every channel or the named ones.',
                    'enum'        => array(DndState::SCOPE_GLOBAL, DndState::SCOPE_CHANNEL),
                    'default'     => DndState::SCOPE_GLOBAL,
                ),
                'direction'   => array(
                    'type'        => 'string',
                    'description' => 'Which direction the block covers.',
                    'enum'        => array(DndState::DIRECTION_OUTBOUND, DndState::DIRECTION_INBOUND, DndState::DIRECTION_BOTH),
                    'default'     => DndState::DIRECTION_BOTH,
                ),
                'channels'    => array(
                    'type'        => 'array',
                    'description' => 'Channels covered when scope is channel.',
                    'maxItems'    => DndState::MAX_CHANNELS,
                    'items'       => array( 'type' => 'string' ),
                ),
                'reason_code' => array(
                    'type'        => 'string',
                    'description' => 'Why the contact is blocked. Required for set.',
                    'enum'        => DndState::REASON_CODES,
                ),
                'note'        => array(
                    'type'        => 'string',
                    'description' => 'Optional operator note.',
                    'maxLength'   => self::MAX_NOTE,
                ),
                'dry_run'     => array(
                    'type'        => 'boolean',
                    'description' => 'Describe a set or clear without writing.',
                    'default'     => false,
                ),
            ),
            'required'             => array('contact_id'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $contactId = $this->intParam($arguments, 'contact_id', 0);

        if ($contactId <= 0) {
            return $this->errors->validationFailed(
                'A contact id is required.',
                array('contact_id' => array('Give the contact or lead id.'))
            );
        }

        $action = strtolower(trim($this->stringParam($arguments, 'action', 'get')));

        if (! in_array($action, self::ACTIONS, true)) {
            return $this->errors->validationFailed(
                'Unknown action.',
                array('action' => array('Use one of: ' . implode(', ', self::ACTIONS) . '.'))
            );
        }

        return match ($action) {
            'set'   => $this->set($contactId, $arguments, $context),
            'clear' => $this->clear($contactId, $arguments, $context),
            default => $this->get($contactId),
        };
    }

    private function get(int $contactId): mixed
    {
        $stored = $this->dnd->get($contactId);
        $state  = $stored ?? DndState::unrecorded();

        $payload = $this->payload($contactId, $state, null, false);
        $payload['record_exists'] = null !== $stored;

        return $this->success(
            null === $stored
                ? 'No do-not-disturb record exists; the contact is clear.'
                : sprintf('Do-not-disturb state is %s.', $state->status),
            $payload
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     */
    private function set(int $contactId, array $arguments, array $context): mixed
    {
        $reasonCode = strtolower(trim($this->stringParam($arguments, 'reason_code')));

        if (! in_array($reasonCode, DndState::REASON_CODES, true)) {
            return $this->errors->validationFailed(
                'A reason code from the shared pack is required.',
                array('reason_code' => array('Use one of: ' . implode(', ', DndState::REASON_CODES) . '.'))
            );
        }

        try {
            $state = DndState::blocked(
                $this->stringParam($arguments, 'scope', DndState::SCOPE_GLOBAL),
                $this->stringParam($arguments, 'direction', DndState::DIRECTION_BOTH),
                $this->stringListParam($arguments, 'channels'),
                $reasonCode,
                $this->stringParam($arguments, 'note'),
                (int) ( $context['user_id'] ?? 0 )
            );
        } catch (InvalidArgumentException $exception) {
            return $this->errors->validationFailed(
                $exception->getMessage(),
                array('dnd' => array($exception->getMessage()))
            );
        }

        $previous = $this->dnd->get($contactId);

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'update',
                $contactId,
                $state->toArray(),
                'Would block the contact.'
            );
        }

        $stored = $this->dnd->save($contactId, $state);

        return $this->success(
            'The contact is now blocked.',
            $this->payload($contactId, $stored, $previous, true)
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     */
    private function clear(int $contactId, array $arguments, array $context): mixed
    {
        $previous = $this->dnd->get($contactId);

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'update',
                $contactId,
                array('status' => DndState::STATUS_CLEAR),
                'Would clear the do-not-disturb state.'
            );
        }

        $stored = $this->dnd->save($contactId, DndState::clear((int) ( $context['user_id'] ?? 0 )));

        return $this->success(
            'The do-not-disturb state is clear.',
            $this->payload($contactId, $stored, $previous, true)
        );
    }

    /**
     * @param DndState|null $previous Previous state, when there was one.
     * @return array<string, mixed>
     */
    private function payload(int $contactId, DndState $state, ?DndState $previous, bool $changed): array
    {
        return array(
            'contact_id' => $contactId,
            'dnd'        => $state->toArray(),
            'previous'   => null === $previous ? null : $previous->toArray(),
            'changed'    => $changed,
        );
    }
}
