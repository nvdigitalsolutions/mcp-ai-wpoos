<?php

/**
 * Honeypot gate — a filled trap field is a bot, and gets silence.
 *
 * The verdict is `discard`, never `reject`: a distinguishable failure tells a
 * bot which field is the trap and lets it retry with the field empty. A discard
 * is a success response with no side effect, so the bot learns nothing.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Gate;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;

/**
 * The trap-field check.
 */
final class HoneypotGate
{
    /**
     * Payload key holding the trap value.
     */
    public const FIELD = 'honeypot';

    /**
     * Evaluate the request.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return Verdict
     */
    public function evaluate(RequestSnapshot $request, IngressConfig $config): Verdict
    {
        $value = $request->payload(self::FIELD, '');

        if (! is_scalar($value)) {
            // An array in the trap field is not a human typing.
            return Verdict::discard();
        }

        return '' === trim((string) $value) ? Verdict::allow() : Verdict::discard();
    }
}
