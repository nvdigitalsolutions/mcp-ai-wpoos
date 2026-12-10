<?php

/**
 * A recording Mailjet statistics client.
 *
 * Records the canonical enum values and the timestamp bounds it was called
 * with, and can answer with an empty payload or a queued refusal.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\MailjetStatisticsClientInterface;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class FakeMailjetStatistics implements MailjetStatisticsClientInterface
{
    public string $source = '';

    public string $timing = '';

    public string $from = '';

    public string $to = '';

    public int $calls = 0;

    public bool $emptyResponse = false;

    public ?EmailMarketingApiException $throwOnCall = null;

    public function getCounters(string $source, string $timing, string $fromTs, string $toTs): array
    {
        $this->source = $source;
        $this->timing = $timing;
        $this->from   = $fromTs;
        $this->to     = $toTs;
        $this->calls++;

        if (null !== $this->throwOnCall) {
            throw $this->throwOnCall;
        }

        if ($this->emptyResponse) {
            return array();
        }

        return array(
            'Data'  => array(array('Count' => 5, 'DeliveredCount' => 4)),
            'Count' => 1,
            'Total' => 1,
        );
    }
}
