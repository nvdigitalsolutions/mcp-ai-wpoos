<?php

/**
 * Recording metric sink for service tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Ml\Support;

use Nvoos\Core\Domain\Contract\MetricSinkInterface;

final class RecordingMetricSink implements MetricSinkInterface
{
    /** @var list<array{metric:string,value:float,context:array<string,mixed>}> */
    public array $records = array();

    public function record(string $metric_id, float $value, array $context = array()): void
    {
        $this->records[] = array(
            'metric'  => $metric_id,
            'value'   => $value,
            'context' => $context,
        );
    }
}
