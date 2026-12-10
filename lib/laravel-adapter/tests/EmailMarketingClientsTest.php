<?php

/**
 * Transactional-email clients: wire format and error classification.
 *
 * The tools are provider-neutral, so the only place the three APIs can be
 * confused is here. These tests assert the exact method, URL, headers and body
 * each client produces, and that a refused request keeps the provider's message
 * and a code the caller can act on.
 *
 * @package Nvoos\Laravel\Tests
 * @since   3.2.0
 * @license Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\EmailAddress;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Domain\Entity\TransactionalEmail;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;
use Nvoos\Core\Infrastructure\EmailMarketing\BrevoClient;
use Nvoos\Core\Infrastructure\EmailMarketing\MailgunClient;
use Nvoos\Core\Infrastructure\EmailMarketing\MailjetClient;
use PHPUnit\Framework\TestCase;

final class EmailMarketingClientsTest extends TestCase
{
    public function test_brevo_posts_json_with_the_api_key_header(): void
    {
        $http  = new RecordingHttp(new HttpResponse(201, '{"messageId":"brevo-1"}'));
        $client = new BrevoClient(new EmailMarketingSettings(array('brevo_api_key' => 'key-1')), $http);

        $result = $client->send($this->message());

        $this->assertSame('brevo', $result->provider);
        $this->assertSame('brevo-1', $result->messageId);
        $this->assertSame('POST', $http->requests[0]['method']);
        $this->assertSame('https://api.brevo.com/v3/smtp/email', $http->requests[0]['url']);
        $this->assertSame('key-1', $http->requests[0]['headers']['api-key']);

        $payload = json_decode((string) $http->requests[0]['body'], true);
        $this->assertSame('sender@example.com', $payload['sender']['email']);
        $this->assertSame('Body', $payload['textContent']);
        $this->assertSame('one@example.com', $payload['to'][0]['email']);
    }

    	public function test_brevo_classifies_a_rejected_key(): void
    	{
    		$http   = new RecordingHttp(new HttpResponse(401, '{"message":"Key not found"}'));
    		$client = new BrevoClient(new EmailMarketingSettings(array('brevo_api_key' => 'bad')), $http);

    		try {
    			$client->send($this->message());
    			$this->fail('Expected an authorization refusal.');
    		} catch (EmailMarketingApiException $e) {
    			$this->assertSame('brevo_unauthorized', $e->errorCode);
    			$this->assertSame(401, $e->statusCode);
    			$this->assertSame('Key not found', $e->getMessage());
    		}
    	}

    	public function test_brevo_refuses_without_a_key(): void
    	{
    		$client = new BrevoClient(new EmailMarketingSettings(), new RecordingHttp(new HttpResponse(201, '{}')));

    		try {
    			$client->send($this->message());
    			$this->fail('Expected a credential refusal.');
    		} catch (EmailMarketingApiException $e) {
    			$this->assertSame('brevo_missing_credentials', $e->errorCode);
    		}
    	}

    public function test_mailjet_uses_basic_auth_and_reports_per_recipient_errors(): void
    {
        $body = (string) json_encode(
            array(
                'Messages' => array(
                    array(
                        'Status' => 'success',
                        'To'     => array(
                            array('Email' => 'one@example.com', 'MessageID' => 'mj-1'),
                            array('Email' => 'two@example.com', 'Errors' => array(array('ErrorCode' => 'blocked'))),
                        ),
                    ),
                ),
            )
        );

        $http   = new RecordingHttp(new HttpResponse(200, $body));
        $client = new MailjetClient(
            new EmailMarketingSettings(
                array('mailjet_api_key' => 'key-1', 'mailjet_api_secret' => 'secret-1')
            ),
            $http
        );

        $result = $client->send($this->message());

        $this->assertSame('mj-1', $result->messageId);
        $this->assertSame(array('one@example.com'), $result->accepted);
        $this->assertSame('two@example.com', $result->rejected[0]['email']);

        $auth = $http->requests[0]['headers']['authorization'];
        $this->assertSame('Basic ' . base64_encode('key-1:secret-1'), $auth);
        $this->assertSame('https://api.mailjet.com/v3.1/send', $http->requests[0]['url']);

        $payload = json_decode((string) $http->requests[0]['body'], true);
        		$this->assertSame('Sender', $payload['Messages'][0]['From']['Name']);
    }

    public function test_mailjet_refuses_without_a_key_pair(): void
    {
        $client = new MailjetClient(new EmailMarketingSettings(), new RecordingHttp(new HttpResponse(200, '{}')));

        try {
            $client->send($this->message());
            $this->fail('Expected a credential refusal.');
        } catch (EmailMarketingApiException $e) {
            $this->assertSame('mailjet_missing_credentials', $e->errorCode);
        }
    }

    public function test_mailgun_posts_form_data_to_the_domain_path(): void
    {
        $http   = new RecordingHttp(new HttpResponse(200, '{"id":"mg-1","message":"Queued"}'));
        $client = new MailgunClient(
            new EmailMarketingSettings(
                array(
                    'mailgun_api_key' => 'key-1',
                    'mailgun_domain'  => 'mail.example.com',
                    'mailgun_region'  => 'eu',
                )
            ),
            $http
        );

        $result = $client->send($this->message());

        $this->assertSame('mg-1', $result->messageId);
        $this->assertSame(
            'https://api.eu.mailgun.net/v3/mail.example.com/messages',
            $http->requests[0]['url']
        );
        $this->assertSame(
            'Basic ' . base64_encode('api:key-1'),
            $http->requests[0]['headers']['authorization']
        );

        parse_str((string) $http->requests[0]['body'], $form);
        $this->assertSame('Sender <sender@example.com>', $form['from']);
        $this->assertSame('one@example.com', $form['to']);
        $this->assertSame('Body', $form['text']);
        $this->assertSame('reply@example.com', $form['h:Reply-To']);
    }

    public function test_mailgun_validates_the_domain_as_one_path_segment(): void
    {
        $client = new MailgunClient(
            new EmailMarketingSettings(
                array('mailgun_api_key' => 'key-1', 'mailgun_domain' => 'mail.example.com')
            ),
            new RecordingHttp(new HttpResponse(200, '{}'))
        );

        try {
            $client->sendViaDomain($this->message(), '../other/messages');
            $this->fail('Expected a domain refusal.');
        } catch (EmailMarketingApiException $e) {
            $this->assertSame('mailgun_invalid_domain', $e->errorCode);
        }
    }

    public function test_each_provider_reads_its_configured_sender(): void
    {
        $settings = new EmailMarketingSettings(
            array(
                'brevo_from_email'   => 'brevo@example.com',
                'brevo_from_name'    => 'Brevo',
                'mailjet_from_email' => 'mailjet@example.com',
                'mailgun_from_email' => 'mailgun@example.com',
            )
        );
        $http = new RecordingHttp(new HttpResponse(200, '{}'));

        $this->assertSame('brevo@example.com', (new BrevoClient($settings, $http))->defaultSender()->email);
        $this->assertSame('mailjet@example.com', (new MailjetClient($settings, $http))->defaultSender()->email);
        $this->assertSame('mailgun@example.com', (new MailgunClient($settings, $http))->defaultSender()->email);
    }

    public function test_brevo_lists_contacts_with_the_expected_query(): void
    {
        $http   = new RecordingHttp(new HttpResponse(200, '{"contacts":[{"email":"ada@example.com"}],"count":1}'));
        $client = new BrevoClient(new EmailMarketingSettings(array('brevo_api_key' => 'key-1')), $http);

        $payload = $client->listContacts(25, 50);

        $this->assertSame(1, $payload['count']);
        $this->assertSame('GET', $http->requests[0]['method']);
        $this->assertSame('https://api.brevo.com/v3/contacts?limit=25&offset=50', $http->requests[0]['url']);
        $this->assertSame('key-1', $http->requests[0]['headers']['api-key']);
        $this->assertNull($http->requests[0]['body']);
    }

    public function test_brevo_creates_a_contact_with_uppercase_attribute_keys(): void
    {
        $http   = new RecordingHttp(new HttpResponse(201, '{"id":42}'));
        $client = new BrevoClient(new EmailMarketingSettings(array('brevo_api_key' => 'key-1')), $http);

        $payload = $client->createContact(
            'ada@example.com',
            'Ada',
            'Lovelace',
            array('company'              => 'Analytical', 'bad key!' => 'x'),
            array(1, 2)
        );

        $this->assertSame(42, $payload['id']);

        $sent = json_decode((string) $http->requests[0]['body'], true);
        $this->assertSame('ada@example.com', $sent['email']);
        $this->assertSame(
            array('FIRSTNAME' => 'Ada', 'LASTNAME' => 'Lovelace', 'COMPANY' => 'Analytical', 'BADKEY' => 'x'),
            $sent['attributes']
        );
        $this->assertSame(array(1, 2), $sent['listIds']);
    }

    public function test_brevo_encodes_the_email_in_update_and_delete_paths(): void
    {
        $http   = new RecordingHttp(array(new HttpResponse(204, ''), new HttpResponse(204, '')));
        $client = new BrevoClient(new EmailMarketingSettings(array('brevo_api_key' => 'key-1')), $http);

        $client->updateContact('ada+test@example.com', 'Ada', '', array(), array());
        $client->deleteContact('ada+test@example.com');

        $this->assertSame('PUT', $http->requests[0]['method']);
        $this->assertSame(
            'https://api.brevo.com/v3/contacts/ada%2Btest%40example.com',
            $http->requests[0]['url']
        );

        $sent = json_decode((string) $http->requests[0]['body'], true);
        $this->assertArrayNotHasKey('email', $sent);
        $this->assertSame(array('FIRSTNAME' => 'Ada'), $sent['attributes']);

        $this->assertSame('DELETE', $http->requests[1]['method']);
        $this->assertNull($http->requests[1]['body']);
    }

    public function test_brevo_refuses_an_empty_update_before_the_request(): void
    {
        $http   = new RecordingHttp(new HttpResponse(204, ''));
        $client = new BrevoClient(new EmailMarketingSettings(array('brevo_api_key' => 'key-1')), $http);

        try {
            $client->updateContact('ada@example.com', '', '', array(), array());
            $this->fail('Expected an empty-update refusal.');
        } catch (EmailMarketingApiException $e) {
            $this->assertSame('brevo_missing_update_data', $e->errorCode);
        }

        $this->assertCount(0, $http->requests);
    }

    public function test_brevo_adds_and_removes_list_membership(): void
    {
        $http   = new RecordingHttp(array(new HttpResponse(204, ''), new HttpResponse(204, '')));
        $client = new BrevoClient(new EmailMarketingSettings(array('brevo_api_key' => 'key-1')), $http);

        $client->addContactToList(7, 'ada@example.com');
        $client->removeContactFromList(7, 'ada@example.com');

        $this->assertSame(
            'https://api.brevo.com/v3/contacts/lists/7/contacts/add',
            $http->requests[0]['url']
        );
        $this->assertSame(array('emails' => array('ada@example.com')), json_decode((string) $http->requests[0]['body'], true));
        $this->assertSame(
            'https://api.brevo.com/v3/contacts/lists/7/contacts/remove',
            $http->requests[1]['url']
        );
    }

    public function test_mailjet_lists_contacts_with_the_capitalised_limit(): void
    {
        $http = new RecordingHttp(new HttpResponse(200, '{"Data":[],"Count":0,"Total":0}'));
        $client = new MailjetClient(
            new EmailMarketingSettings(
                array('mailjet_api_key' => 'key-1', 'mailjet_api_secret' => 'secret-1')
            ),
            $http
        );

        $client->listContacts(250);

        $this->assertSame('GET', $http->requests[0]['method']);
        $this->assertSame('https://api.mailjet.com/v3/REST/contact?Limit=250', $http->requests[0]['url']);
        $this->assertSame(
            'Basic ' . base64_encode('key-1:secret-1'),
            $http->requests[0]['headers']['authorization']
        );
    }

    public function test_mailjet_creates_a_contact_and_enrols_it_in_the_list(): void
    {
        $http = new RecordingHttp(
            array(
                new HttpResponse(201, '{"Data":[{"ID":9,"Email":"ada@example.com"}]}'),
                new HttpResponse(201, '{"Data":[{"ContactID":9,"ListID":3,"IsActive":true}]}'),
            )
        );
        $client = new MailjetClient(
            new EmailMarketingSettings(
                array('mailjet_api_key' => 'key-1', 'mailjet_api_secret' => 'secret-1')
            ),
            $http
        );

        $payload = $client->createContact('ada@example.com', 'Ada Lovelace', false, 3);

        $this->assertSame(9, $payload['Data'][0]['ID']);
        $this->assertCount(2, $http->requests);

        $this->assertSame('https://api.mailjet.com/v3/REST/contact', $http->requests[0]['url']);
        $this->assertSame(
            array('Email' => 'ada@example.com', 'IsExcluded' => false, 'Name' => 'Ada Lovelace'),
            json_decode((string) $http->requests[0]['body'], true)
        );

        $this->assertSame(
            'https://api.mailjet.com/v3/REST/contactslist/3/managecontact',
            $http->requests[1]['url']
        );
        $this->assertSame(
            array('ContactID' => 9, 'ListID' => 3, 'IsActive' => true),
            json_decode((string) $http->requests[1]['body'], true)
        );
    }

    public function test_mailjet_resolves_then_deletes_a_contact(): void
    {
        $http = new RecordingHttp(
            array(
                new HttpResponse(200, '{"Data":[{"ID":9,"Email":"ada@example.com"}]}'),
                new HttpResponse(204, ''),
            )
        );
        $client = new MailjetClient(
            new EmailMarketingSettings(
                array('mailjet_api_key' => 'key-1', 'mailjet_api_secret' => 'secret-1')
            ),
            $http
        );

        $result = $client->deleteContactByEmail('ada@example.com');

        $this->assertSame(9, $result['contact_id']);
        $this->assertSame(
            'https://api.mailjet.com/v3/REST/contact?Email=ada%40example.com',
            $http->requests[0]['url']
        );
        $this->assertSame('DELETE', $http->requests[1]['method']);
        $this->assertSame('https://api.mailjet.com/v3/REST/contact/9', $http->requests[1]['url']);
    }

    public function test_mailjet_refuses_to_delete_a_missing_contact(): void
    {
        $http = new RecordingHttp(new HttpResponse(200, '{"Data":[],"Count":0}'));
        $client = new MailjetClient(
            new EmailMarketingSettings(
                array('mailjet_api_key' => 'key-1', 'mailjet_api_secret' => 'secret-1')
            ),
            $http
        );

        try {
            $client->deleteContactByEmail('gone@example.com');
            $this->fail('Expected a not-found refusal.');
        } catch (EmailMarketingApiException $e) {
            $this->assertSame('mailjet_contact_not_found', $e->errorCode);
            $this->assertSame(404, $e->statusCode);
        }

        $this->assertCount(1, $http->requests);
    }

    public function test_mailjet_reads_the_error_message_from_its_own_field(): void
    {
        $http = new RecordingHttp(
            new HttpResponse(400, '{"ErrorMessage":"Invalid email address","StatusCode":400}')
        );
        $client = new MailjetClient(
            new EmailMarketingSettings(
                array('mailjet_api_key' => 'key-1', 'mailjet_api_secret' => 'secret-1')
            ),
            $http
        );

        try {
            $client->listContacts(10);
            $this->fail('Expected a request refusal.');
        } catch (EmailMarketingApiException $e) {
            $this->assertSame('Invalid email address', $e->getMessage());
            $this->assertSame('mailjet_invalid_request', $e->errorCode);
        }
    }

    public function test_mailjet_contacts_use_the_eu_host_when_the_region_is_eu(): void
    {
        $http = new RecordingHttp(new HttpResponse(200, '{"Data":[],"Count":0,"Total":0}'));
        $client = new MailjetClient(
            new EmailMarketingSettings(
                array(
                    'mailjet_api_key'    => 'key-1',
                    'mailjet_api_secret' => 'secret-1',
                    'mailjet_region'     => 'eu',
                )
            ),
            $http
        );

        $client->listContactLists(10);

        $this->assertSame(
            'https://api.eu.mailjet.com/v3/REST/contactslist?Limit=10',
            $http->requests[0]['url']
        );
    }

    public function test_brevo_lists_classic_campaigns(): void
    {
        $http   = new RecordingHttp(new HttpResponse(200, '{"campaigns":[{"id":7}],"count":1}'));
        $client = new BrevoClient(new EmailMarketingSettings(array('brevo_api_key' => 'key-1')), $http);

        $payload = $client->listCampaigns(25);

        $this->assertSame(1, $payload['count']);
        $this->assertSame(
            'https://api.brevo.com/v3/emailCampaigns?type=classic&limit=25',
            $http->requests[0]['url']
        );
        $this->assertSame('GET', $http->requests[0]['method']);
    }

    public function test_brevo_fetches_a_campaign_send_report(): void
    {
        $http   = new RecordingHttp(new HttpResponse(200, '{"delivered":10}'));
        $client = new BrevoClient(new EmailMarketingSettings(array('brevo_api_key' => 'key-1')), $http);

        $client->getCampaignReport(42);

        $this->assertSame(
            'https://api.brevo.com/v3/emailCampaigns/42/sendReport',
            $http->requests[0]['url']
        );
    }

    public function test_brevo_aggregated_report_carries_only_the_given_dates(): void
    {
        $http   = new RecordingHttp(array(new HttpResponse(200, '{}'), new HttpResponse(200, '{}')));
        $client = new BrevoClient(new EmailMarketingSettings(array('brevo_api_key' => 'key-1')), $http);

        $client->getAggregatedStatistics('', '');
        $client->getAggregatedStatistics('2026-01-01', '2026-01-31');

        $this->assertSame(
            'https://api.brevo.com/v3/smtp/statistics/aggregatedReport',
            $http->requests[0]['url']
        );
        $this->assertSame(
            'https://api.brevo.com/v3/smtp/statistics/aggregatedReport?startDate=2026-01-01&endDate=2026-01-31',
            $http->requests[1]['url']
        );
    }

    public function test_mailjet_statcounters_use_the_capitalised_counters(): void
    {
        $http = new RecordingHttp(new HttpResponse(200, '{"Data":[],"Count":0}'));
        $client = new MailjetClient(
            new EmailMarketingSettings(
                array('mailjet_api_key' => 'key-1', 'mailjet_api_secret' => 'secret-1')
            ),
            $http
        );

        $client->getCounters('APIKey', 'Message', '1735689600', '2026-01-31');

        $this->assertSame(
            'https://api.mailjet.com/v3/REST/statcounters?CounterSource=APIKey&CounterTiming=Message&FromTS=1735689600&ToTS=2026-01-31',
            $http->requests[0]['url']
        );
    }

    private function message(): TransactionalEmail
    {
        return TransactionalEmail::create(
            new EmailAddress('sender@example.com', 'Sender'),
            array(new EmailAddress('one@example.com')),
            'Hello',
            'Body',
            '',
            array(),
            array(),
            new EmailAddress('reply@example.com')
        );
    }
}

/**
 * A settings store with fixed values.
 */
