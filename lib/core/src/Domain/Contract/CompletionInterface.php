<?php

/**
 * One chat completion, for tools that reason rather than orchestrate.
 *
 * Most core tools are deterministic. A research tool is not: it needs a model
 * to read a grounded prompt and answer with JSON, once, and it must do so
 * without depending on the chat loop, the assistant aggregate, or a provider
 * SDK. This contract is that single call.
 *
 * The runtime's provider router already owns resolution, failover and health,
 * so the adapter is thin and the tool is testable against a fake. A host that
 * binds no completion is a host where the research tool names the missing
 * provider rather than pretending to answer.
 *
 * ## The completion envelope
 *
 *     content   string   the assistant's text
 *     provider  string   the provider slug that was resolved
 *     model     string   the model requested (or the default), for provenance
 *     usage     array    the provider's token usage, when it reported one
 *     raw       mixed    the provider response, for diagnostics
 *
 * A provider that fails returns the runtime's error object (a `WP_Error` on
 * WordPress, a `Throwable` on Laravel); the caller must pass it through rather
 * than stringify it.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface CompletionInterface
{
    /**
     * Send one chat completion.
     *
     * @param list<array{role: string, content: mixed}> $messages System and user messages.
     * @param array<string, mixed>                      $options  Provider options (`temperature`, `max_tokens`, `model`, …).
     *
     * @return array{content: string, provider: string, model: string, usage: array<string, mixed>, raw: mixed}|mixed
     *                                                                                                        The envelope, or the runtime's error object.
     */
    public function complete(array $messages, array $options = array()): mixed;
}
