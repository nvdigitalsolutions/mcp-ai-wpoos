<?php

/**
 * Brevo campaign and transactional statistics.
 *
 * Segregated from the send and contact seams: a reporting tool should not be
 * able to send or write, and its fake in a test should not have to implement
 * either. The same client instance implements all three.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Error\EmailMarketingApiException;

interface BrevoStatisticsClientInterface
{
    /**
     * @return array<string, mixed> Provider payload (`campaigns`, `count`).
     *
     * @throws EmailMarketingApiException
     */
    public function listCampaigns(int $limit): array;

    /**
     * @return array<string, mixed> The campaign send report.
     *
     * @throws EmailMarketingApiException
     */
    public function getCampaignReport(int $campaignId): array;

    /**
     * Omit a bound by passing an empty string.
     *
     * @return array<string, mixed>
     *
     * @throws EmailMarketingApiException
     */
    public function getAggregatedStatistics(string $startDate, string $endDate): array;
}
