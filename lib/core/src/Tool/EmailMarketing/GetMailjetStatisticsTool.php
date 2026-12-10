<?php

/**
 * Read Mailjet send counters.
 *
 * Port of `WP_MCP_AI_Pro_Tool_Get_Mailjet_Statistics` (Proposal 164 §164.189).
 *
 * Mailjet accounts its counters per API key, so the reference resolves a
 * connection first; this runtime has no connection store, and a named
 * `connection_id` is the same named refusal as the send and contact tools
 * rather than a silent fallback to the site-wide key.
 *
 * The `CounterSource` / `CounterTiming` values are Mailjet's capitalised
 * enums. The reference forwards them through `sanitize_text_field()` without
 * checking them, so a typo reaches the API; the port canonicalises the value
 * case-insensitively and refuses anything outside the enum.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\EmailMarketing;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\MailjetStatisticsClientInterface;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class GetMailjetStatisticsTool extends EmailMarketingStatisticsTool
{
    /**
     * Lower-cased input => Mailjet's wire value.
     *
     * @var array<string, string>
     */
    private const SOURCES = array(
        'apikey'       => 'APIKey',
        'campaign'     => 'Campaign',
        'contactslist' => 'ContactsList',
        'user'         => 'User',
    );

    /**
     * @var array<string, string>
     */
    private const TIMINGS = array(
        'event'   => 'Event',
        'message' => 'Message',
    );

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly MailjetStatisticsClientInterface $mailjet,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'get_mailjet_statistics';
    }

    public function getName(): string
    {
        return 'Get Mailjet Statistics';
    }

    public function getDescription(): string
    {
        return 'Retrieves Mailjet send counters scoped to the API key, a campaign, a contacts list or the user, optionally bounded by a timestamp range.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'counter_source' => array(
                    'type'        => 'string',
                    'description' => 'Counter source: APIKey (account-wide), Campaign, ContactsList or User.',
                    'enum'        => array('APIKey', 'Campaign', 'ContactsList', 'User'),
                    'default'     => 'APIKey',
                ),
                'counter_timing' => array(
                    'type'        => 'string',
                    'description' => 'Counter timing: Event or Message.',
                    'enum'        => array('Event', 'Message'),
                    'default'     => 'Message',
                ),
                'from_ts'        => array(
                    'type'        => 'string',
                    'description' => 'Start of the range as a UNIX timestamp or an ISO 8601 date. Optional.',
                ),
                'to_ts'          => array(
                    'type'        => 'string',
                    'description' => 'End of the range as a UNIX timestamp or an ISO 8601 date. Optional.',
                ),
                'connection_id'  => array(
                    'type'        => 'string',
                    'description' => 'Named Mailjet connection. Not available on this runtime; omitted means the configured credentials.',
                ),
            ),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $connection = trim($this->stringParam($arguments, 'connection_id'));

        if ('' !== $connection) {
            return $this->errors->create(
                'mailjet_connections_unsupported',
                'Named Mailjet connections are not available on this runtime. Configure the site-wide Mailjet credentials instead; list_mailjet_connections is deferred until a connection store exists.',
                array('status' => 501)
            );
        }

        $sourceKey = $this->normalise($this->stringParam($arguments, 'counter_source', 'APIKey'));

        if (! isset(self::SOURCES[ $sourceKey ])) {
            return $this->errors->validationFailed(
                sprintf('"%s" is not a supported counter source. Use APIKey, Campaign, ContactsList or User.', $sourceKey),
                array('counter_source' => array('Choose one of the supported sources.'))
            );
        }

        $timingKey = $this->normalise($this->stringParam($arguments, 'counter_timing', 'Message'));

        if (! isset(self::TIMINGS[ $timingKey ])) {
            return $this->errors->validationFailed(
                sprintf('"%s" is not a supported counter timing. Use Event or Message.', $timingKey),
                array('counter_timing' => array('Choose Event or Message.'))
            );
        }

        try {
            $payload = $this->mailjet->getCounters(
                self::SOURCES[ $sourceKey ],
                self::TIMINGS[ $timingKey ],
                trim($this->stringParam($arguments, 'from_ts')),
                trim($this->stringParam($arguments, 'to_ts'))
            );
        } catch (EmailMarketingApiException $e) {
            return $this->providerFailure($e);
        }

        if (array() === $payload) {
            return $this->emptyPayload('mailjet');
        }

        $statistics = isset($payload['Data']) && is_array($payload['Data']) ? $payload['Data'] : $payload;
        $count      = isset($payload['Count']) ? (int) $payload['Count'] : 0;

        return $this->success(
            sprintf('Loaded %d Mailjet statistics %s.', $count, 1 === $count ? 'row' : 'rows'),
            array('statistics' => $statistics, 'count' => $count)
        );
    }

    /**
     * Lower-case the enum input and strip anything that is not a letter, so
     * `API Key` and `apikey` reach the same map entry.
     */
    private function normalise(string $value): string
    {
        return (string) preg_replace('/[^a-z]/', '', strtolower($value));
    }
}