final class EmailMarketingSettings implements SettingsStoreInterface
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(private readonly array $values = array())
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[ $key ] ?? $default;
    }

    public function all(): array
    {
        return $this->values;
    }

    public function set(string $key, mixed $value): void
    {
    }

    public function delete(string $key): void
    {
    }

    public function getDefaultProvider(): string
    {
        return 'openai';
    }

    public function getDefaultModel(): string
    {
        return 'gpt-4o';
    }

    public function getApiKey(string $provider): ?string
    {
        return null;
    }

    public function getApiBaseUrl(string $provider): ?string
    {
        return null;
    }

    public function getRequestTimeout(): int
    {
        return 30;
    }

    public function isEnabled(string $feature): bool
    {
        return false;
    }
}

/**
 * An HTTP contract double that records every request.
 */
final class RecordingHttp implements HttpClientInterface
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $requests = array();

    private int $cursor = 0;

    /**
     * @param HttpResponse|array<int, HttpResponse> $response One response for every
     *                                                          request, or a queue
     *                                                          whose last entry repeats.
     */
    public function __construct(private readonly HttpResponse|array $response)
    {
    }

    public function send(string $method, string $url, array $headers = array(), ?string $body = null): HttpResponse
    {
        $this->requests[] = array(
            'method'  => $method,
            'url'     => $url,
            'headers' => $headers,
            'body'    => $body,
        );

        if (is_array($this->response)) {
            if (array() === $this->response) {
                return new HttpResponse(200, '');
            }

            $index = min($this->cursor, count($this->response) - 1);
            $this->cursor++;

            return $this->response[ $index ];
        }

        return $this->response;
    }
}
