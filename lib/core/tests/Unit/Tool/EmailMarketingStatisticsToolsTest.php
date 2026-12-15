<?php

/**
 * The Brevo and Mailjet statistics tools.
 *
 * What is pinned: the three Brevo shapes and how `type` / `campaign_id` select
 * them, the local date check, the canonical counter enums on the Mailjet call,
 * the empty-payload refusal, the named Mailjet connection refusal, and the
 * provider code surviving into the envelope.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;
use Nvoos\Core\Tests\Support\FakeBrevoStatistics;
use Nvoos\Core\Tests\Support\FakeMailjetStatistics;
use Nvoos\Core\Tool\EmailMarketing\GetBrevoStatisticsTool;
use Nvoos\Core\Tool\EmailMarketing\GetMailjetStatisticsTool;
use PHPUnit\Framework\TestCase;

final class EmailMarketingStatisticsToolsTest extends TestCase
{
    private const CONTEXT = array('user_id' => 1);

    private ErrorFactoryInterface $errors;

    protected function setUp(): void
    {
        $this->errors = $this->createMock(ErrorFactoryInterface::class);

        $this->errors->method('create')->willReturnCallback(
            static fn (string $code, string $message, array $data = array()): array => array(
                'success' => false,
                'error'   => array('code' => $code, 'message' => $message, 'data' => $data),
            )
        );

        $this->errors->method('validationFailed')->willReturnCallback(
            static fn (string $message, array $fields = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'validation_failed', 'message' => $message, 'data' => $fields),
            )
        );
    }

    public function test_brevo_lists_campaigns_with_a_clamped_limit(): void
    {
        $client = new FakeBrevoStatistics();
        $tool   = new GetBrevoStatisticsTool($this->errors, $client);

        $result = $tool->execute(array('limit' => 9999), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertSame(500, $client->lastLimit);
        $this->assertSame(1, $result['data']['count']);
        $this->assertSame('Launch', $result['data']['campaigns'][0]['name']);
    }

    public function test_brevo_fetches_one_campaign_report(): void
    {
        $client = new FakeBrevoStatistics();
        $tool   = new GetBrevoStatisticsTool($this->errors, $client);

        $result = $tool->execute(
            array('type' => 'campaigns', 'campaign_id' => 42, 'limit' => 5),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(42, $client->lastCampaignId);
        $this->assertSame(0, $client->lastLimit);
        $this->assertSame(42, $result['data']['campaign_id']);
        $this->assertSame(10, $result['data']['report']['delivered']);
    }

    public function test_brevo_fetches_transactional_stats_for_a_date_range(): void
    {
        $client = new FakeBrevoStatistics();
        $tool   = new GetBrevoStatisticsTool($this->errors, $client);

        $result = $tool->execute(
            array('type' => 'transactional', 'start_date' => '2026-01-01', 'end_date' => '2026-01-31'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('2026-01-01', $client->lastStart);
        $this->assertSame('2026-01-31', $client->lastEnd);
        $this->assertSame(100, $result['data']['statistics']['delivered']);
    }

    public function test_brevo_refuses_an_impossible_date_without_calling_the_client(): void
    {
        $client = new FakeBrevoStatistics();
        $tool   = new GetBrevoStatisticsTool($this->errors, $client);

        $result = $tool->execute(
            array('type' => 'transactional', 'start_date' => '2026-02-31'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('start_date', $result['error']['data']);
        $this->assertSame(0, $client->calls);
    }

    public function test_brevo_refuses_an_unknown_type(): void
    {
        $client = new FakeBrevoStatistics();
        $tool   = new GetBrevoStatisticsTool($this->errors, $client);

        $result = $tool->execute(array('type' => 'everything'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('type', $result['error']['data']);
        $this->assertSame(0, $client->calls);
    }

    public function test_brevo_refuses_an_empty_payload(): void
    {
        $client = new FakeBrevoStatistics();
        $client->emptyResponse = true;
        $tool = new GetBrevoStatisticsTool($this->errors, $client);

        $result = $tool->execute(array(), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('brevo_invalid_response', $result['error']['code']);
        $this->assertSame(502, $result['error']['data']['status']);
    }

    public function test_brevo_keeps_the_provider_code_and_status(): void
    {
        $client = new FakeBrevoStatistics();
        $client->throwOnCall = new EmailMarketingApiException('Campaign not found.', 'brevo_invalid_request', 404);
        $tool = new GetBrevoStatisticsTool($this->errors, $client);

        $result = $tool->execute(array('campaign_id' => 999), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('brevo_invalid_request', $result['error']['code']);
        $this->assertSame(404, $result['error']['data']['status']);
    }

    public function test_mailjet_canonicalises_the_counter_enums(): void
    {
        $client = new FakeMailjetStatistics();
        $tool   = new GetMailjetStatisticsTool($this->errors, $client);

        $result = $tool->execute(
            array('counter_source' => 'contacts list', 'counter_timing' => 'event'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('ContactsList', $client->source);
        $this->assertSame('Event', $client->timing);
        $this->assertSame(1, $result['data']['count']);
        $this->assertSame(4, $result['data']['statistics'][0]['DeliveredCount']);
    }

    public function test_mailjet_defaults_to_the_api_key_message_counters(): void
    {
        $client = new FakeMailjetStatistics();
        $tool   = new GetMailjetStatisticsTool($this->errors, $client);

        $tool->execute(array(), self::CONTEXT);

        $this->assertSame('APIKey', $client->source);
        $this->assertSame('Message', $client->timing);
        $this->assertSame('', $client->from);
        $this->assertSame('', $client->to);
    }

    public function test_mailjet_passes_the_timestamp_bounds(): void
    {
        $client = new FakeMailjetStatistics();
        $tool   = new GetMailjetStatisticsTool($this->errors, $client);

        $tool->execute(
            array('from_ts' => '1735689600', 'to_ts' => '2026-01-31'),
            self::CONTEXT
        );

        $this->assertSame('1735689600', $client->from);
        $this->assertSame('2026-01-31', $client->to);
    }

    public function test_mailjet_refuses_an_unknown_counter_source(): void
    {
        $client = new FakeMailjetStatistics();
        $tool   = new GetMailjetStatisticsTool($this->errors, $client);

        $result = $tool->execute(array('counter_source' => 'everything'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('counter_source', $result['error']['data']);
        $this->assertSame(0, $client->calls);
    }

    public function test_a_named_mailjet_connection_is_refused_by_name(): void
    {
        $client = new FakeMailjetStatistics();
        $tool   = new GetMailjetStatisticsTool($this->errors, $client);

        $result = $tool->execute(array('connection_id' => 'conn_1'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('mailjet_connections_unsupported', $result['error']['code']);
        $this->assertSame(501, $result['error']['data']['status']);
        $this->assertSame(0, $client->calls);
    }

    public function test_mailjet_refuses_an_empty_payload(): void
    {
        $client = new FakeMailjetStatistics();
        $client->emptyResponse = true;
        $tool = new GetMailjetStatisticsTool($this->errors, $client);

        $result = $tool->execute(array(), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('mailjet_invalid_response', $result['error']['code']);
    }

    public function test_both_tools_require_the_enforced_capability(): void
    {
        $this->assertSame(
            'manage_options',
            (new GetBrevoStatisticsTool($this->errors, new FakeBrevoStatistics()))->getRequiredCapability()
        );
        $this->assertSame(
            'manage_options',
            (new GetMailjetStatisticsTool($this->errors, new FakeMailjetStatistics()))->getRequiredCapability()
        );
    }
}
