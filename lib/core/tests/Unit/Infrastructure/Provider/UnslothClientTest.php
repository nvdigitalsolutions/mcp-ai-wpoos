<?php

/**
 * Tests for UnslothClient — local AI provider with a required API key.
 *
 * @package Nvoos\Core\Tests
 * @since   3.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Provider;

use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Infrastructure\Provider\UnslothClient;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use Nvoos\Core\Tests\Support\RecordingHttp;
use PHPUnit\Framework\TestCase;

final class UnslothClientTest extends TestCase
{
    private function settingsMock(
        string $key = 'sk-unsloth-test',
        ?string $baseUrl = '',
        string $modelSetting = '',
    ): SettingsStoreInterface {
        $settings = $this->createMock(SettingsStoreInterface::class);
        $settings->method('getApiKey')->with('unsloth')->willReturn($key);
        $settings->method('getApiBaseUrl')->with('unsloth')->willReturn($baseUrl);
        $settings->method('getDefaultModel')->willReturn('gpt-4o');
        $settings->method('get')->willReturnCallback(
            static fn (string $name, mixed $default = null): mixed => 'unsloth_model' === $name
                ? $modelSetting
                : $default
        );
        $settings->method('getRequestTimeout')->willReturn(120);

        return $settings;
    }

    private function okResponse(): HttpResponse
    {
        return new HttpResponse(200, (string) json_encode(array(
            'id'      => 'chatcmpl-unsloth',
            'object'  => 'chat.completion',
            'model'   => 'default',
            'choices' => array(
                array(
                    'index'         => 0,
                    'message'       => array( 'role' => 'assistant', 'content' => 'Hello from Unsloth.' ),
                    'finish_reason' => 'stop',
                ),
            ),
        )));
    }

    public function testProviderSlugIsUnsloth(): void
    {
        $client = new UnslothClient($this->settingsMock(), new RecordingHttp(), new ArrayErrorFactory());

        $this->assertSame('unsloth', $client->getProviderSlug());
    }

    public function testMissingApiKeyReturnsErrorForChatStreamConnectivityListModels(): void
    {
        $http   = new RecordingHttp();
        $client = new UnslothClient($this->settingsMock(''), $http, new ArrayErrorFactory());

        $chat = $client->chat(array( array( 'role' => 'user', 'content' => 'Hi' ) ));
        $this->assertSame('missing_api_key', $chat['error']['code'] ?? null);

        $stream = $client->stream(array( array( 'role' => 'user', 'content' => 'Hi' ) ));
        $this->assertSame('missing_api_key', $stream['error']['code'] ?? null);

        $list = $client->listModels();
        $this->assertSame('missing_api_key', $list['error']['code'] ?? null);

        $connectivity = $client->connectivity();
        $this->assertTrue($connectivity->attempted);
        $this->assertFalse($connectivity->ok);
        $this->assertNull($connectivity->status);

        $this->assertCount(0, $http->requests);
    }

    /**
     * @return array<string, array{0: ?string, 1: string}>
     */
    public static function baseUrlProvider(): array
    {
        return array(
            'root'             => array( 'http://127.0.0.1:8888', 'http://127.0.0.1:8888/v1/chat/completions' ),
            'root trailing'    => array( 'http://127.0.0.1:8888/', 'http://127.0.0.1:8888/v1/chat/completions' ),
            'v1'               => array( 'http://127.0.0.1:8888/v1', 'http://127.0.0.1:8888/v1/chat/completions' ),
            'v1 trailing'      => array( 'http://127.0.0.1:8888/v1/', 'http://127.0.0.1:8888/v1/chat/completions' ),
            'tunnel root'      => array(
                'https://abc.trycloudflare.com',
                'https://abc.trycloudflare.com/v1/chat/completions',
            ),
            'empty fallback'   => array( '', 'http://localhost:8888/v1/chat/completions' ),
            'null fallback'    => array( null, 'http://localhost:8888/v1/chat/completions' ),
        );
    }

    /**
     * @dataProvider baseUrlProvider
     */
    public function testBaseUrlNormalisation(?string $configured, string $expectedUrl): void
    {
        $http   = new RecordingHttp(array( $this->okResponse() ));
        $client = new UnslothClient(
            $this->settingsMock('sk-unsloth-test', $configured),
            $http,
            new ArrayErrorFactory()
        );

        $client->chat(
            array( array( 'role' => 'user', 'content' => 'Hi' ) ),
            array( 'model' => 'default' ),
        );

        $this->assertSame($expectedUrl, $http->requests[0]['url']);
    }

    public function testChatPayloadContainsEnableToolsFalseAndNoServerToolKeys(): void
    {
        $http   = new RecordingHttp(array( $this->okResponse() ));
        $client = new UnslothClient($this->settingsMock(), $http, new ArrayErrorFactory());

        $result = $client->chat(
            array( array( 'role' => 'user', 'content' => 'Hi' ) ),
            array(
                'model'       => 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
                'temperature' => 0.2,
            ),
        );

        $this->assertIsArray($result);

        $request = $http->requests[0];
        $payload = json_decode((string) $request['body'], true);

        $this->assertSame('POST', $request['method']);
        $this->assertSame('unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL', $payload['model']);
        $this->assertFalse($payload['enable_tools']);
        $this->assertArrayNotHasKey('enabled_tools', $payload);
        $this->assertArrayNotHasKey('session_id', $payload);
        $this->assertArrayNotHasKey('enable_thinking', $payload);
        $this->assertSame('Bearer sk-unsloth-test', $request['headers']['Authorization']);
        $this->assertSame('application/json', $request['headers']['Content-Type']);
    }

    public function testThinkingModeAndServerToolsOptions(): void
    {
        $http   = new RecordingHttp(array( $this->okResponse(), $this->okResponse(), $this->okResponse() ));
        $client = new UnslothClient($this->settingsMock(), $http, new ArrayErrorFactory());

        $client->chat(
            array( array( 'role' => 'user', 'content' => 'Hi' ) ),
            array( 'model' => 'm', 'thinking_mode' => 'on' ),
        );
        $payload = json_decode((string) $http->requests[0]['body'], true);
        $this->assertTrue($payload['enable_thinking']);
        $this->assertFalse($payload['enable_tools']);

        $client->chat(
            array( array( 'role' => 'user', 'content' => 'Hi' ) ),
            array( 'model' => 'm', 'thinking_mode' => 'off' ),
        );
        $payload = json_decode((string) $http->requests[1]['body'], true);
        $this->assertFalse($payload['enable_thinking']);

        $client->chat(
            array( array( 'role' => 'user', 'content' => 'Hi' ) ),
            array( 'model' => 'm', 'thinking_mode' => 'auto' ),
        );
        $payload = json_decode((string) $http->requests[2]['body'], true);
        $this->assertArrayNotHasKey('enable_thinking', $payload);

        $http2   = new RecordingHttp(array( $this->okResponse() ));
        $client2 = new UnslothClient($this->settingsMock(), $http2, new ArrayErrorFactory());
        $client2->chat(
            array( array( 'role' => 'user', 'content' => 'Hi' ) ),
            array(
                'model'               => 'm',
                'thinking_mode'       => 'on',
                'enable_thinking'     => false,
                'enable_server_tools' => true,
            ),
        );
        $payload = json_decode((string) $http2->requests[0]['body'], true);
        $this->assertFalse($payload['enable_thinking']);
        $this->assertTrue($payload['enable_tools']);
    }

    public function testModelResolution(): void
    {
        $http   = new RecordingHttp(array( $this->okResponse(), $this->okResponse() ));
        $client = new UnslothClient(
            $this->settingsMock('sk-unsloth-test', '', 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL'),
            $http,
            new ArrayErrorFactory()
        );

        $client->chat(array( array( 'role' => 'user', 'content' => 'Hi' ) ));
        $this->assertSame(
            'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
            json_decode((string) $http->requests[0]['body'], true)['model']
        );

        $client->chat(
            array( array( 'role' => 'user', 'content' => 'Hi' ) ),
            array( 'model' => 'explicit/model:q4' )
        );
        $this->assertSame(
            'explicit/model:q4',
            json_decode((string) $http->requests[1]['body'], true)['model']
        );

        $http2   = new RecordingHttp(array( $this->okResponse() ));
        $client2 = new UnslothClient($this->settingsMock('sk-unsloth-test', '', ''), $http2, new ArrayErrorFactory());
        $client2->chat(array( array( 'role' => 'user', 'content' => 'Hi' ) ));
        $this->assertSame('default', json_decode((string) $http2->requests[0]['body'], true)['model']);
    }

    public function testStreamUsesSse(): void
    {
        $sse = "data: {\"choices\":[{\"delta\":{\"content\":\"Hel\"}}]}\n\n"
            . "data: {\"choices\":[{\"delta\":{\"content\":\"lo\"},\"finish_reason\":\"stop\"}]}\n\n"
            . "data: [DONE]\n\n";

        $http   = new RecordingHttp(array( new HttpResponse(200, $sse) ));
        $client = new UnslothClient($this->settingsMock(), $http, new ArrayErrorFactory());
        $chunks = array();

        $result = $client->stream(
            array( array( 'role' => 'user', 'content' => 'Hi' ) ),
            array( 'model' => 'default' ),
            static function (string $chunk) use (&$chunks): void {
                $chunks[] = $chunk;
            }
        );

        $this->assertIsArray($result);
        $this->assertSame('Hello', $result['choices'][0]['message']['content']);
        $this->assertSame(array( 'Hel', 'lo' ), $chunks);

        $payload = json_decode((string) $http->requests[0]['body'], true);
        $this->assertTrue($payload['stream']);
        $this->assertFalse($payload['enable_tools']);
    }

    public function testListModelsSendsAuthHeaderAndParsesIds(): void
    {
        $body = (string) json_encode(array(
            'object' => 'list',
            'data'   => array(
                array( 'id' => 'unsloth/Qwen4-35B-A3B-GGUF' ),
                array( 'id' => 'gemma-4-26B-A4B-it-GGUF' ),
            ),
        ));
        $http   = new RecordingHttp(array( new HttpResponse(200, $body) ));
        $client = new UnslothClient(
            $this->settingsMock('sk-unsloth-test', 'http://127.0.0.1:8888/v1'),
            $http,
            new ArrayErrorFactory()
        );

        $models = $client->listModels();

        $this->assertSame(
            array( 'gemma-4-26B-A4B-it-GGUF', 'unsloth/Qwen4-35B-A3B-GGUF' ),
            $models
        );

        $request = $http->requests[0];
        $this->assertSame('GET', $request['method']);
        $this->assertSame('http://127.0.0.1:8888/v1/models', $request['url']);
        $this->assertSame('Bearer sk-unsloth-test', $request['headers']['Authorization']);
    }

    public function test401MapsToError(): void
    {
        $http   = new RecordingHttp(array(
            new HttpResponse(401, '{"error":{"message":"Invalid API key"}}'),
            new HttpResponse(401, '{"error":{"message":"Invalid API key"}}'),
        ));
        $client = new UnslothClient($this->settingsMock(), $http, new ArrayErrorFactory());

        $result = $client->chat(array( array( 'role' => 'user', 'content' => 'Hi' ) ));
        $this->assertSame('unsloth_unauthorized', $result['error']['code'] ?? null);

        $connectivity = $client->connectivity();
        $this->assertTrue($connectivity->attempted);
        $this->assertFalse($connectivity->ok);
        $this->assertSame(401, $connectivity->status);
    }
}
