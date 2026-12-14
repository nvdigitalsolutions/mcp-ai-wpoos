<?php

namespace App\Http\Controllers;

use App\Support\Acp\AcpPrincipalResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Nvoos\Core\Application\Acp\AcpConnectionContext;
use Nvoos\Core\Application\Acp\AcpJsonRpcDispatcher;
use Nvoos\Core\Application\Acp\AcpProtocolV1;

/**
 * `POST /api/v1/acp` — unary ACP JSON-RPC bridge endpoint (Proposal 208).
 *
 * A thin HTTP adapter over the shared `lib/core` dispatcher: the session
 * manager, protocol shapes and ownership checks live in core so WordPress and
 * Laravel answer the same wire. Well-formed JSON-RPC errors return HTTP 200
 * with an error envelope; notifications return 204.
 */
class AcpController
{
    public function __construct(
        private readonly AcpJsonRpcDispatcher $dispatcher,
        private readonly AcpPrincipalResolver $principals,
    ) {
    }

    public function __invoke(Request $request): JsonResponse|Response
    {
        $principal = $this->principals->forRequest($request);
        $context = new AcpConnectionContext($principal, array(), array(), true);

        $decoded = json_decode($request->getContent(), true);

        if (! is_array($decoded) || array() === $decoded) {
            return response()->json(
                AcpProtocolV1::errorEnvelope(null, -32700, 'Parse error: invalid or empty JSON body')
            );
        }

        $response = $this->dispatcher->dispatch($decoded, $context);

        if (null === $response) {
            return response()->noContent();
        }

        return response()->json($response);
    }

    /**
     * Reserved `POST /api/v1/acp/tool-result` — not implemented in v1 MVP.
     */
    public function toolResultReserved(): JsonResponse
    {
        return response()->json(array(
            'ok' => false,
            'error' => array(
                'code' => -32601,
                'message' => 'Not implemented: /acp/tool-result is reserved for a future release.',
            ),
        ), 404);
    }

    /**
     * Deprecated `GET /api/v1/acp/sse` — superseded by `POST /acp/prompt`.
     */
    public function sseDeprecated(): JsonResponse
    {
        return response()->json(array(
            'code' => 'acp_sse_deprecated',
            'message' => 'The ACP SSE endpoint is deprecated. Use POST '.url('/api/v1/acp/prompt').' for streaming prompt turns.',
        ), 410);
    }
}
