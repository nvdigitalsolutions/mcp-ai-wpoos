<?php

/**
 * Chat orchestrator → ACP update/stopReason bridge tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Application\Acp\AcpApprovalBroker;
use Nvoos\Core\Application\Acp\AcpChatBridge;
use Nvoos\Core\Application\Acp\AcpSessionManager;
use Nvoos\Core\Application\Chat\ChatOrchestrator;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Application\Tool\ToolRegistry;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Contract\ToolInterface;
use Nvoos\Core\Domain\Decision\PreToolDecision;
use Nvoos\Core\Domain\Entity\AcpPrincipal;
use Nvoos\Core\Domain\ValueObject\CancellationToken;
use Nvoos\Core\Infrastructure\Cost\CostCalculator;
use Nvoos\Core\Infrastructure\Streaming\PlatformFlushInterface;
use Nvoos\Core\Infrastructure\Streaming\SseHandler;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use Nvoos\Core\Tests\Unit\Support\InMemoryDispatcher;
use PHPUnit\Framework\TestCase;

final class AcpChatBridgeTest extends TestCase
{
    private InMemoryAcpSessionStore $sessionStore;

    private AcpSessionManager $sessions;

    private InMemoryDispatcher $dispatcher;

    private ToolRegistry $registry;

    private ArrayErrorFactory $errors;

    private SseHandler $sse;

    private AcpPrincipal $principal;

    private FakeAssistantDirectory $directory;

    private ?ChatOrchestrator $orchestrator = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->errors       = new ArrayErrorFactory();
        $this->dispatcher   = new InMemoryDispatcher();
        $this->registry     = new ToolRegistry($this->dispatcher, $this->errors);
        $this->sessionStore = new InMemoryAcpSessionStore();
        $this->directory    = new FakeAssistantDirectory(array(
            7 => array(
                'name'     => 'Writer',
                'tools'    => array('echo_tool'),
                'provider' => 'openai',
                'model'    => 'gpt-test',
            ),
        ));
        $this->sessions   = new AcpSessionManager($this->sessionStore, $this->directory);
        $this->sse        = new SseHandler($this->createMock(PlatformFlushInterface::class));
        $this->principal  = new AcpPrincipal(id: 'wp:user:1', tenantId: 'site-1', userId: 1);
    }

    /**
     * @param array<int, array{chunks?: list<string>, response: mixed}> $script
     */
    private function bridge(array $script): AcpChatBridge
    {
        $errors   = $this->errors;
        $settings = $this->createMock(SettingsStoreInterface::class);

        $router = new class ($script, $errors, $settings) extends ProviderRouter {
            /** @var array<int, array{chunks?: list<string>, response: mixed}> */
            private array $queue;

            public function __construct(array $queue, ErrorFactoryInterface $errors, SettingsStoreInterface $settings)
            {
                parent::__construct($settings, $errors);
                $this->queue = $queue;
            }

            public function chat(array $messages, array $options = array(), array $assistantConfig = array()): mixed
            {
                return array('choices' => array());
            }

            public function stream(array $messages, array $options = array(), array $assistantConfig = array(), ?callable $onChunk = null): mixed
            {
                $item = array_shift($this->queue);

                if (null === $item) {
                    return array('choices' => array());
                }

                foreach (($item['chunks'] ?? array()) as $chunk) {
                    if (null !== $onChunk) {
                        $onChunk($chunk);
                    }
                }

                return $item['response'];
            }
        };

        $orchestrator = new ChatOrchestrator(
            $this->registry,
            $router,
            $this->dispatcher,
            $this->errors,
            new CostCalculator(),
            $this->sse,
        );

        $this->orchestrator = $orchestrator;

        return new AcpChatBridge($this->sessions, $orchestrator, $this->directory);
    }

    /**
     * @param \stdClass $capture
     */
    private function echoTool(?\stdClass $capture = null): void
    {
        $capture = $capture ?? (object) array('runs' => 0, 'context' => null);

        $this->registry->register(new class ($capture) implements ToolInterface {
            private \stdClass $capture;

            public function __construct(\stdClass $capture)
            {
                $this->capture = $capture;
            }

            public function getSlug(): string
            {
                return 'echo_tool';
            }

            public function getName(): string
            {
                return 'Echo Tool';
            }

            public function getDescription(): string
            {
                return 'Echoes text.';
            }

            public function getParametersSchema(): array
            {
                return array('type' => 'object', 'properties' => array('text' => array('type' => 'string')));
            }

            public function getRequiredCapability(): string
            {
                return '';
            }

            public function execute(array $arguments = array(), array $context = array()): mixed
            {
                ++$this->capture->runs;
                $this->capture->context = $context;

                return array(
                    'success' => true,
                    'message' => (string) ( $arguments['text'] ?? '' ),
                    'data'    => array(),
                );
            }
        });
    }

    private function createSession(bool $withAssistant = true): array
    {
        return $this->sessions->create($this->principal, $withAssistant ? 7 : null, '/work');
    }

    public function test_text_chunks_become_agent_message_updates_with_stable_id(): void
    {
        $session = $this->createSession();
        $updates = array();

        $result = $this->bridge(array(
            array(
                'chunks'   => array('Hel', 'lo'),
                'response' => array(
                    'choices' => array(
                        array(
                            'message'       => array('role' => 'assistant', 'content' => 'Hello'),
                            'finish_reason' => 'stop',
                        ),
                    ),
                ),
            ),
        ))->run(
            $session,
            $this->principal,
            array(array('type' => 'text', 'text' => 'Say hi')),
            function (array $update) use (&$updates): void {
                $updates[] = $update;
            }
        );

        $this->assertSame('end_turn', $result['stopReason']);
        $this->assertSame('Hello', $result['text']);
        $this->assertCount(2, $updates);
        $this->assertSame('agent_message_chunk', $updates[0]['sessionUpdate']);
        $this->assertSame('Hel', $updates[0]['content']['text']);
        $this->assertSame('lo', $updates[1]['content']['text']);
        $this->assertSame($result['messageId'], $updates[0]['messageId']);
        $this->assertSame($updates[0]['messageId'], $updates[1]['messageId']);

        $history = $this->sessionStore->getHistory($session['session_id']);
        $this->assertCount(2, $history);
        $this->assertSame('user', $history[0]['role']);
        $this->assertSame('Say hi', $history[0]['content']);
        $this->assertSame('assistant', $history[1]['role']);
        $this->assertSame('Hello', $history[1]['content']);
        $this->assertSame($result['messageId'], $history[1]['id']);

        // The original handler is restored after the turn.
        $this->assertSame($this->sse, $this->orchestrator?->sseHandler());
    }

    public function test_final_payload_emits_single_chunk_when_no_deltas_streamed(): void
    {
        $session = $this->createSession();
        $updates = array();

        $result = $this->bridge(array(
            array(
                'chunks'   => array(),
                'response' => array(
                    'choices' => array(
                        array(
                            'message'       => array('role' => 'assistant', 'content' => 'Whole answer'),
                            'finish_reason' => 'stop',
                        ),
                    ),
                ),
            ),
        ))->run(
            $session,
            $this->principal,
            array(array('type' => 'text', 'text' => 'Hi')),
            function (array $update) use (&$updates): void {
                $updates[] = $update;
            }
        );

        $this->assertSame('end_turn', $result['stopReason']);
        $this->assertCount(1, $updates);
        $this->assertSame('agent_message_chunk', $updates[0]['sessionUpdate']);
        $this->assertSame('Whole answer', $updates[0]['content']['text']);
    }

    public function test_tool_execution_emits_tool_call_lifecycle_and_passes_session_context(): void
    {
        $capture = (object) array('runs' => 0, 'context' => null);
        $this->echoTool($capture);

        $session = $this->createSession();
        $updates = array();

        $result = $this->bridge(array(
            array(
                'response' => array(
                    'choices' => array(
                        array(
                            'message'       => array(
                                'role'       => 'assistant',
                                'content'    => null,
                                'tool_calls' => array(
                                    array(
                                        'id'       => 'call_1',
                                        'function' => array(
                                            'name'      => 'echo_tool',
                                            'arguments' => '{"text":"hello"}',
                                        ),
                                    ),
                                ),
                            ),
                            'finish_reason' => 'tool_calls',
                        ),
                    ),
                ),
            ),
            array(
                'chunks'   => array('Done.'),
                'response' => array(
                    'choices' => array(
                        array(
                            'message'       => array('role' => 'assistant', 'content' => 'Done.'),
                            'finish_reason' => 'stop',
                        ),
                    ),
                ),
            ),
        ))->run(
            $session,
            $this->principal,
            array(array('type' => 'text', 'text' => 'Use the tool')),
            function (array $update) use (&$updates): void {
                $updates[] = $update;
            }
        );

        $this->assertSame(1, $capture->runs);
        $this->assertSame($session['session_id'], $capture->context['acp_session_id'] ?? null);

        $types = array_map(static fn (array $u): string => $u['sessionUpdate'], $updates);
        $this->assertSame('tool_call', $types[0]);
        $this->assertSame('tool_call_update', $types[1]);
        $this->assertSame('in_progress', $updates[1]['status']);
        $this->assertSame('tool_call_update', $types[2]);
        $this->assertSame('completed', $updates[2]['status']);
        $this->assertSame('agent_message_chunk', $types[3]);
        $this->assertSame('Done.', $updates[3]['content']['text']);

        $this->assertSame('call_1', $updates[0]['toolCallId']);
        $this->assertSame('echo_tool', $updates[0]['name']);
        $this->assertSame('hello', $updates[0]['rawInput']['text']);

        $this->assertSame('end_turn', $result['stopReason']);
    }

    public function test_permission_broker_allow_lets_the_tool_run(): void
    {
        $capture = (object) array('runs' => 0, 'context' => null);
        $this->echoTool($capture);

        $permissionStore = new InMemoryAcpPermissionStore();
        $emitter         = new RecordingPermissionEmitter();
        $emitter->onEmit = function (string $sid, string $rid) use ($permissionStore): void {
            $permissionStore->answer($sid, $rid, array('outcome' => 'selected', 'optionId' => 'allow_once'));
        };

        $broker = new AcpApprovalBroker(
            $this->sessions,
            $permissionStore,
            $emitter,
            new \Nvoos\Core\Application\Acp\AcpToolCallMapper(),
            5.0,
            10,
            static function (int $ms): void {
            },
            static function (): float {
                return 1.0;
            }
        );

        $this->registry->setApprovalBroker($broker);
        $this->dispatcher->listenWaterfall(
            'tools/pre_execute',
            static function (object $event, callable $next): PreToolDecision {
                return PreToolDecision::ask('Confirm.');
            }
        );

        $session = $this->createSession();
        $updates = array();

        $this->bridge(array(
            array(
                'response' => array(
                    'choices' => array(
                        array(
                            'message'       => array(
                                'role'       => 'assistant',
                                'content'    => null,
                                'tool_calls' => array(
                                    array(
                                        'id'       => 'call_perm',
                                        'function' => array(
                                            'name'      => 'echo_tool',
                                            'arguments' => '{"text":"approved"}',
                                        ),
                                    ),
                                ),
                            ),
                            'finish_reason' => 'tool_calls',
                        ),
                    ),
                ),
            ),
            array(
                'response' => array(
                    'choices' => array(
                        array(
                            'message'       => array('role' => 'assistant', 'content' => 'Approved and done.'),
                            'finish_reason' => 'stop',
                        ),
                    ),
                ),
            ),
        ))->run(
            $session,
            $this->principal,
            array(array('type' => 'text', 'text' => 'Do it')),
            function (array $update) use (&$updates): void {
                $updates[] = $update;
            }
        );

        $this->assertSame(1, $capture->runs);
        $this->assertCount(1, $emitter->emitted);
        $this->assertSame('echo_tool', $emitter->emitted[0]['request']['toolCall']['name']);
    }

    public function test_pre_cancelled_token_maps_to_cancelled_stop_reason(): void
    {
        $session = $this->createSession();
        $updates = array();

        $token = new CancellationToken();
        $token->cancel('user');

        $result = $this->bridge(array())->run(
            $session,
            $this->principal,
            array(array('type' => 'text', 'text' => 'Hi')),
            function (array $update) use (&$updates): void {
                $updates[] = $update;
            },
            $token
        );

        $this->assertSame('cancelled', $result['stopReason']);
        $this->assertSame(array(), $updates);
    }

    public function test_provider_error_maps_to_refusal_and_captures_error(): void
    {
        $session = $this->createSession();
        $updates = array();

        $result = $this->bridge(array(
            array(
                'response' => array(
                    'error' => array('code' => 'provider_error', 'message' => 'Upstream failed'),
                ),
            ),
        ))->run(
            $session,
            $this->principal,
            array(array('type' => 'text', 'text' => 'Hi')),
            function (array $update) use (&$updates): void {
                $updates[] = $update;
            }
        );

        $this->assertSame('refusal', $result['stopReason']);
        $this->assertSame('provider_error', $result['error']['code'] ?? null);
        $this->assertSame('Upstream failed', $result['error']['message'] ?? null);
    }

    public function test_missing_orchestrator_throws(): void
    {
        $bridge = new AcpChatBridge($this->sessions);

        $this->expectException(\RuntimeException::class);
        $bridge->run($this->createSession(), $this->principal, array(array('type' => 'text', 'text' => 'Hi')), static function (): void {
        });
    }
}
