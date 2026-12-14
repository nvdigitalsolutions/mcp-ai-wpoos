<?php

/**
 * Approval broker decision, remembering, cancellation and timeout tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Application\Acp\AcpApprovalBroker;
use Nvoos\Core\Application\Acp\AcpSessionManager;
use Nvoos\Core\Application\Acp\AcpToolCallMapper;
use Nvoos\Core\Domain\Entity\AcpPrincipal;
use PHPUnit\Framework\TestCase;

final class AcpApprovalBrokerTest extends TestCase
{
    private InMemoryAcpSessionStore $sessionStore;

    private InMemoryAcpPermissionStore $permissionStore;

    private AcpSessionManager $sessions;

    private RecordingPermissionEmitter $emitter;

    private \stdClass $clock;

    private string $sessionId;

    private AcpPrincipal $principal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sessionStore    = new InMemoryAcpSessionStore();
        $this->permissionStore = new InMemoryAcpPermissionStore();
        $this->sessions        = new AcpSessionManager($this->sessionStore);
        $this->emitter         = new RecordingPermissionEmitter();
        $this->clock           = (object) array('now' => 1000.0);
        $this->principal       = new AcpPrincipal(id: 'wp:user:1', userId: 1);

        $session         = $this->sessions->create($this->principal, null, '/work');
        $this->sessionId = $session['session_id'];
    }

    private function broker(float $timeout = 120.0): AcpApprovalBroker
    {
        return new AcpApprovalBroker(
            $this->sessions,
            $this->permissionStore,
            $this->emitter,
            new AcpToolCallMapper(),
            $timeout,
            100,
            function (int $ms): void {
                $this->clock->now += $ms / 1000;
            },
            function (): float {
                return $this->clock->now;
            }
        );
    }

    /**
     * @param array<string, mixed> $outcome
     */
    private function answerNextWith(array $outcome): void
    {
        $this->emitter->onEmit = function (string $sessionId, string $requestId) use ($outcome): void {
            $this->permissionStore->answer($sessionId, $requestId, $outcome);
        };
    }

    public function test_missing_session_context_fails_closed(): void
    {
        $result = $this->broker()->requestApproval('send_email', array(), array());

        $this->assertSame('deny', $result['decision']);
        $this->assertStringContainsString('session', $result['reason']);
        $this->assertSame(array(), $this->emitter->emitted);
    }

    public function test_allow_once_emits_request_and_allows(): void
    {
        $this->answerNextWith(array('outcome' => 'selected', 'optionId' => 'allow_once'));

        $result = $this->broker()->requestApproval(
            'send_email',
            array('to' => 'a@example.com', 'api_key' => 'sk-1234567890123'),
            array('acp_session_id' => $this->sessionId)
        );

        $this->assertSame('allow', $result['decision']);
        $this->assertCount(1, $this->emitter->emitted);

        $request = $this->emitter->emitted[0]['request'];
        $this->assertArrayHasKey('requestId', $request);
        $this->assertArrayHasKey('toolCall', $request);
        $this->assertSame('pending', $request['toolCall']['status']);
        $this->assertSame('[redacted]', $request['toolCall']['rawInput']['api_key']);
        $this->assertSame(
            array('allow_once', 'allow_always', 'reject_once', 'reject_always'),
            array_column($request['options'], 'optionId')
        );

        // Not remembered for next time.
        $this->assertNull($this->sessions->rememberedDecision($this->sessionId, 'send_email'));
        $this->assertSame(array(), $this->permissionStore->requests);
    }

    public function test_allow_always_remembers_and_skips_emission_next_time(): void
    {
        $this->answerNextWith(array('outcome' => 'selected', 'optionId' => 'allow_always'));

        $first = $this->broker()->requestApproval('send_email', array(), array('acp_session_id' => $this->sessionId));
        $this->assertSame('allow', $first['decision']);
        $this->assertSame('allow', $this->sessions->rememberedDecision($this->sessionId, 'send_email'));

        $second = $this->broker()->requestApproval('send_email', array(), array('acp_session_id' => $this->sessionId));
        $this->assertSame('allow', $second['decision']);
        $this->assertCount(1, $this->emitter->emitted);

        // Another tool is still asked.
        $this->answerNextWith(array('outcome' => 'selected', 'optionId' => 'reject_once'));
        $other = $this->broker()->requestApproval('delete_post', array(), array('acp_session_id' => $this->sessionId));
        $this->assertSame('deny', $other['decision']);
        $this->assertCount(2, $this->emitter->emitted);
    }

    public function test_reject_once_denies_without_remembering(): void
    {
        $this->answerNextWith(array('outcome' => 'selected', 'optionId' => 'reject_once'));

        $result = $this->broker()->requestApproval('send_email', array(), array('acp_session_id' => $this->sessionId));

        $this->assertSame('deny', $result['decision']);
        $this->assertStringContainsString('rejected', $result['reason']);
        $this->assertNull($this->sessions->rememberedDecision($this->sessionId, 'send_email'));
    }

    public function test_reject_always_remembers_and_short_circuits(): void
    {
        $this->answerNextWith(array('outcome' => 'selected', 'optionId' => 'reject_always'));

        $first = $this->broker()->requestApproval('send_email', array(), array('acp_session_id' => $this->sessionId));
        $this->assertSame('deny', $first['decision']);
        $this->assertSame('deny', $this->sessions->rememberedDecision($this->sessionId, 'send_email'));

        $second = $this->broker()->requestApproval('send_email', array(), array('acp_session_id' => $this->sessionId));
        $this->assertSame('deny', $second['decision']);
        $this->assertCount(1, $this->emitter->emitted);
    }

    public function test_cancelled_outcome_denies(): void
    {
        $this->answerNextWith(array('outcome' => 'cancelled'));

        $result = $this->broker()->requestApproval('send_email', array(), array('acp_session_id' => $this->sessionId));

        $this->assertSame('deny', $result['decision']);
    }

    public function test_unknown_option_denies(): void
    {
        $this->answerNextWith(array('outcome' => 'selected', 'optionId' => 'allow_forever'));

        $result = $this->broker()->requestApproval('send_email', array(), array('acp_session_id' => $this->sessionId));

        $this->assertSame('deny', $result['decision']);
        $this->assertStringContainsString('unknown option', $result['reason']);
    }

    public function test_timeout_fails_closed(): void
    {
        $result = $this->broker(1.0)->requestApproval('send_email', array(), array('acp_session_id' => $this->sessionId));

        $this->assertSame('deny', $result['decision']);
        $this->assertStringContainsString('timed out', $result['reason']);
        $this->assertSame(array(), $this->permissionStore->requests);
    }

    public function test_session_cancellation_fails_closed(): void
    {
        $this->emitter->onEmit = function (): void {
            $this->sessionStore->setCancel($this->sessionId, true);
        };

        $result = $this->broker()->requestApproval('send_email', array(), array('acp_session_id' => $this->sessionId));

        $this->assertSame('deny', $result['decision']);
        $this->assertStringContainsString('cancelled', $result['reason']);
    }
}
