<?php

/**
 * The Brevo and Mailjet contact-management tools.
 *
 * What is pinned: the eight Brevo actions and four Mailjet actions dispatch to
 * the right client call, the local refusals (no action, unknown action, absent
 * or invalid email, empty update, no list ids) happen before any request, the
 * per-list partial failure contract, the Mailjet resolve-then-delete path, and
 * the named refusal for a Mailjet connection.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool;

use Nvoos\Core\Domain\Contract\BrevoContactsClientInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\MailjetContactsClientInterface;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;
use Nvoos\Core\Tests\Support\FakeBrevoContacts;
use Nvoos\Core\Tests\Support\FakeMailjetContacts;
use Nvoos\Core\Tool\EmailMarketing\ManageBrevoContactsTool;
use Nvoos\Core\Tool\EmailMarketing\ManageMailjetContactsTool;
use PHPUnit\Framework\TestCase;

final class EmailMarketingContactsToolsTest extends TestCase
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

    public function test_brevo_lists_contacts_with_a_clamped_page(): void
    {
        $client = new FakeBrevoContacts(
            array(array('email' => 'ada@example.com'), array('email' => 'grace@example.com'))
        );
        $tool = new ManageBrevoContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'list_contacts', 'limit' => 9999, 'offset' => -5),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertCount(2, $result['data']['contacts']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertSame(500, $client->lastLimit);
        $this->assertSame(0, $client->lastOffset);
    }

    public function test_brevo_returns_one_contact(): void
    {
        $tool = new ManageBrevoContactsTool($this->errors, new FakeBrevoContacts());

        $result = $tool->execute(
            array('action' => 'get_contact', 'email' => 'ada@example.com'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('ada@example.com', $result['data']['contact']['email']);
    }

    public function test_brevo_creates_a_contact_with_attributes_lists_and_an_id(): void
    {
        $client = new FakeBrevoContacts();
        $tool   = new ManageBrevoContactsTool($this->errors, $client);

        $result = $tool->execute(
            array(
                'action'     => 'add_contact',
                'email'      => 'ada@example.com',
                'first_name' => 'Ada',
                'last_name'  => 'Lovelace',
                'attributes' => array('company' => 'Analytical'),
                'list_ids'   => array(3, 3, 0, -2),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(55, $result['data']['id']);

        $created = $client->created[0];
        $this->assertSame('ada@example.com', $created['email']);
        $this->assertSame('Ada', $created['firstName']);
        $this->assertSame('Lovelace', $created['lastName']);
        $this->assertSame(array('company' => 'Analytical'), $created['attributes']);
        $this->assertSame(array(3), $created['listIds']);
    }

    public function test_brevo_refuses_an_empty_update_without_calling_the_client(): void
    {
        $client = new FakeBrevoContacts();
        $tool   = new ManageBrevoContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'update_contact', 'email' => 'ada@example.com'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('brevo_missing_update_data', $result['error']['code']);
        $this->assertSame(400, $result['error']['data']['status']);
        $this->assertSame(array(), $client->updated);
    }

    public function test_brevo_updates_the_supplied_fields(): void
    {
        $client = new FakeBrevoContacts();
        $tool   = new ManageBrevoContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'update_contact', 'email' => 'ada@example.com', 'first_name' => 'Ada'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('ada@example.com', $result['data']['email']);
        $this->assertSame('ada@example.com', $client->updated[0]['email']);
        $this->assertSame('Ada', $client->updated[0]['firstName']);
    }

    public function test_brevo_removes_a_contact(): void
    {
        $client = new FakeBrevoContacts();
        $tool   = new ManageBrevoContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'remove_contact', 'email' => 'ada@example.com'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(array('ada@example.com'), $client->deleted);
    }

    public function test_brevo_succeeds_when_at_least_one_list_accepts_the_contact(): void
    {
        $client = new FakeBrevoContacts();
        $client->failListIds = array(2 => 403);
        $tool = new ManageBrevoContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'add_to_list', 'email' => 'ada@example.com', 'list_ids' => array(1, 2)),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(array(1, 2), $result['data']['list_ids']);
        $this->assertCount(1, $result['data']['errors']);
        $this->assertStringContainsString('List 2:', $result['data']['errors'][0]);
        $this->assertSame(array(1), $client->addedToList);
    }

    public function test_brevo_fails_only_when_every_list_refuses(): void
    {
        $client = new FakeBrevoContacts();
        $client->failListIds = array(1 => 403, 2 => 429);
        $tool = new ManageBrevoContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'remove_from_list', 'email' => 'ada@example.com', 'list_ids' => array(1, 2)),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('brevo_remove_from_list_failed', $result['error']['code']);
        $this->assertCount(2, $result['error']['data']['errors']);
        $this->assertSame(429, $result['error']['data']['status']);
    }

    public function test_brevo_requires_at_least_one_list_for_a_membership_change(): void
    {
        $client = new FakeBrevoContacts();
        $tool   = new ManageBrevoContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'add_to_list', 'email' => 'ada@example.com', 'list_ids' => array(0, -3)),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('list_ids', $result['error']['data']);
        $this->assertSame(array(), $client->addedToList);
    }

    public function test_a_missing_action_is_a_validation_error(): void
    {
        $tool = new ManageBrevoContactsTool($this->errors, new FakeBrevoContacts());

        $result = $tool->execute(array(), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('action', $result['error']['data']);
    }

    public function test_an_unknown_action_names_the_supported_ones(): void
    {
        $tool = new ManageBrevoContactsTool($this->errors, new FakeBrevoContacts());

        $result = $tool->execute(array('action' => 'explode_contact'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('action', $result['error']['data']);
        $this->assertStringContainsString('list_contacts', $result['error']['message']);
    }

    public function test_a_missing_email_is_a_validation_error(): void
    {
        $tool = new ManageBrevoContactsTool($this->errors, new FakeBrevoContacts());

        $result = $tool->execute(array('action' => 'get_contact'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('email', $result['error']['data']);
        $this->assertStringContainsString('get_contact', $result['error']['message']);
    }

    public function test_an_invalid_email_is_a_validation_error(): void
    {
        $tool = new ManageBrevoContactsTool($this->errors, new FakeBrevoContacts());

        $result = $tool->execute(
            array('action' => 'remove_contact', 'email' => 'not-an-address'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('email', $result['error']['data']);
        $this->assertStringContainsString('not valid', $result['error']['message']);
    }

    public function test_a_refused_contact_call_keeps_the_provider_code_and_status(): void
    {
        $client = new FakeBrevoContacts();
        $client->throwOnGet = new EmailMarketingApiException('Contact not found.', 'brevo_invalid_request', 404);
        $tool = new ManageBrevoContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'get_contact', 'email' => 'gone@example.com'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('brevo_invalid_request', $result['error']['code']);
        $this->assertSame(404, $result['error']['data']['status']);
    }

    public function test_mailjet_lists_contacts_with_the_capped_page_and_totals(): void
    {
        $client = new FakeMailjetContacts();
        $tool   = new ManageMailjetContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'list_contacts', 'limit' => 5000),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1000, $client->lastLimit);
        $this->assertCount(1, $result['data']['contacts']);
        $this->assertSame(1, $result['data']['count']);
        $this->assertSame(7, $result['data']['total']);
    }

    public function test_mailjet_creates_a_contact_and_enrols_it_in_the_named_list(): void
    {
        $client = new FakeMailjetContacts();
        $tool   = new ManageMailjetContactsTool($this->errors, $client);

        $result = $tool->execute(
            array(
                'action'      => 'add_contact',
                'email'       => 'ada@example.com',
                'name'        => 'Ada Lovelace',
                'list_id'     => 12,
                'is_excluded' => true,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(101, $result['data']['contact']['ID']);

        $created = $client->created[0];
        $this->assertSame('ada@example.com', $created['email']);
        $this->assertSame('Ada Lovelace', $created['name']);
        $this->assertTrue($created['isExcluded']);
        $this->assertSame(12, $created['listId']);
    }

    public function test_mailjet_creates_a_contact_without_a_list_when_none_is_named(): void
    {
        $client = new FakeMailjetContacts();
        $tool   = new ManageMailjetContactsTool($this->errors, $client);

        $tool->execute(
            array('action' => 'add_contact', 'email' => 'ada@example.com'),
            self::CONTEXT
        );

        $this->assertNull($client->created[0]['listId']);
        $this->assertFalse($client->created[0]['isExcluded']);
    }

    public function test_mailjet_removes_a_contact_by_its_resolved_id(): void
    {
        $client = new FakeMailjetContacts();
        $tool   = new ManageMailjetContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'remove_contact', 'email' => 'ada@example.com'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(101, $result['data']['contact_id']);
        $this->assertSame('ada@example.com', $client->deletedByEmail[0]);
    }

    public function test_mailjet_refuses_to_remove_a_contact_that_does_not_exist(): void
    {
        $client = new FakeMailjetContacts();
        $client->throwOnDelete = new EmailMarketingApiException(
            'Mailjet has no contact with that email address.',
            'mailjet_contact_not_found',
            404
        );
        $tool = new ManageMailjetContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'remove_contact', 'email' => 'gone@example.com'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('mailjet_contact_not_found', $result['error']['code']);
        $this->assertSame(404, $result['error']['data']['status']);
    }

    public function test_mailjet_lists_contact_lists(): void
    {
        $tool = new ManageMailjetContactsTool($this->errors, new FakeMailjetContacts());

        $result = $tool->execute(
            array('action' => 'list_contactlists', 'limit' => 5),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(5, $result['data']['count']);
        $this->assertCount(1, $result['data']['lists']);
    }

    public function test_a_named_mailjet_connection_is_refused_by_name(): void
    {
        $client = new FakeMailjetContacts();
        $tool   = new ManageMailjetContactsTool($this->errors, $client);

        $result = $tool->execute(
            array('action' => 'list_contacts', 'connection_id' => 'conn_1'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('mailjet_connections_unsupported', $result['error']['code']);
        $this->assertSame(501, $result['error']['data']['status']);
        $this->assertSame(0, $client->listCalls);
    }

    public function test_both_tools_require_the_enforced_capability(): void
    {
        $this->assertSame(
            'manage_options',
            (new ManageBrevoContactsTool($this->errors, new FakeBrevoContacts()))->getRequiredCapability()
        );
        $this->assertSame(
            'manage_options',
            (new ManageMailjetContactsTool($this->errors, new FakeMailjetContacts()))->getRequiredCapability()
        );
    }
}
