<?php

/**
 * The unified contact timeline tool.
 *
 * One call returns every source the host enabled — activities, messages,
 * channel threads, sequence events, stage history, consent events and campaign
 * sends — merged newest first. The tool is read-only and host-neutral; the
 * sources are injected by the host.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Crm;

use Nvoos\Core\Application\Crm\ContactTimeline;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Crm\TimelineEntry;
use Nvoos\Core\Tool\AbstractTool;

final class GetContactTimelineTool extends AbstractTool
{
    public function __construct(
        ErrorFactoryInterface $e,
        private readonly ContactTimeline $timeline,
    ) {
        parent::__construct($e);
    }

    public function getSlug(): string
    {
        return 'get_contact_timeline';
    }

    public function getName(): string
    {
        return 'Get Contact Timeline';
    }

    public function getDescription(): string
    {
        return 'Returns one merged, chronological timeline for a CRM contact across activities, messages, channel threads, sequence events, stage changes, consent events and campaign sends. Newest first, with a cursor for the next page.';
    }

    public function getRequiredCapability(): string
    {
        return 'read';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'contact_id' => array(
                    'type'        => 'integer',
                    'description' => 'CRM contact ID. Required.',
                    'minimum'     => 1,
                    'maximum'     => 9007199254740991,
                ),
                'types'      => array(
                    'type'        => 'array',
                    'description' => 'Filter by timeline type. Omit for all.',
                    'items'       => array(
                        'type' => 'string',
                        'enum' => TimelineEntry::TYPES,
                    ),
                    'maxItems'    => count(TimelineEntry::TYPES),
                ),
                'channels'   => array(
                    'type'        => 'array',
                    'description' => 'Filter by channel (email, sms, whatsapp, …). Omit for all.',
                    'items'       => array('type' => 'string'),
                    'maxItems'    => 20,
                ),
                'direction'  => array(
                    'type'        => 'string',
                    'description' => 'Filter by direction. Default: all.',
                    'enum'        => array_merge(TimelineEntry::DIRECTIONS, array('all')),
                    'default'     => 'all',
                ),
                'date_from'  => array(
                    'type'        => 'string',
                    'description' => 'Inclusive start date (YYYY-MM-DD).',
                ),
                'date_to'    => array(
                    'type'        => 'string',
                    'description' => 'Inclusive end date (YYYY-MM-DD).',
                ),
                'cursor'     => array(
                    'type'        => 'string',
                    'description' => 'Opaque cursor from a previous page.',
                ),
                'limit'      => array(
                    'type'        => 'integer',
                    'description' => 'Maximum entries to return. Default: 50, max: 100.',
                    'default'     => ContactTimeline::DEFAULT_LIMIT,
                    'minimum'     => 1,
                    'maximum'     => ContactTimeline::MAX_LIMIT,
                ),
            ),
            'required'             => array('contact_id'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'read');

        $contactId = $this->intParam($arguments, 'contact_id');

        if ($contactId <= 0) {
            return $this->errors->validationFailed(
                'A valid contact_id is required.',
                array('contact_id' => array('Give the contact to build a timeline for.'))
            );
        }

        $direction = $this->stringParam($arguments, 'direction', 'all');
        $dateFrom  = trim($this->stringParam($arguments, 'date_from'));
        $dateTo    = trim($this->stringParam($arguments, 'date_to'));

        foreach (array('date_from' => $dateFrom, 'date_to' => $dateTo) as $field => $value) {
            if ('' !== $value && ! $this->isIsoDate($value)) {
                return $this->errors->validationFailed(
                    $field . ' must be a date in YYYY-MM-DD format.',
                    array($field => array('Use YYYY-MM-DD.'))
                );
            }
        }

        $limit = min(max($this->intParam($arguments, 'limit', ContactTimeline::DEFAULT_LIMIT), 1), ContactTimeline::MAX_LIMIT);

        try {
            $page = $this->timeline->get(
                $contactId,
                array(
                    'types'     => $this->listParam($arguments, 'types'),
                    'channels'  => $this->listParam($arguments, 'channels'),
                    'direction' => $direction,
                    'date_from' => $dateFrom,
                    'date_to'   => $dateTo,
                    'cursor'    => $this->stringParam($arguments, 'cursor'),
                    'limit'     => $limit,
                )
            );
        } catch (\Throwable $e) {
            return $this->errors->create('get_contact_timeline_failed', $e->getMessage());
        }

        return $this->success(
            sprintf('Found %d timeline entries for contact #%d.', count($page->entries), $contactId),
            array_merge(
                array('contact_id' => $contactId),
                $page->toArray()
            )
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @return list<string>
     */
    private function listParam(array $arguments, string $key): array
    {
        $value = $arguments[$key] ?? array();

        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value)) {
            return array();
        }

        $list = array();

        foreach ($value as $item) {
            if (is_scalar($item)) {
                $clean = strtolower(trim((string) $item));

                if ('' !== $clean) {
                    $list[] = $clean;
                }
            }
        }

        return array_values(array_unique($list));
    }
}
