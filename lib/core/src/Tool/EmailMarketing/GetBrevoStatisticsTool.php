<?php

/**
 * Read Brevo campaign and transactional statistics.
 *
 * Port of `WP_MCP_AI_Pro_Tool_Get_Brevo_Statistics` (Proposal 164 §164.189).
 *
 * One tool, three shapes, selected exactly as the reference selects them:
 *
 * - `type: transactional` → the SMTP aggregate, optionally bounded by dates;
 * - `type: campaigns` + `campaign_id` → that campaign's send report;
 * - `type: campaigns` alone → the campaign list with its basic counters.
 *
 * **Date bounds.** The reference forwards `start_date` / `end_date` with only
 * `sanitize_text_field()`, so a typo becomes a provider error. The port checks
 * the value is a real calendar date first, which refuses the same call earlier
 * with a message that names the field.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\EmailMarketing;

use Nvoos\Core\Domain\Contract\BrevoStatisticsClientInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class GetBrevoStatisticsTool extends EmailMarketingStatisticsTool
{
    private const MAX_LIMIT = 500;

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly BrevoStatisticsClientInterface $brevo,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'get_brevo_statistics';
    }

    public function getName(): string
    {
        return 'Get Brevo Statistics';
    }

    public function getDescription(): string
    {
        return 'Retrieves email campaign statistics and transactional email metrics from Brevo: the campaign list, one campaign send report, or the SMTP aggregate for a date range.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'type'        => array(
                    'type'        => 'string',
                    'description' => 'Statistics type: campaigns (campaign list and per-campaign reports) or transactional (SMTP aggregate).',
                    'enum'        => array('campaigns', 'transactional'),
                    'default'     => 'campaigns',
                ),
                'campaign_id' => array(
                    'type'        => 'integer',
                    'description' => 'Campaign id for a detailed report. Only used when type is campaigns.',
                    'minimum'     => 1,
                ),
                'start_date'  => array(
                    'type'        => 'string',
                    'description' => 'Start date in YYYY-MM-DD format. Only used when type is transactional.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'end_date'    => array(
                    'type'        => 'string',
                    'description' => 'End date in YYYY-MM-DD format. Only used when type is transactional.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'limit'       => array(
                    'type'        => 'integer',
                    'description' => 'Number of campaigns to return (default: 10, max: 500). Only used when type is campaigns without a campaign_id.',
                    'default'     => 10,
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                ),
            ),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $type = strtolower((string) preg_replace('/[^a-z0-9_]/', '', $this->stringParam($arguments, 'type', 'campaigns')));

        if ('' === $type) {
            $type = 'campaigns';
        }

        if (! in_array($type, array('campaigns', 'transactional'), true)) {
            return $this->errors->validationFailed(
                sprintf('"%s" is not a supported statistics type. Use campaigns or transactional.', $type),
                array('type' => array('Choose campaigns or transactional.'))
            );
        }

        try {
            if ('transactional' === $type) {
                return $this->transactional($arguments);
            }

            $campaignId = $this->intParam($arguments, 'campaign_id', 0);

            if ($campaignId > 0) {
                return $this->campaignReport($campaignId);
            }

            return $this->campaigns($arguments);
        } catch (EmailMarketingApiException $e) {
            return $this->providerFailure($e);
        }
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function campaigns(array $arguments): mixed
    {
        $payload = $this->brevo->listCampaigns(
            max(1, min(self::MAX_LIMIT, $this->intParam($arguments, 'limit', 10)))
        );

        if (array() === $payload) {
            return $this->emptyPayload('brevo');
        }

        $campaigns = isset($payload['campaigns']) && is_array($payload['campaigns']) ? $payload['campaigns'] : array();
        $count     = isset($payload['count']) ? (int) $payload['count'] : count($campaigns);

        return $this->success(
            sprintf('Found %d Brevo %s.', $count, 1 === $count ? 'campaign' : 'campaigns'),
            array('campaigns' => $campaigns, 'count' => $count)
        );
    }

    private function campaignReport(int $campaignId): mixed
    {
        $payload = $this->brevo->getCampaignReport($campaignId);

        if (array() === $payload) {
            return $this->emptyPayload('brevo');
        }

        return $this->success(
            sprintf('Loaded the report for Brevo campaign %d.', $campaignId),
            array('campaign_id' => $campaignId, 'report' => $payload)
        );
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function transactional(array $arguments): mixed
    {
        $bounds = array('start_date' => '', 'end_date' => '');

        foreach (array_keys($bounds) as $key) {
            $value = trim($this->stringParam($arguments, $key));

            if ('' === $value) {
                continue;
            }

            if (! $this->isDate($value)) {
                return $this->errors->validationFailed(
                    sprintf('The %s must be a real calendar date in YYYY-MM-DD format.', $key),
                    array($key => array('Use a date such as 2026-01-31.'))
                );
            }

            $bounds[ $key ] = $value;
        }

        $payload = $this->brevo->getAggregatedStatistics($bounds['start_date'], $bounds['end_date']);

        if (array() === $payload) {
            return $this->emptyPayload('brevo');
        }

        return $this->success(
            'Loaded the Brevo transactional statistics.',
            array('statistics' => $payload)
        );
    }

    private function isDate(string $value): bool
    {
        if (1 !== preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches)) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }
}
