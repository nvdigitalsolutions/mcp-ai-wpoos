<?php

/**
 * Approval ticket store double for the claim policy guard.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Tool;

use Nvoos\Core\Domain\Contract\ApprovalTicketInterface;
use Nvoos\Core\Domain\ValueObject\ApprovalRequest;

/**
 * @internal Test double.
 */
final class ClaimGuardTicketStore implements ApprovalTicketInterface
{
    /** @var list<ApprovalRequest> */
    public array $requests = array();

    public int $requested = 0;

    public function __construct(
        private readonly string $ticketId = 'tkt-1',
        private readonly bool $consumeResult = false,
    ) {
    }

    public function request(ApprovalRequest $request): string
    {
        ++$this->requested;
        $this->requests[] = $request;

        return $this->ticketId;
    }

    public function consume(ApprovalRequest $request): bool
    {
        unset($request);

        return $this->consumeResult;
    }
}
