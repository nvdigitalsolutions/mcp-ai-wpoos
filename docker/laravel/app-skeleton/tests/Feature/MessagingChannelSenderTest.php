<?php

namespace Tests\Feature;

use App\Support\Messaging\ChannelSender;
use App\Support\Messaging\OutboundMessage;
use Tests\Support\FakeHttpClient;
use Tests\TestCase;

/**
 * The channel sender and its three providers (WhatsApp, Brevo, notify.lk).
 *
 * The rules worth pinning:
 *
 *  1. Each provider normalises the recipient to the provider's format
 *     (WhatsApp and notify.lk strip the `+`; Brevo validates the address).
 *  2. Each provider knows its own auth scheme — WhatsApp is Bearer, Brevo is
 *     the `api-key` header, notify.lk is form fields. The sender never does.
 *  3. Missing credentials are a message, not a transport call.
 *  4. Success signals differ: WhatsApp and Brevo are HTTP-status based,
 *     notify.lk is a `status` field in the body.
 */
final class MessagingChannelSenderTest extends TestCase
{
    public function test_supports_the_three_channel_types(): void
    {
        $sender = new ChannelSender(new FakeHttpClient());

        $this->assertTrue($sender->supports('whatsapp'));
        $this->assertTrue($sender->supports('brevo'));
        $this->assertTrue($sender->supports('notify_lk'));
        $this->assertFalse($sender->supports('wordpress'));
        $this->assertFalse($sender->supports('mailjet_mcp'));
    }

    public function test_whatsapp_sends_the_meta_payload_and_returns_the_message_id(): void
    {
        $http = (new FakeHttpClient())->queue(200, ['messages' => [['id' => 'wamid.123']]]);

        $result = (new ChannelSender($http))->send('whatsapp', new OutboundMessage(
            to: '+94 77 123 4567',
            body: 'Game on Wednesday 7pm?',
        ), [
            'access_token' => 'wa-token',
            'phone_number_id' => '123456789012345',
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('wamid.123', $result['provider_message_id']);

        $this->assertSame('POST', $http->requests[0]['method']);
        $this->assertSame(
            'https://graph.facebook.com/v21.0/123456789012345/messages',
            $http->requests[0]['url'],
        );
        $this->assertSame('Bearer wa-token', $http->requests[0]['headers']['Authorization']);

        $payload = $http->bodyAt(0);
        $this->assertSame('whatsapp', $payload['messaging_product']);
        $this->assertSame('94771234567', $payload['to']);
        $this->assertSame('text', $payload['type']);
        $this->assertSame('Game on Wednesday 7pm?', $payload['text']['body']);
    }

    public function test_whatsapp_missing_token_is_a_message_not_a_call(): void
    {
        $http = new FakeHttpClient();

        $result = (new ChannelSender($http))->send('whatsapp', new OutboundMessage(
            to: '94771234567',
            body: 'hi',
        ), ['phone_number_id' => '123']);

        $this->assertFalse($result['success']);
        $this->assertSame([], $http->requests);
    }

    public function test_whatsapp_sends_a_template_payload_with_components(): void
    {
        $http = (new FakeHttpClient())->queue(200, ['messages' => [['id' => 'wamid.tpl']]]);

        $result = (new ChannelSender($http))->send('whatsapp', new OutboundMessage(
            to: '+94 77 123 4567',
            body: '',
            template: [
                'name' => 'courtmatch_invite',
                'language' => 'en_US',
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => 'Wednesday 7pm'],
                            ['type' => 'text', 'text' => 'https://courtmatch.test/g/01JABC'],
                        ],
                    ],
                ],
            ],
        ), [
            'access_token' => 'wa-token',
            'phone_number_id' => '123456789012345',
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('wamid.tpl', $result['provider_message_id']);

        $payload = $http->bodyAt(0);
        $this->assertSame('template', $payload['type']);
        $this->assertSame('94771234567', $payload['to']);
        $this->assertSame('courtmatch_invite', $payload['template']['name']);
        $this->assertSame('en_US', $payload['template']['language']['code']);
        $this->assertSame('text', $payload['template']['components'][0]['parameters'][0]['type']);
    }

    public function test_whatsapp_template_requires_a_name(): void
    {
        $http = new FakeHttpClient();

        $result = (new ChannelSender($http))->send('whatsapp', new OutboundMessage(
            to: '94771234567',
            body: '',
            template: ['language' => 'en_US'],
        ), [
            'access_token' => 'wa-token',
            'phone_number_id' => '123456789012345',
        ]);

        $this->assertFalse($result['success']);
        $this->assertSame([], $http->requests);
    }

