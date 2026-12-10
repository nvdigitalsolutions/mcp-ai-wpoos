<?php

/**
 * In-memory campaign store for tool tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\CampaignStoreInterface;
use Nvoos\Core\Domain\Crm\AudienceSnapshot;
use Nvoos\Core\Domain\Crm\CampaignStateMachine;

final class InMemoryCampaignStore implements CampaignStoreInterface
{
    /** @var array<string, array<string, mixed>> */
    public array $campaigns = array();

    /** @var array<string, AudienceSnapshot> */
    public array $snapshots = array();

    /** @var list<array<string, mixed>> */
    public array $results = array();

    /** @var array<string, array<string, mixed>> */
    public array $counters = array();

    public bool $refuse = false;

    /**
     * @return list<array<string, mixed>>
     */
    public function listCampaigns(int $limit = 50, int $offset = 0): array
    {
        return array_slice( array_values( $this->campaigns ), $offset, $limit );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getCampaign(string $id): ?array
    {
        return $this->campaigns[ $id ] ?? null;
    }

    /**
     * @param array<string, mixed> $campaign
     * @return array<string, mixed>|null
     */
    public function saveCampaign(array $campaign): ?array
    {
        if ( $this->refuse ) {
            return null;
        }

        $id = (string) ( $campaign['id'] ?? '' );

        if ( '' === $id ) {
            return null;
        }

        $campaign['id']     = $id;
        $campaign['status'] = $this->campaigns[ $id ]['status'] ?? CampaignStateMachine::DRAFT;

        $this->campaigns[ $id ] = $campaign;

        return $campaign;
    }

    public function deleteCampaign(string $id): bool
    {
        if (! isset( $this->campaigns[ $id ] ) ) {
            return false;
        }

        unset( $this->campaigns[ $id ], $this->snapshots[ $id ] );

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function transitionCampaign(string $id, string $to): ?array
    {
        if (! isset( $this->campaigns[ $id ] ) ) {
            return null;
        }

        $machine = new CampaignStateMachine();
        $from    = (string) ( $this->campaigns[ $id ]['status'] ?? CampaignStateMachine::DRAFT );
        $machine->assertTransition( $from, $to );

        $this->campaigns[ $id ]['status'] = CampaignStateMachine::normalise( $to );

        return $this->campaigns[ $id ];
    }

    /**
     * @param list<int|string> $audience
     */
    public function storeSnapshot(string $id, AudienceSnapshot $snapshot, array $audience): bool
    {
        if (! isset( $this->campaigns[ $id ] ) ) {
            return false;
        }

        $this->snapshots[ $id ] = $snapshot;

        return true;
    }

    public function snapshotOf(string $id): ?AudienceSnapshot
    {
        return $this->snapshots[ $id ] ?? null;
    }

    /**
     * @param array{recipient_id: int|string, channel: string, outcome: string, reason?: string, at?: string} $result
     */
    public function recordResult(string $id, array $result): void
    {
        $this->results[] = array( 'campaign_id' => $id ) + $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function performance(string $id): array
    {
        return $this->counters[ $id ] ?? array(
            'sent'     => 0,
            'failed'   => 0,
            'skipped'  => 0,
            'deferred' => 0,
        );
    }
}
