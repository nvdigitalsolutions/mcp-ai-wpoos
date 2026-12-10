<?php

/**
 * Mailjet send counters.
 *
 * Segregated from the send and contact seams; the same client instance
 * implements all three.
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

interface MailjetStatisticsClientInterface
{
    /**
     * `$source` and `$timing` are Mailjet's capitalised enum values
     * (`APIKey`, `Campaign`, `ContactsList`, `User`; `Event`, `Message`).
     * Omit a timestamp bound by passing an empty string.
     *
     * @return array<string, mixed> Provider payload (`Data`, `Count`).
     *
     * @throws EmailMarketingApiException
     */
    public function getCounters(string $source, string $timing, string $fromTs, string $toTs): array;
}