    public function test_brevo_sends_the_api_key_header_and_parses_the_message_id(): void
    {
        $http = (new FakeHttpClient())->queue(201, ['messageId' => '<abc@brevo>']);

        $result = (new ChannelSender($http))->send('brevo', new OutboundMessage(
            to: 'player@example.com',
            subject: 'Court booked',
            body: 'Wednesday 7pm — reply YES',
            htmlBody: '<p>Wednesday 7pm — reply YES</p>',
            fromEmail: 'game@example.com',
            fromName: 'CourtMatch',
        ), ['api_key' => 'xkeysib-secret']);

        $this->assertTrue($result['success']);
        $this->assertSame('<abc@brevo>', $result['provider_message_id']);

        $this->assertSame('POST', $http->requests[0]['method']);
        $this->assertSame('https://api.brevo.com/v3/smtp/email', $http->requests[0]['url']);
        $this->assertSame('xkeysib-secret', $http->requests[0]['headers']['api-key']);

        $payload = $http->bodyAt(0);
        $this->assertSame('game@example.com', $payload['sender']['email']);
        $this->assertSame('CourtMatch', $payload['sender']['name']);
        $this->assertSame('player@example.com', $payload['to'][0]['email']);
        $this->assertSame('Court booked', $payload['subject']);
        $this->assertSame('Wednesday 7pm — reply YES', $payload['textContent']);
        $this->assertSame('<p>Wednesday 7pm — reply YES</p>', $payload['htmlContent']);
    }

    public function test_brevo_falls_back_to_the_connection_sender(): void
    {
        $http = (new FakeHttpClient())->queue(201, ['messageId' => '<abc@brevo>']);

        $result = (new ChannelSender($http))->send('brevo', new OutboundMessage(
            to: 'player@example.com',
            subject: 'Court booked',
            body: 'hi',
        ), ['api_key' => 'xkeysib-secret', 'from_email' => 'game@example.com', 'from_name' => 'CourtMatch']);

        $this->assertTrue($result['success']);
        $this->assertSame('game@example.com', $http->bodyAt(0)['sender']['email']);
    }

    public function test_brevo_missing_subject_is_a_message_not_a_call(): void
    {
        $http = new FakeHttpClient();

        $result = (new ChannelSender($http))->send('brevo', new OutboundMessage(
            to: 'player@example.com',
            body: 'hi',
        ), ['api_key' => 'xkeysib-secret']);

        $this->assertFalse($result['success']);
        $this->assertSame([], $http->requests);
    }

    public function test_notifylk_sends_form_fields_and_decodes_the_status(): void
    {
        $http = (new FakeHttpClient())->queue(200, ['status' => 'success', 'data' => 'Sent']);

        $result = (new ChannelSender($http))->send('notify_lk', new OutboundMessage(
            to: '+94 77 123 4567',
            body: 'Court 7pm — reply YES',
        ), [
            'user_id' => '12345',
            'api_key' => 'nlk-secret',
            'sender_id' => 'CourtMatch',
        ]);

        $this->assertTrue($result['success']);

        $this->assertSame('POST', $http->requests[0]['method']);
        $this->assertSame('https://app.notify.lk/api/v1/send', $http->requests[0]['url']);
        $this->assertSame('application/x-www-form-urlencoded', $http->requests[0]['headers']['Content-Type']);

        parse_str($http->rawBodyAt(0), $form);
        $this->assertSame('12345', $form['user_id']);
        $this->assertSame('nlk-secret', $form['api_key']);
        $this->assertSame('CourtMatch', $form['sender_id']);
        $this->assertSame('94771234567', $form['to']);
        $this->assertSame('Court 7pm — reply YES', $form['message']);
    }

    public function test_notifylk_rejects_a_non_success_status(): void
    {
        $http = (new FakeHttpClient())->queue(200, ['status' => 'error', 'data' => 'Bad credentials']);

        $result = (new ChannelSender($http))->send('notify_lk', new OutboundMessage(
            to: '94771234567',
            body: 'hi',
        ), ['user_id' => '12345', 'api_key' => 'wrong', 'sender_id' => 'CourtMatch']);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('non-success', $result['message']);
    }

    public function test_notifylk_missing_credentials_is_a_message_not_a_call(): void
    {
        $http = new FakeHttpClient();

        $result = (new ChannelSender($http))->send('notify_lk', new OutboundMessage(
            to: '94771234567',
            body: 'hi',
        ), ['user_id' => '12345']);

        $this->assertFalse($result['success']);
        $this->assertSame([], $http->requests);
    }

    public function test_an_unknown_connection_type_is_an_error(): void
    {
        $http = new FakeHttpClient();

        $result = (new ChannelSender($http))->send('wordpress', new OutboundMessage(
            to: 'x',
            body: 'hi',
        ), []);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('wordpress', $result['message']);
        $this->assertSame([], $http->requests);
    }
}
