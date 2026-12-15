<?php

/**
 * The transactional-email send tools.
 *
 * What is pinned: the argument contract shared by all three providers (subject,
 * at least one valid recipient, a text or HTML body), the sender fallback to
 * the configured address, the named refusal for a Mailjet connection, the
 * Mailgun per-call domain override, and the canonical error envelope for a
 * refused send.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool;

use Nvoos\Core\Domain\Contract\BrevoClientInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\MailgunClientInterface;
use Nvoos\Core\Domain\Contract\MailjetClientInterface;
use Nvoos\Core\Domain\Entity\EmailAddress;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;
use Nvoos\Core\Tool\EmailMarketing\SendBrevoEmailTool;
use Nvoos\Core\Tool\EmailMarketing\SendMailgunEmailTool;
use Nvoos\Core\Tool\EmailMarketing\SendMailjetEmailTool;
use PHPUnit\Framework\TestCase;

final class EmailMarketingSendToolsTest extends TestCase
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

    public function test_brevo_sends_the_validated_message(): void
    {
        $client = $this->brevoClient();
        $tool   = new SendBrevoEmailTool($this->errors, $client);

        $result = $tool->execute(
            array(
                'subject' => 'Hello',
                'to'      => array('one@example.com', array('email' => 'two@example.com', 'name' => 'Two')),
                'html'    => '<p>Body</p>',
                'tags'    => array('welcome'),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('brevo', $result['data']['provider']);
        $this->assertSame('msg-1', $result['data']['message_id']);
        $this->assertSame(array('one@example.com', 'two@example.com'), $result['data']['accepted']);

        $sent = $client->sent[0];
        $this->assertSame('Hello', $sent->subject);
        $this->assertSame('<p>Body</p>', $sent->html);
        $this->assertSame(array('welcome'), $sent->tags);
        $this->assertCount(2, $sent->to);
        $this->assertSame('two@example.com', $sent->to[1]->email);
        $this->assertSame('Two', $sent->to[1]->name);
    }

    public function test_the_configured_sender_is_used_when_no_override_is_given(): void
    {
        $client = $this->brevoClient();
        $tool   = new SendBrevoEmailTool($this->errors, $client);

        $tool->execute(
            array('subject' => 'Hello', 'to' => array('one@example.com'), 'text' => 'Body'),
            self::CONTEXT
        );

        $this->assertSame('configured@example.com', $client->sent[0]->from->email);
        $this->assertSame('Configured', $client->sent[0]->from->name);
    }

    public function test_an_invalid_recipient_is_a_validation_error(): void
    {
        $tool = new SendBrevoEmailTool($this->errors, $this->brevoClient());

        $result = $tool->execute(
            array('subject' => 'Hello', 'to' => array('not-an-address'), 'text' => 'Body'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('to', $result['error']['data']);
    }

    public function test_a_missing_body_is_a_validation_error(): void
    {
        $tool = new SendBrevoEmailTool($this->errors, $this->brevoClient());

        $result = $tool->execute(
            array('subject' => 'Hello', 'to' => array('one@example.com')),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_a_missing_subject_is_a_validation_error(): void
    {
        $tool = new SendBrevoEmailTool($this->errors, $this->brevoClient());

        $result = $tool->execute(
            array('to' => array('one@example.com'), 'text' => 'Body'),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_an_invalid_from_override_is_a_validation_error(): void
    {
        $tool = new SendBrevoEmailTool($this->errors, $this->brevoClient());

        $result = $tool->execute(
            array(
                'subject'    => 'Hello',
                'to'         => array('one@example.com'),
                'text'       => 'Body',
                'from_email' => 'not-an-address',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('from_email', $result['error']['data']);
    }

    public function test_a_refused_send_keeps_the_provider_code_and_status(): void
    {
        $client = $this->brevoClient(
            null,
            new EmailMarketingApiException('The API key is not valid.', 'brevo_unauthorized', 401)
        );
        $tool = new SendBrevoEmailTool($this->errors, $client);

        $result = $tool->execute(
            array('subject' => 'Hello', 'to' => array('one@example.com'), 'text' => 'Body'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('brevo_unauthorized', $result['error']['code']);
        $this->assertSame(401, $result['error']['data']['status']);
    }

    public function test_a_named_mailjet_connection_is_refused_by_name(): void
    {
        $tool = new SendMailjetEmailTool($this->errors, $this->mailjetClient());

        $result = $tool->execute(
            array(
                'subject'       => 'Hello',
                'to'            => array('one@example.com'),
                'text'          => 'Body',
                'connection_id' => 'conn_1',
            ),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('mailjet_connections_unsupported', $result['error']['code']);
        $this->assertSame(501, $result['error']['data']['status']);
    }

    public function test_mailjet_reports_per_recipient_rejections(): void
    {
        $client = $this->mailjetClient(
            new EmailSendResult(
                'mailjet',
                'mj-1',
                array('one@example.com'),
                array(array('email' => 'two@example.com', 'reason' => 'blocked'))
            )
        );
        $tool = new SendMailjetEmailTool($this->errors, $client);

        $result = $tool->execute(
            array(
                'subject' => 'Hello',
                'to'      => array('one@example.com', 'two@example.com'),
                'text'    => 'Body',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(array('one@example.com'), $result['data']['accepted']);
        $this->assertSame('two@example.com', $result['data']['rejected'][0]['email']);
        		$this->assertSame('Mailjet accepted the message for 1 recipient.', $result['message']);
    }

    public function test_mailgun_uses_the_domain_override_for_one_call(): void
    {
        $client = $this->mailgunClient();
        $tool   = new SendMailgunEmailTool($this->errors, $client);

        $tool->execute(
            array(
                'subject' => 'Hello',
                'to'      => array('one@example.com'),
                'text'    => 'Body',
                'domain'  => 'mail.example.com',
            ),
            self::CONTEXT
        );

        $this->assertSame('mail.example.com', $client->viaDomain[0]);
        $this->assertCount(0, $client->plain);
    }

    public function test_mailgun_uses_the_configured_domain_without_an_override(): void
    {
        $client = $this->mailgunClient();
        $tool   = new SendMailgunEmailTool($this->errors, $client);

        $tool->execute(
            array('subject' => 'Hello', 'to' => array('one@example.com'), 'text' => 'Body'),
            self::CONTEXT
        );

        $this->assertCount(1, $client->plain);
        $this->assertCount(0, $client->viaDomain);
    }

    public function test_all_three_tools_require_the_enforced_capability(): void
    {
        $this->assertSame('manage_options', (new SendBrevoEmailTool($this->errors, $this->brevoClient()))->getRequiredCapability());
        $this->assertSame('manage_options', (new SendMailjetEmailTool($this->errors, $this->mailjetClient()))->getRequiredCapability());
        $this->assertSame('manage_options', (new SendMailgunEmailTool($this->errors, $this->mailgunClient()))->getRequiredCapability());
    }

    private function brevoClient(?EmailSendResult $result = null, ?\Throwable $throw = null): BrevoClientInterface
    {
        return new class ($result, $throw) implements BrevoClientInterface {
            /** @var list<TransactionalEmail> */
            public array $sent = array();

            public function __construct(
                private readonly ?EmailSendResult $result,
                private readonly ?\Throwable $throw,
            ) {
            }

            public function provider(): string
            {
                return 'brevo';
            }

            public function defaultSender(): ?EmailAddress
            {
                return new EmailAddress('configured@example.com', 'Configured');
            }

            public function send(TransactionalEmail $email): EmailSendResult
            {
                $this->sent[] = $email;

                if (null !== $this->throw) {
                    throw $this->throw;
                }

                return $this->result ?? new EmailSendResult('brevo', 'msg-1', array('one@example.com', 'two@example.com'));
            }
        };
    }

    private function mailjetClient(?EmailSendResult $result = null): MailjetClientInterface
    {
        return new class ($result) implements MailjetClientInterface {
            public function __construct(private readonly ?EmailSendResult $result)
            {
            }

            public function provider(): string
            {
                return 'mailjet';
            }

            public function defaultSender(): ?EmailAddress
            {
                return new EmailAddress('configured@example.com', 'Configured');
            }

            public function send(TransactionalEmail $email): EmailSendResult
            {
                return $this->result ?? new EmailSendResult('mailjet', 'mj-1', array('one@example.com'));
            }
        };
    }

    private function mailgunClient(): MailgunClientInterface
    {
        return new class implements MailgunClientInterface {
            /** @var list<TransactionalEmail> */
            public array $plain = array();

            /** @var list<string> */
            public array $viaDomain = array();

            public function provider(): string
            {
                return 'mailgun';
            }

            public function defaultSender(): ?EmailAddress
            {
                return new EmailAddress('configured@example.com', 'Configured');
            }

            public function send(TransactionalEmail $email): EmailSendResult
            {
                $this->plain[] = $email;

                return new EmailSendResult('mailgun', 'mg-1', array('one@example.com'));
            }

            public function sendViaDomain(TransactionalEmail $email, string $domain): EmailSendResult
            {
                $this->viaDomain[] = $domain;

                return new EmailSendResult('mailgun', 'mg-1', array('one@example.com'));
            }
        };
    }
}
