<?php

namespace App\Http\Controllers;

use App\Support\Acp\AcpPrincipalResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nvoos\Core\Application\Acp\AcpSessionManager;
use Nvoos\Core\Domain\Contract\AcpPermissionStoreInterface;

/**
 * `POST /api/v1/acp/permission` — answer an open tool permission request.
 *
 * The prompt stream emits a `permission` frame and waits; the adapter posts the
 * user's answer here. Ownership is checked against the authenticated principal
 * and estate before the store is touched, and unknown/expired requests answer
 * 404 with the ACP -32002 error envelope, matching WordPress.
 */
class AcpPermissionController
{
    public function __construct(
        private readonly AcpSessionManager $sessions,
        private readonly AcpPrincipalResolver $principals,
        private readonly AcpPermissionStoreInterface $permissions,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $principal = $this->principals->forRequest($request);

        $decoded = json_decode($request->getContent(), true);
        $body = is_array($decoded) ? $decoded : array();

        $sessionId = isset($body['sessionId']) && is_string($body['sessionId']) ? $body['sessionId'] : '';
        $requestId = isset($body['requestId']) && is_string($body['requestId']) ? $body['requestId'] : '';
        $outcome = isset($body['outcome']) && is_array($body['outcome']) ? $body['outcome'] : null;

        if ('' === $sessionId || '' === $requestId || null === $outcome) {
            return response()->json(array(
                'ok' => false,
                'error' => array(
                    'code' => -32602,
                    'message' => 'Invalid params: sessionId, requestId and outcome are required',
                ),
            ), 422);
        }

        $outcomeType = isset($outcome['outcome']) && is_string($outcome['outcome']) ? $outcome['outcome'] : '';

        if (! in_array($outcomeType, array('selected', 'cancelled'), true)) {
            return response()->json(array(
                'ok' => false,
                'error' => array(
                    'code' => -32602,
                    'message' => 'Invalid params: unknown permission outcome',
                ),
            ), 422);
        }

        if ('selected' === $outcomeType) {
            $optionId = isset($outcome['optionId']) && is_string($outcome['optionId'])
                ? trim($outcome['optionId'])
                : '';

            if ('' === $optionId) {
                return response()->json(array(
                    'ok' => false,
                    'error' => array(
                        'code' => -32602,
                        'message' => 'Invalid params: selected outcome requires optionId',
                    ),
                ), 422);
            }

            $cleanOutcome = array(
                'outcome' => 'selected',
                'optionId' => $optionId,
            );
        } else {
            $cleanOutcome = array('outcome' => 'cancelled');
        }

        try {
            $this->sessions->load($principal, $sessionId);
        } catch (\Throwable) {
            return response()->json(array(
                'ok' => false,
                'error' => array(
                    'code' => -32002,
                    'message' => 'Resource not found',
                    'data' => array('sessionId' => $sessionId),
                ),
            ), 404);
        }

        $status = $this->permissions->status($sessionId, $requestId);

        if (null === $status || 'pending' !== ($status['state'] ?? '')) {
            return response()->json(array(
                'ok' => false,
                'error' => array(
                    'code' => -32002,
                    'message' => 'Resource not found',
                ),
            ), 404);
        }

        if (! $this->permissions->answer($sessionId, $requestId, $cleanOutcome)) {
            return response()->json(array(
                'ok' => false,
                'error' => array(
                    'code' => -32002,
                    'message' => 'Resource not found',
                ),
            ), 404);
        }

        return response()->json(array('ok' => true));
    }
}
