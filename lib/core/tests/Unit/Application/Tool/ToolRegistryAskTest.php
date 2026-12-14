<?php

/**
 * ToolRegistry `ask`-decision approval broker seam tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Tool;

use Nvoos\Core\Application\Tool\ToolRegistry;
use Nvoos\Core\Domain\Contract\ToolApprovalBrokerInterface;
use Nvoos\Core\Domain\Contract\ToolInterface;
use Nvoos\Core\Domain\Decision\PreToolDecision;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use Nvoos\Core\Tests\Unit\Support\InMemoryDispatcher;
use PHPUnit\Framework\TestCase;

final class ToolRegistryAskTest extends TestCase
{
    private InMemoryDispatcher $dispatcher;

    private ToolRegistry $registry;

    private \stdClass $state;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dispatcher = new InMemoryDispatcher();
        $this->registry   = new ToolRegistry($this->dispatcher, new ArrayErrorFactory());
        $this->state      = (object) array('runs' => 0, 'context' => null);

        $state = $this->state;

        $this->registry->register(new class ($state) implements ToolInterface {
            private \stdClass $state;

            public function __construct(\stdClass $state)
            {
                $this->state = $state;
            }

            public function getSlug(): string
            {
                return 'send_email';
            }

            public function getName(): string
            {
                return 'Send Email';
            }

            public function getDescription(): string
            {
                return 'Sends an email.';
            }

            public function getParametersSchema(): array
            {
                return array('type' => 'object', 'properties' => array('to' => array('type' => 'string')));
            }

            public function getRequiredCapability(): string
            {
                return '';
            }

            public function execute(array $arguments = array(), array $context = array()): mixed
            {
                ++$this->state->runs;
                $this->state->context = $context;

                return array('success' => true, 'message' => 'sent', 'data' => array());
            }
        });

        $this->dispatcher->listenWaterfall(
            'tools/pre_execute',
            static function (object $event, callable $next): PreToolDecision {
                return PreToolDecision::ask('Confirmation required.');
            }
        );
    }

    public function test_without_a_broker_the_ask_decision_keeps_failing_closed(): void
    {
        $result = $this->registry->execute('send_email', array('to' => 'a@example.com'), array('user_id' => 1));

        $this->assertSame('approval_required', $result['error']['code'] ?? null);
        $this->assertSame(0, $this->state->runs);
        $this->assertNull($this->registry->approvalBroker());
    }

    public function test_broker_allow_lets_the_tool_run_with_arguments_and_context(): void
    {
        $capture = (object) array('calls' => array());

        $broker = new class ($capture) implements ToolApprovalBrokerInterface {
            private \stdClass $capture;

            public function __construct(\stdClass $capture)
            {
                $this->capture = $capture;
            }

            public function requestApproval(string $toolSlug, array $arguments, array $context): array
            {
                $this->capture->calls[] = array(
                    'slug'      => $toolSlug,
                    'arguments' => $arguments,
                    'context'   => $context,
                );

                return array('decision' => 'allow', 'reason' => 'Approved.');
            }
        };

        $this->registry->setApprovalBroker($broker);

        $result = $this->registry->execute(
            'send_email',
            array('to' => 'a@example.com'),
            array('user_id' => 1, 'acp_session_id' => 'sess_1')
        );

        $this->assertSame(1, $this->state->runs);
        $this->assertTrue($result['success']);
        $this->assertCount(1, $capture->calls);
        $this->assertSame('send_email', $capture->calls[0]['slug']);
        $this->assertSame(array('to' => 'a@example.com'), $capture->calls[0]['arguments']);
        $this->assertSame('sess_1', $capture->calls[0]['context']['acp_session_id']);
    }

    public function test_broker_deny_returns_typed_error_and_blocks_execution(): void
    {
        $broker = new class () implements ToolApprovalBrokerInterface {
            public function requestApproval(string $toolSlug, array $arguments, array $context): array
            {
                return array('decision' => 'deny', 'reason' => 'User rejected the call.');
            }
        };

        $this->registry->setApprovalBroker($broker);

        $result = $this->registry->execute('send_email', array('to' => 'a@example.com'));

        $this->assertSame('tool_denied', $result['error']['code'] ?? null);
        $this->assertSame('User rejected the call.', $result['error']['message'] ?? null);
        $this->assertSame(0, $this->state->runs);
    }

    public function test_broker_unknown_decision_fails_closed(): void
    {
        $broker = new class () implements ToolApprovalBrokerInterface {
            public function requestApproval(string $toolSlug, array $arguments, array $context): array
            {
                return array('decision' => 'maybe', 'reason' => '');
            }
        };

        $this->registry->setApprovalBroker($broker);

        $result = $this->registry->execute('send_email');

        $this->assertSame('tool_denied', $result['error']['code'] ?? null);
        $this->assertSame(0, $this->state->runs);
    }
}
