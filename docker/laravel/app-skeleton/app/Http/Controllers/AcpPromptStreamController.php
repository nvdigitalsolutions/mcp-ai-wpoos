<?php

namespace App\Http\Controllers;

use App\Support\Acp\AcpPrincipalResolver;
use App\Support\Budgets\BudgetExceededException;
use App\Support\Budgets\BudgetGuard;
use App\Support\Budgets\BudgetUnverifiableException;
use App\Support\Settings\SettingsService;
use App\Support\Streaming\SseConnectionRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nvoos\Core\Application\Acp\AcpApprovalBroker;
use Nvoos\Core\Application\Acp\AcpChatBridge;
use Nvoos\Core\Application\Acp\AcpContentMapper;
use Nvoos\Core\Application\Acp\AcpProtocolException;
use Nvoos\Core\Application\Acp\AcpProtocolV1;
use Nvoos\Core\Application\Acp\AcpSessionManager;
use Nvoos\Core\Application\Acp\AcpToolCallMapper;
use Nvoos\Core\Application\Chat\ChatOrchestrator;
use Nvoos\Core\Domain\Contract\AcpPermissionStoreInterface;
use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;
use Nvoos\Core\Domain\ValueObject\CancellationToken;
use Nvoos\Core\Infrastructure\Streaming\SseHandler;
use Nvoos\Laravel\Adapter\CallbackAcpPermissionEmitter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * `POST /api/v1/acp/prompt` — streaming ACP prompt turn (Proposal 208).
 *
 * Mirrors the WordPress bridge transport and the console's `ChatStreamController`:
 * validation, ownership and budget/connection checks happen before the stream
 * opens so a refusal is an HTTP status, not an error frame inside a 200 stream.
 * The turn itself runs through `AcpChatBridge` (shared lib/core), which turns
 * orchestrator events into ACP `SessionUpdate` payloads and swaps the
 * orchestrator's SSE handler for an `AcpEventCapture` for the duration of the
 * turn. SSE frames are `update`, `permission`, `done` and `error`.
 */
class AcpPromptStreamController
{
    public function __construct(
        private readonly AcpSessionManager $sessions,
        private readonly AcpPrincipalResolver $principals,
        private readonly BudgetGuard $budgets,
        private readonly SettingsService $settings,
    ) {
    }

    public function __invoke(Request $request): StreamedResponse|JsonResponse
    {
        $principal = $this->principals->forRequest($request);

        $decoded = json_decode($request->getContent(), true);
        $body = is_array($decoded) ? $decoded : array();

        $sessionId = isset($body['sessionId']) && is_string($body['sessionId']) ? $body['sessionId'] : '';
        $prompt = isset($body['prompt']) && is_array($body['prompt']) ? $body['prompt'] : null;

        if ('' === $sessionId || null === $prompt) {
            return $this->errorResponse(-32602, 'Invalid params: sessionId and prompt are required');
        }

        try {
            // Validate content blocks and ownership before opening the stream.
            (new AcpContentMapper())->fromPromptBlocks($prompt);
            $session = $this->sessions->load($principal, $sessionId);
        } catch (AcpProtocolException $e) {
            return $this->errorResponse($e->jsonRpcCode, $e->getMessage(), $e->data);
        } catch (\Throwable $e) {
            return $this->errorResponse(-32603, 'Internal error');
        }

        $assistantId = (int) ($session['assistant_id'] ?? 0);

        // Budget before the provider is called and before the stream opens: a
        // 429 has to be an HTTP response, not an error frame inside a 200 stream.
        try {
            $this->budgets->assertWithinBudget($assistantId);
        } catch (BudgetExceededException $error) {
            return response()->json(array(
                'code' => 'budget_exceeded',
                'message' => $error->getMessage(),
                'window' => $error->window,
                'assistant_id' => $error->assistantId,
                'spend' => $error->spend,
                'limit' => $error->limit,
            ), 429);
        } catch (BudgetUnverifiableException $error) {
            return response()->json(array(
                'code' => 'budget_unverifiable',
                'message' => $error->getMessage(),
            ), 503);
        }

        $userId = (int) ($request->user()?->id ?? 0);
        $connections = app(SseConnectionRegistry::class);

        if (! $connections->acquire($userId)) {
            return response()->json(array(
                'code' => 'sse_connection_limit',
                'message' => 'Too many simultaneous ACP prompt streams for this user.',
                'limit' => $connections->limit(),
            ), 429)->header('Retry-After', '30');
        }

        $headers = array(
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        );

        $requireApproval = $this->requiresApproval();
        $permissionStore = app(AcpPermissionStoreInterface::class);
        $sessions = $this->sessions;

        return response()->stream(
            static function () use (
                $sessions,
                $principal,
                $session,
                $prompt,
                $requireApproval,
                $permissionStore,
                $connections,
                $userId,
            ): void {
                /** @var SseHandler $sse */
                $sse = app(SseHandler::class);
                $sse->markHeadersSent();

                $emitFrame = static function (string $event, array $data) use ($sse): void {
                    $sse->sendEvent($event, $data);
                };

                /** @var ChatOrchestrator $orchestrator */
                $orchestrator = app(ChatOrchestrator::class);
                $assistants = app(AssistantDirectoryInterface::class);
                $registry = $orchestrator->toolRegistry();
                $previousBroker = null;
                $wiredBroker = false;

                try {
                    if ($requireApproval) {
                        $emitter = new CallbackAcpPermissionEmitter(
                            static function (string $sid, string $rid, array $requestData) use ($emitFrame): void {
                                $emitFrame('permission', $requestData);
                            }
                        );
                        $broker = new AcpApprovalBroker($sessions, $permissionStore, $emitter);

                        $previousBroker = $registry->approvalBroker();
                        $registry->setApprovalBroker($broker);
                        $wiredBroker = true;
                    }

                    $cancellation = new CancellationToken(
                        null,
                        static function (): bool {
                            return connection_aborted() !== 0;
                        }
                    );

                    $bridge = new AcpChatBridge($sessions, $orchestrator, $assistants);

                    $emitUpdate = static function (array $update) use ($emitFrame): void {
                        $emitFrame('update', $update);
                    };

                    $result = $bridge->run($session, $principal, $prompt, $emitUpdate, $cancellation);

                    $emitFrame('done', array('stopReason' => $result['stopReason']));
                } catch (AcpProtocolException $e) {
                    $emitFrame('error', array(
                        'code' => $e->jsonRpcCode,
                        'message' => $e->getMessage(),
                        'data' => $e->data,
                    ));
                } catch (\Throwable $e) {
                    $emitFrame('error', array(
                        'code' => -32603,
                        'message' => 'Internal error: '.AcpToolCallMapper::redactString($e->getMessage()),
                    ));
                } finally {
                    if ($wiredBroker) {
                        $registry->setApprovalBroker($previousBroker);
                    }

                    $connections->release($userId);
                }
            },
            200,
            $headers
        );
    }

    private function errorResponse(int $code, string $message, array $data = array()): JsonResponse
    {
        return response()->json(AcpProtocolV1::errorEnvelope(null, $code, $message, $data));
    }

    /**
     * Whether interactive tool approval is enabled for this estate.
     */
    private function requiresApproval(): bool
    {
        $value = $this->settings->value('acp_require_approval');

        if (null === $value) {
            return true;
        }

        return (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
