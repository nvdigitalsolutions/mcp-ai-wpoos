<?php

/**
 * Turn a recipient list into bounded, admissible send batches.
 *
 * The planner is pure. Consent, DND, suppression, and the send window are
 * host policy, so the host supplies them as one admissibility callable and the
 * planner only decides order, batching and how much of the audience fits under
 * a cap. Working in recipient × channel units keeps a per-message cap honest:
 * one person on two channels is two sends.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

final class CampaignPlanner
{
    public const DEFAULT_BATCH = 100;
    public const MAX_BATCH     = 500;

    /**
     * Plan a campaign run.
     *
     * @param list<array<string, mixed>> $recipients Recipient rows; `id`,
     *                                               `lead_id` or `contact_id`
     *                                               is used as the identity.
     * @param list<string>               $channels   Channel slugs.
     * @param int                        $batchSize  Units per batch.
     * @param int                        $maxUnits   Remaining cap in units; 0 means no cap.
     * @param null|callable(array<string, mixed>, string): (bool|string) $admissible
     *                                               Host policy per unit. True
     *                                               allows; false or a string
     *                                               skips with that reason.
     * @return array{
     *     batches: list<list<array{recipient: array<string, mixed>, channel: string}>>,
     *     planned: int,
     *     deferred: int,
     *     skipped: list<array{recipient_id: int|string|null, channel: string, reason: string}>,
     *     channels: list<string>
     * }
     */
    public function plan(
        array $recipients,
        array $channels,
        int $batchSize = self::DEFAULT_BATCH,
        int $maxUnits = 0,
        ?callable $admissible = null
    ): array {
        $channels = $this->normaliseChannels($channels);
        $batchSize = max( 1, min( self::MAX_BATCH, $batchSize ) );

        $skipped = array();
        $units   = array();

        if (array() === $channels) {
            return array(
                'batches'  => array(),
                'planned'  => 0,
                'deferred' => 0,
                'skipped'  => $skipped,
                'channels' => $channels,
            );
        }

        foreach ($recipients as $recipient) {
            if (! is_array( $recipient )) {
                $skipped[] = array(
                    'recipient_id' => null,
                    'channel'      => '',
                    'reason'       => 'invalid_recipient',
                );
                continue;
            }

            $recipientId = $this->recipientId( $recipient );

            foreach ($channels as $channel) {
                if (null !== $admissible) {
                    $verdict = $admissible( $recipient, $channel );

                    if (true !== $verdict) {
                        $skipped[] = array(
                            'recipient_id' => $recipientId,
                            'channel'      => $channel,
                            'reason'       => is_string( $verdict ) && '' !== $verdict ? $verdict : 'inadmissible',
                        );
                        continue;
                    }
                }

                $units[] = array(
                    'recipient' => $recipient,
                    'channel'   => $channel,
                );
            }
        }

        $maxUnits         = max( 0, $maxUnits );
        $deferred         = 0;

        if ($maxUnits > 0 && count( $units ) > $maxUnits) {
            $deferred = count( $units ) - $maxUnits;
            $units    = array_slice( $units, 0, $maxUnits );
        }

        return array(
            'batches'  => array_chunk( $units, $batchSize ),
            'planned'  => count( $units ),
            'deferred' => $deferred,
            'skipped'  => $skipped,
            'channels' => $channels,
        );
    }

    /**
     * @param list<string> $channels
     * @return list<string>
     */
    private function normaliseChannels(array $channels): array
    {
        $seen = array();

        foreach ($channels as $channel) {
            if (! is_scalar( $channel )) {
                continue;
            }

            $slug = strtolower( trim( (string) $channel ) );

            if ('' !== $slug) {
                $seen[ $slug ] = true;
            }
        }

        return array_keys( $seen );
    }

    /**
     * @param array<string, mixed> $recipient
     */
    private function recipientId(array $recipient): int|string|null
    {
        foreach (array( 'id', 'lead_id', 'contact_id' ) as $key) {
            $value = $recipient[ $key ] ?? null;

            if (is_int( $value ) || is_string( $value )) {
                return $value;
            }
        }

        return null;
    }
}
