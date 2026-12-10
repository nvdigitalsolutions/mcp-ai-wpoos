<?php

/**
 * Create, read and move CRM campaigns.
 *
 * A campaign is a one-off send to a frozen audience, not a sequence. This tool
 * owns records and lifecycle transitions; delivery belongs to the host, and
 * every legal move is decided by `CampaignStateMachine` so a completed
 * campaign cannot be restarted by a caller.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Crm;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\CampaignStoreInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Crm\Campaign;
use Nvoos\Core\Domain\Crm\CampaignStateMachine;
use Nvoos\Core\Tool\AbstractTool;

final class ManageCrmCampaignTool extends AbstractTool
{
    public const ACTIONS = array('list', 'get', 'save', 'delete', 'transition');
    public const MAX_NAME = 160;
    public const MAX_ID = 64;

    public function __construct(
        ErrorFactoryInterface $e,
        private readonly CampaignStoreInterface $campaigns,
    ) {
        parent::__construct($e);
    }

    public function getSlug(): string
    {
        return 'manage_crm_campaign';
    }

    public function getName(): string
    {
        return 'Manage CRM Campaign';
    }

    public function getDescription(): string
    {
        return 'Lists, reads, saves, deletes and moves CRM campaigns through their lifecycle (draft, scheduled, running, paused, completed, cancelled). A campaign is a one-off send to a frozen audience; illegal transitions are refused.';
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
                'action'       => array(
                    'type'        => 'string',
                    'description' => 'Operation to perform.',
                    'enum'        => self::ACTIONS,
                ),
                'id'           => array(
                    'type'        => 'string',
                    'description' => 'Campaign id. Required for get, delete and transition.',
                    'maxLength'   => self::MAX_ID,
                ),
                'name'         => array(
                    'type'        => 'string',
                    'description' => 'Campaign name. Required for save.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'segment_id'   => array(
                    'type'        => 'string',
                    'description' => 'Segment that defines the audience.',
                    'maxLength'   => self::MAX_ID,
                ),
                'channels'     => array(
                    'type'        => 'array',
                    'description' => 'Channels to send on.',
                    'items'       => array(
                        'type' => 'string',
                        'enum' => Campaign::CHANNELS,
                    ),
                    'minItems'    => 1,
                    'maxItems'    => count(Campaign::CHANNELS),
                ),
                'subject'      => array(
                    'type'        => 'string',
                    'description' => 'Optional subject used by email campaigns.',
                    'maxLength'   => 200,
                ),
                'body'         => array(
                    'type'        => 'string',
                    'description' => 'Optional message body or template reference.',
                    'maxLength'   => 20000,
                ),
                'scheduled_at' => array(
                    'type'        => 'string',
                    'description' => 'Optional ISO 8601 send time.',
                ),
                'to'           => array(
                    'type'        => 'string',
                    'description' => 'Target state for transition.',
                    'enum'        => CampaignStateMachine::STATES,
                ),
                'limit'        => array(
                    'type'        => 'integer',
                    'description' => 'Rows for list. Default: 50.',
                    'minimum'     => 1,
                    'maximum'     => 200,
                    'default'     => 50,
                ),
                'offset'       => array(
                    'type'        => 'integer',
                    'description' => 'Offset for list.',
                    'minimum'     => 0,
                    'maximum'     => 10000,
                    'default'     => 0,
                ),
                'dry_run'      => array(
                    'type'        => 'boolean',
                    'description' => 'Describe a save, delete or transition without writing.',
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

        if (in_array($action, array('get', 'delete', 'transition'), true) && '' === $id) {
            return $this->errors->validationFailed(
                'A campaign id is required.',
                array('id' => array('Give the campaign id.'))
            );
        }

        return match ($action) {
            'get'        => $this->get($id),
            'save'       => $this->save($arguments),
            'delete'     => $this->delete($id, $this->isDryRun($arguments)),
            'transition' => $this->transition($id, $arguments),
            default      => $this->listCampaigns($arguments),
        };
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function listCampaigns(array $arguments): mixed
    {
        $limit  = min(max($this->intParam($arguments, 'limit', 50), 1), 200);
        $offset = max(0, $this->intParam($arguments, 'offset', 0));
        $rows   = $this->campaigns->listCampaigns($limit, $offset);

        return $this->collection(
            sprintf('Found %d campaign(s).', count($rows)),
            $rows,
            count($rows)
        );
    }

    private function get(string $id): mixed
    {
        $row = $this->campaigns->getCampaign($id);

        if (null === $row) {
            return $this->errors->notFound('No campaign with that id exists.');
        }

        return $this->success(sprintf('Campaign "%s".', $id), array('campaign' => $row));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function save(array $arguments): mixed
    {
        $name = trim($this->stringParam($arguments, 'name'));

        if ('' === $name) {
            return $this->errors->validationFailed(
                'A campaign name is required.',
                array('name' => array('Give the campaign a name.'))
            );
        }

        if (strlen($name) > self::MAX_NAME) {
            return $this->errors->validationFailed(
                sprintf('A campaign name may be at most %d characters.', self::MAX_NAME),
                array('name' => array('Shorten the name.'))
            );
        }

        $channels = $this->channels($arguments);

        if (null === $channels) {
            return $this->errors->validationFailed(
                'At least one known channel is required.',
                array('channels' => array('Use one or more of: ' . implode(', ', Campaign::CHANNELS) . '.'))
            );
        }

        $scheduledAt = $this->scheduledAt($arguments);

        if (false === $scheduledAt) {
            return $this->errors->validationFailed(
                'scheduled_at must be an ISO 8601 date/time.',
                array('scheduled_at' => array('Use ISO 8601, e.g. 2026-03-01T09:00:00Z.'))
            );
        }

        $id = $this->campaignId(trim($this->stringParam($arguments, 'id')), $name);

        $row = array(
            'id'           => $id,
            'name'         => $name,
            'segment_id'   => trim($this->stringParam($arguments, 'segment_id')),
            'channels'     => $channels,
            'subject'      => trim($this->stringParam($arguments, 'subject')),
            'body'         => trim($this->stringParam($arguments, 'body')),
            'scheduled_at' => null !== $scheduledAt
                ? $scheduledAt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' )
                : null,
        );

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                null === $this->campaigns->getCampaign($id) ? 'create' : 'update',
                null,
                $row,
                sprintf('Would save campaign "%s".', $id)
            );
        }

        $stored = $this->campaigns->saveCampaign($row);

        if (null === $stored) {
            return $this->errors->create('campaign_rejected', 'The campaign store refused the record.');
        }

        return $this->success(sprintf('Saved campaign "%s".', $id), array('campaign' => $stored));
    }

    private function delete(string $id, bool $dryRun): mixed
    {
        if (null === $this->campaigns->getCampaign($id)) {
            return $this->errors->notFound('No campaign with that id exists.');
        }

        if ($dryRun) {
            return $this->dryRunPlan('delete', null, array('id' => $id), sprintf('Would delete campaign "%s".', $id));
        }

        if (! $this->campaigns->deleteCampaign($id)) {
            return $this->errors->create('campaign_not_deleted', 'The campaign could not be deleted.');
        }

        return $this->success(sprintf('Deleted campaign "%s".', $id), array('id' => $id, 'deleted' => true));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function transition(string $id, array $arguments): mixed
    {
        $to = strtolower(trim($this->stringParam($arguments, 'to')));

        if (! in_array($to, CampaignStateMachine::STATES, true)) {
            return $this->errors->validationFailed(
                'A valid target state is required.',
                array('to' => array('Use one of: ' . implode(', ', CampaignStateMachine::STATES) . '.'))
            );
        }

        $current = $this->campaigns->getCampaign($id);

        if (null === $current) {
            return $this->errors->notFound('No campaign with that id exists.');
        }

        if ($this->isDryRun($arguments)) {
            $machine = new CampaignStateMachine();

            return $machine->canTransition((string) ($current['status'] ?? ''), $to)
                ? $this->dryRunPlan(
                    'update',
                    null,
                    array('id' => $id, 'from' => $current['status'] ?? '', 'to' => $to),
                    sprintf('Would move campaign "%s" to %s.', $id, $to)
                )
                : $this->errors->validationFailed(
                    sprintf('A campaign cannot move from %s to %s.', (string) ($current['status'] ?? ''), $to),
                    array('to' => array('That transition is not legal.'))
                );
        }

        try {
            $row = $this->campaigns->transitionCampaign($id, $to);
        } catch (InvalidArgumentException $exception) {
            return $this->errors->validationFailed(
                $exception->getMessage(),
                array('to' => array($exception->getMessage()))
            );
        }

        if (null === $row) {
            return $this->errors->notFound('No campaign with that id exists.');
        }

        return $this->success(sprintf('Campaign "%s" is now %s.', $id, $to), array('campaign' => $row));
    }

    /**
     * @param array<string, mixed> $arguments
     * @return list<string>|null Null when no known channel was supplied.
     */
    private function channels(array $arguments): ?array
    {
        $raw = $arguments['channels'] ?? array();

        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        if (! is_array($raw)) {
            return null;
        }

        $channels = array();

        foreach ($raw as $channel) {
            if (! is_scalar($channel)) {
                continue;
            }

            $slug = strtolower(trim((string) $channel));

            if (in_array($slug, Campaign::CHANNELS, true)) {
                $channels[$slug] = true;
            }
        }

        return array() === $channels ? null : array_keys($channels);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return DateTimeImmutable|false|null Null when omitted, false when invalid.
     */
    private function scheduledAt(array $arguments): DateTimeImmutable|false|null
    {
        $value = trim($this->stringParam($arguments, 'scheduled_at'));

        if ('' === $value) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return false;
        }
    }

    private function campaignId(string $requested, string $name): string
    {
        $id = '' !== $requested ? $requested : $name;
        $id = strtolower($id);
        $id = (string) preg_replace('/[^a-z0-9_-]+/', '-', $id);
        $id = trim($id, '-_');

        if ('' === $id) {
            $id = 'cmp-' . substr(hash('sha256', $name), 0, 8);
        }

        return substr($id, 0, self::MAX_ID);
    }
}
