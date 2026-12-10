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

    public function __construct(private readonly HttpResponse $response)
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

        return $this->response;
    }
}
