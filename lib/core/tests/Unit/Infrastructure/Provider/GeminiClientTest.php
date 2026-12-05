<?php

/**
 * Tests for GeminiClient — validates the non-OpenAI-compatible provider pattern.
 *
 * @package Nvoos\Core\Tests
 * @since   1.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Provider;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Infrastructure\Provider\GeminiClient;
use PHPUnit\Framework\TestCase;

final class GeminiClientTest extends TestCase
{
    private SettingsStoreInterface $settings;
    private HttpClientInterface $httpClient;
    private ErrorFactoryInterface $errorFactory;
    private GeminiClient $client;

    protected function setUp(): void
    {
        $this->settings     = $this->createMock(SettingsStoreInterface::class);
        $this->httpClient   = $this->createMock(HttpClientInterface::class);
        $this->errorFactory = $this->createMock(ErrorFactoryInterface::class);

        $this->settings->method('getApiKey')
            ->with('gemini')
            ->willReturn('AIza-test-key');

        $this->settings->method('getApiBaseUrl')
            ->with('gemini')
            ->willReturn('');

        $this->settings->method('getDefaultModel')
            ->willReturn('gemini-2.0-flash');

        $this->client = new GeminiClient(
            $this->settings,
            $this->httpClient,
            $this->errorFactory,
        );
    }

    public function testGetProviderSlug(): void
    {
        $this->assertSame('gemini', $this->client->getProviderSlug());
    }

    public function testChatReturnsErrorWhenApiKeyMissing(): void
    {
        $settings = $this->createMock(SettingsStoreInterface::class);
        $settings->method('getApiKey')->with('gemini')->willReturn('');
        $settings->method('getApiBaseUrl')->willReturn('');

        $expectedError = array(
            'success' => false,
            'error'   => array(
                'code'    => 'missing_api_key',
                'message' => 'No Gemini API key has been configured.',
            ),
        );

        $this->errorFactory->method('create')
            ->willReturn($expectedError);

        $client = new GeminiClient($settings, $this->httpClient, $this->errorFactory);
        $result = $client->chat(array(), array());

        $this->assertSame($expectedError, $result);
    }

    public function testChatSendsCorrectRequestToGemini(): void
    {
        $response = new HttpResponse(200, json_encode(array(
            'candidates' => array(
                array(
                    'content' => array(
                        'parts' => array(
                            array( 'text' => 'Hello from Gemini!' ),
                        ),
                    ),
                    'finishReason' => 'STOP',
                ),
            ),
            'usageMetadata' => array(
                'promptTokenCount'     => 10,
                'candidatesTokenCount' => 5,
                'totalTokenCount'      => 15,
            ),
        )) ?: '');

        $this->httpClient->expects($this->once())
            ->method('send')
            ->with(
                'POST',
                $this->stringContains('generativelanguage.googleapis.com'),
                $this->anything(),
                $this->anything(),
            )
            ->willReturn($response);

        $result = $this->client->chat(
            array( array( 'role' => 'user', 'content' => 'Hello' ) ),
            array( 'model' => 'gemini-2.0-flash' ),
        );

        $this->assertIsArray($result);
        $this->assertSame('gemini-2.0-flash', $result['model']);
        $this->assertSame('chat.completion', $result['object']);
        $this->assertSame(
            'Hello from Gemini!',
            $result['choices'][0]['message']['content'],
        );
    }

    /**
     * `inlineData` carries bytes and nothing else, so the declared media type is
     * the only evidence of what they are. This answered `image/jpeg` for every
     * image regardless of what the data URI said, which mislabels every PNG and
     * WebP — and the old pattern could not match `image/svg+xml` at all.
     */
    public function testChatLabelsAnInlineImageWithItsDeclaredMediaType(): void
    {
        $captured = '';

        $this->httpClient->method('send')->willReturnCallback(
            static function (string $method, string $url, array $headers = array(), ?string $body = null) use (&$captured): HttpResponse {
                $captured = (string) $body;

                return new HttpResponse(200, '{"candidates":[{"content":{"parts":[{"text":"ok"}]}}]}');
            }
        );

        $cases = array(
            'data:image/png;base64,AAAA'       => array( 'image/png', 'AAAA' ),
            'data:image/webp;base64,BBBB'      => array( 'image/webp', 'BBBB' ),
            'data:image/svg+xml;base64,CCCC'   => array( 'image/svg+xml', 'CCCC' ),
        );

        foreach ($cases as $uri => [$mime, $data]) {
            $this->client->chat(
                array(
                    array(
                        'role'    => 'user',
                        'content' => array(
                            array( 'type' => 'text', 'text' => 'What is this?' ),
                            array( 'type' => 'image_url', 'image_url' => array( 'url' => $uri ) ),
                        ),
                    ),
                ),
                array( 'model' => 'gemini-2.0-flash' ),
            );

            $payload = \json_decode($captured, true);
            $part    = $payload['contents'][0]['parts'][1]['inlineData'] ?? array();

            $this->assertSame($mime, $part['mimeType'] ?? null, "Wrong media type for {$uri}");
            $this->assertSame($data, $part['data'] ?? null, "Wrong payload for {$uri}");
        }
    }

    public function testChatNormalizesGeminiFinishReason(): void
    {
        $response = new HttpResponse(200, json_encode(array(
            'candidates' => array(
                array(
                    'content' => array(
                        'parts' => array( array( 'text' => 'Truncated.' ) ),
                    ),
                    'finishReason' => 'MAX_TOKENS',
                ),
            ),
        )) ?: '');

        $this->httpClient->method('send')->willReturn($response);

        $result = $this->client->chat(
            array( array( 'role' => 'user', 'content' => 'Long prompt' ) ),
            array( 'model' => 'gemini-2.0-flash' ),
        );

        $this->assertSame('length', $result['choices'][0]['finish_reason']);
    }

    public function testChatNormalizesGeminiSafetyFinishReason(): void
    {
        $response = new HttpResponse(200, json_encode(array(
            'candidates' => array(
                array(
                    'content' => array(
                        'parts' => array( array( 'text' => '' ) ),
                    ),
                    'finishReason' => 'SAFETY',
                ),
            ),
        )) ?: '');

        $this->httpClient->method('send')->willReturn($response);

        $result = $this->client->chat(
            array( array( 'role' => 'user', 'content' => 'Hi' ) ),
            array( 'model' => 'gemini-2.0-flash' ),
        );

        $this->assertSame('content_filter', $result['choices'][0]['finish_reason']);
    }

    public function testChatExtractsSystemInstruction(): void
    {
        $response = new HttpResponse(200, json_encode(array(
            'candidates' => array(
                array(
                    'content' => array(
                        'parts' => array( array( 'text' => 'I am polite.' ) ),
                    ),
                    'finishReason' => 'STOP',
                ),
            ),
        )) ?: '');

        $this->httpClient->method('send')->willReturn($response);

        $result = $this->client->chat(
            array(
                array( 'role' => 'system', 'content' => 'Be polite.' ),
                array( 'role' => 'user', 'content' => 'Hi' ),
            ),
            array( 'model' => 'gemini-2.0-flash' ),
        );

        $this->assertSame('I am polite.', $result['choices'][0]['message']['content']);
    }

    public function testChatHandlesHttpError(): void
    {
        $response = new HttpResponse(500, json_encode(array(
            'error' => array( 'message' => 'Backend error.' ),
        )) ?: '');

        $expectedError = array(
            'success' => false,
            'error'   => array(
                'code'    => 'http_500',
                'message' => 'Backend error.',
            ),
        );

        $this->httpClient->method('send')->willReturn($response);
        $this->errorFactory->method('create')->willReturn($expectedError);

        $result = $this->client->chat(
            array( array( 'role' => 'user', 'content' => 'Hi' ) ),
            array( 'model' => 'gemini-2.0-flash' ),
        );

        $this->assertSame($expectedError, $result);
    }

    public function testListModelsReturnsGeminiModels(): void
    {
        $response = new HttpResponse(200, json_encode(array(
            'models' => array(
                array( 'name' => 'models/gemini-2.0-flash' ),
                array( 'name' => 'models/gemini-2.0-pro' ),
                array( 'name' => 'models/gemini-1.5-pro' ),
            ),
        )) ?: '');

        $this->httpClient->method('send')->willReturn($response);

        $result = $this->client->listModels();

        $this->assertIsArray($result);
        $this->assertContains('gemini-2.0-flash', $result);
        $this->assertContains('gemini-2.0-pro', $result);
        $this->assertContains('gemini-1.5-pro', $result);
    }

    public function testListModelsReturnsEmptyArrayOnNonJsonResponse(): void
    {
        // GeminiClient::listModels() returns [] when the response body is not
        // valid JSON with a 'models' key (e.g., HTTP 403 errors). Only
        // exceptions from HttpClientInterface::send() produce error objects.
        $response = new HttpResponse(403, 'Forbidden');

        $this->httpClient->method('send')->willReturn($response);

        $result = $this->client->listModels();

        $this->assertSame(array(), $result);
    }

    public function testChatConvertsOpenAiToolsToGeminiFormat(): void
    {
        $response = new HttpResponse(200, json_encode(array(
            'candidates' => array(
                array(
                    'content' => array(
                        'parts' => array( array( 'text' => 'Using tool.' ) ),
                    ),
                    'finishReason' => 'STOP',
                ),
            ),
        )) ?: '');

        $this->httpClient->expects($this->once())
            ->method('send')
            ->with(
                'POST',
                $this->anything(),
                $this->anything(),
                $this->callback(function (string $body): bool {
                    $payload = json_decode($body, true);
                    return isset($payload['tools'][0]['functionDeclarations']);
                }),
            )
            ->willReturn($response);

        $result = $this->client->chat(
            array( array( 'role' => 'user', 'content' => 'Search for docs' ) ),
            array(
                'model' => 'gemini-2.0-flash',
                'tools' => array(
                    array(
                        'function' => array(
                            'name'        => 'web_search',
                            'description' => 'Search the web',
                            'parameters'  => array( 'type' => 'object' ),
                        ),
                    ),
                ),
            ),
        );

        $this->assertIsArray($result);
    }

    public function testChatNormalisesFunctionCalls(): void
    {
        $response = new HttpResponse(200, json_encode(array(
            'candidates' => array(
                array(
                    'content' => array(
                        'parts' => array(
                            array(
                                'functionCall' => array(
                                    'name' => 'web_search',
                                    'args' => array( 'query' => 'docs' ),
                                ),
                            ),
                        ),
                    ),
                    'finishReason' => 'STOP',
                ),
            ),
            'usageMetadata' => array(
                'promptTokenCount' => 5,
                'candidatesTokenCount' => 7,
                'totalTokenCount' => 12,
            ),
        )) ?: '');

        $this->httpClient->method('send')->willReturn($response);

        $result = $this->client->chat(
            array( array( 'role' => 'user', 'content' => 'Search' ) ),
            array( 'model' => 'gemini-2.0-flash' ),
        );

        $this->assertIsArray($result);

        $call = $result['choices'][0]['message']['tool_calls'][0];

        $this->assertSame('tool_calls', $result['choices'][0]['finish_reason']);
        $this->assertSame('web_search', $call['function']['name']);
        $this->assertSame('{"query":"docs"}', $call['function']['arguments']);
        $this->assertSame(12, $result['usage']['total_tokens']);
    }

    public function testStreamCapturesToolCallsAndUsage(): void
    {
        $chunks = array(
            array(
                'candidates' => array(
                    array(
                        'content' => array(
                            'parts' => array( array( 'text' => 'Checking' ) ),
                        ),
                    ),
                ),
            ),
            array(
                'candidates' => array(
                    array(
                        'content' => array(
                            'parts' => array(
                                array(
                                    'functionCall' => array(
                                        'name' => 'web_search',
                                        'args' => array( 'query' => 'docs' ),
                                    ),
                                ),
                            ),
                        ),
                        'finishReason' => 'STOP',
                    ),
                ),
            ),
            array(
                'usageMetadata' => array(
                    'promptTokenCount' => 4,
                    'candidatesTokenCount' => 9,
                    'totalTokenCount' => 13,
                ),
            ),
        );

        $sse = '';
        foreach ($chunks as $chunk) {
            $sse .= 'data: ' . json_encode($chunk) . "\n\n";
        }

        $this->httpClient->method('send')->willReturn(new HttpResponse(200, $sse));

        $result = $this->client->stream(
            array( array( 'role' => 'user', 'content' => 'Search' ) ),
            array(
                'model' => 'gemini-2.0-flash',
                'tools' => array( array( 'function' => array( 'name' => 'web_search' ) ) ),
            ),
        );

        $this->assertIsArray($result);
        $this->assertSame('Checking', $result['choices'][0]['message']['content']);
        $this->assertSame('web_search', $result['choices'][0]['message']['tool_calls'][0]['function']['name']);
        $this->assertSame(13, $result['usage']['total_tokens']);
    }
}
