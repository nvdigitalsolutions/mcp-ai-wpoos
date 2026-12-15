<?php

/**
 * A recording Brevo statistics client.
 *
 * Records the limits, campaign id and date bounds it was called with, and can
 * answer with an empty payload so the empty-answer refusal is testable without
 * a transport.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\BrevoStatisticsClientInterface;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class FakeBrevoStatistics implements BrevoStatisticsClientInterface
{
    public int $lastLimit = 0;

    public int $lastCampaignId = 0;

    public string $lastStart = '';

    public string $lastEnd = '';

    public int $calls = 0;

    public bool $emptyResponse = false;

    public ?EmailMarketingApiException $throwOnCall = null;

    /**
     * @param array<int, array<string, mixed>> $campaigns
     * @param array<string, mixed>             $report
     * @param array<string, mixed>             $aggregated
     */
    public function __construct(
        private readonly array $campaigns = array(array('id' => 7, 'name' => 'Launch')),
        private readonly array $report = array('delivered' => 10),
        private readonly array $aggregated = array('delivered' => 100),
    ) {
    }

    public function listCampaigns(int $limit): array
    {
        $this->lastLimit = $limit;
        $this->calls++;

        return $this->answer(array('campaigns' => $this->campaigns, 'count' => count($this->campaigns)));
    }

    public function getCampaignReport(int $campaignId): array
    {
        $this->lastCampaignId = $campaignId;
        $this->calls++;

        return $this->answer($this->report);
    }

    public function getAggregatedStatistics(string $startDate, string $endDate): array
    {
        $this->lastStart = $startDate;
        $this->lastEnd   = $endDate;
        $this->calls++;

        return $this->answer($this->aggregated);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function answer(array $payload): array
    {
        if (null !== $this->throwOnCall) {
            throw $this->throwOnCall;
        }

        return $this->emptyResponse ? array() : $payload;
    }
}
