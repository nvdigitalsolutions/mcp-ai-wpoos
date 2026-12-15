<?php

/**
 * A completion that returns a canned envelope (or error object) and records calls.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\CompletionInterface;

final class FakeCompletion implements CompletionInterface
{
    /** @var list<array{messages: array<int, array<string, mixed>>, options: array<string, mixed>}> */
    public array $calls = array();

    public function __construct(private mixed $result)
    {
    }

    public function complete(array $messages, array $options = array()): mixed
    {
        $this->calls[] = array('messages' => $messages, 'options' => $options);

        return $this->result;
    }
}
