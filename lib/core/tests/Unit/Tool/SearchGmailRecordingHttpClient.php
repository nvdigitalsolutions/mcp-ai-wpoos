<?php

/**
 * Recording HTTP client for the search_gmail tests.
 *
 * Kept in its own file because the WordPress coding standard requires one
 * class per file (PSR1.Classes.ClassDeclaration.MultipleClasses).
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool;

use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;

/**
 * Records every outbound request so a test can assert on the built URL.
 */
final class SearchGmailRecordingHttpClient implements HttpClientInterface
{
    /** @var list<array{0: string, 1: string}> */
    public array $calls = array();

    public function __construct(private readonly string $body)
    {
    }

    public function send(string $method, string $url, array $headers = array(), ?string $body = null): HttpResponse
    {
        $this->calls[] = array($method, $url);

        return new HttpResponse(200, $this->body);
    }
}
