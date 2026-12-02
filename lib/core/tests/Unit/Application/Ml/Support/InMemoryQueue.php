<?php

/**
 * In-memory queue for service tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Ml\Support;

use Nvoos\Core\Domain\Contract\QueueClientInterface;
use Nvoos\Core\Domain\Entity\JobStatus;

final class InMemoryQueue implements QueueClientInterface
{
    /** @var list<array{handler:string,payload:array<string,mixed>,options:array<string,mixed>}> */
    public array $enqueued = array();

    public function enqueue(string $handler, array $payload, array $options = array()): string
    {
        $this->enqueued[] = array(
            'handler' => $handler,
            'payload' => $payload,
            'options' => $options,
        );

        return 'job-1';
    }

    public function getStatus(string $jobId): JobStatus
    {
        return new JobStatus($jobId, 'queued');
    }

    public function cancel(string $jobId): bool
    {
        return true;
    }

    public function schedule(string $handler, array $payload, string $cronExpression): string
    {
        return 'schedule-1';
    }

    public function unschedule(string $scheduleId): void
    {
    }

    /** @return JobStatus[] */
    public function listJobs(array $filters = array(), int $limit = 50): array
    {
        return array();
    }
}
