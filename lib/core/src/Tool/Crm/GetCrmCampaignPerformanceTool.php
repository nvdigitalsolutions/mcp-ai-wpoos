<?php

/**
 * Read a campaign's delivery counters and audience snapshot.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Crm;

use Nvoos\Core\Domain\Contract\CampaignStoreInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Tool\AbstractTool;

final class GetCrmCampaignPerformanceTool extends AbstractTool
{
    public function __construct(
        ErrorFactoryInterface $e,
        private readonly CampaignStoreInterface $campaigns,
    ) {
        parent::__construct($e);
    }

    public function getSlug(): string
    {
        return 'get_crm_campaign_performance';
    }

    public function getName(): string
    {
        return 'Get CRM Campaign Performance';
    }

    public function getDescription(): string
    {
        return 'Returns one CRM campaign with its aggregated delivery counters (sent, failed, skipped, deferred, by channel) and the frozen audience snapshot it planned against.';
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
                'campaign_id'      => array(
                    'type'        => 'string',
                    'description' => 'Campaign id. Required.',
                    'maxLength'   => 64,
                ),
                'include_snapshot' => array(
                    'type'        => 'boolean',
                    'description' => 'Include the audience snapshot. Default: true.',
                    'default'     => true,
                ),
            ),
            'required'             => array('campaign_id'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'read');

        $id = trim($this->stringParam($arguments, 'campaign_id'));

        if ('' === $id) {
            return $this->errors->validationFailed(
                'A campaign_id is required.',
                array('campaign_id' => array('Give the campaign id.'))
            );
        }

        $campaign = $this->campaigns->getCampaign($id);

        if (null === $campaign) {
            return $this->errors->notFound('No campaign with that id exists.');
        }

        $data = array(
            'campaign'    => $campaign,
            'performance' => $this->campaigns->performance($id),
        );

        if ($this->boolParam($arguments, 'include_snapshot', true)) {
            $snapshot = $this->campaigns->snapshotOf($id);
            $data['snapshot'] = null !== $snapshot ? $snapshot->toArray() : null;
        }

        return $this->success(sprintf('Performance for campaign "%s".', $id), $data);
    }
}
