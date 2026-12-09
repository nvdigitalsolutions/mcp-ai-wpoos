<?php

/**
 * A rejected OpenAI request body.
 *
 * The parser throws this internally and turns it into the host's error object
 * at the boundary, so the parsing code can stay linear instead of threading an
 * error value through every branch.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\OpenAi;

final class OpenAiRequestException extends \InvalidArgumentException
{
    /**
     * @param string $message Human sentence safe to return to the caller.
     * @param string $field   OpenAI request field that failed, or ''.
     */
    public function __construct(string $message, public readonly string $field = '')
    {
        parent::__construct($message);
    }
}
