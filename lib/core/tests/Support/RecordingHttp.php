<?php

/**
 * An HTTP client that records each request and replays queued responses.
 *
 * The recorded shape is the assertion surface for the outbound clients: URL,
 * method, headers (the Places field mask among them) and body.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;

final class RecordingHttp implements HttpClientInterface
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string|null}> */
    public array $requests = array();

    /** @var list<HttpResponse> */
    private array $responses;

    /**
     * @param list<HttpResponse> $responses Queued responses, consumed in order.
     */
    public function __construct(array $responses = array())
    {
        $this->responses = $responses;
    }

    public function send(string $method, string $url, array $headers = array(), ?string $body = null): HttpResponse
    {
        $this->requests[] = array(
            'method'  => $method,
            'url'     => $url,
            'headers' => $headers,
            'body'    => $body,
        );

        return array_shift($this->responses) ?? new HttpResponse(200, '{}');
    }
}
