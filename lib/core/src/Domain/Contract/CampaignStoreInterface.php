<?php

/**
 * Persistence contract for CRM campaigns.
 *
 * A campaign is a one-off send to a frozen audience snapshot; it is not a
 * sequence. The store owns records and counters, the state machine owns which
 * transitions are legal, and the host owns delivery.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Crm\AudienceSnapshot;

interface CampaignStoreInterface
{
    /**
     * List campaigns, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function listCampaigns(int $limit = 50, int $offset = 0): array;

    /**
     * Read one campaign by id.
     *
     * @return array<string, mixed>|null
     */
    public function getCampaign(string $id): ?array;

    /**
     * Create or replace a campaign.
     *
     * A new row starts in `draft`; an existing row keeps its status.
     *
     * @param array<string, mixed> $campaign
     * @return array<string, mixed>|null
     */
    public function saveCampaign(array $campaign): ?array;

    /**
     * Delete a campaign by id.
     */
    public function deleteCampaign(string $id): bool;

    /**
     * Move a campaign to a new state.
     *
     * @return array<string, mixed>|null Null when the campaign does not exist.
     * @throws \InvalidArgumentException When the transition is illegal.
     */
    public function transitionCampaign(string $id, string $to): ?array;

    /**
     * Freeze the audience a campaign will send to.
     *
     * @param list<int|string> $audience Recipient ids, in send order.
     */
    public function storeSnapshot(string $id, AudienceSnapshot $snapshot, array $audience): bool;

    /**
     * Read the frozen audience snapshot.
     */
    public function snapshotOf(string $id): ?AudienceSnapshot;

    /**
     * Record one recipient's outcome.
     *
     * @param array{recipient_id: int|string, channel: string, outcome: string, reason?: string, at?: string} $result
     */
    public function recordResult(string $id, array $result): void;

    /**
     * Aggregated counters for a campaign.
     *
     * @return array<string, mixed>
     */
    public function performance(string $id): array;
}
