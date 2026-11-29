<?php

/**
 * Cap gate — body size and field count.
 *
 * The body cap exists because parsing is the expensive part: a declared length
 * is checked before the body is read, and the bytes actually read are checked
 * too, because `Content-Length` can lie or be absent on a chunked request.
 *
 * Field *length* is not a rejection. A long message is a normal thing for a
 * human to write, so `FieldNormalizer` truncates it instead; rejecting would
 * lose a real submission to a cap that exists to bound storage.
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
 * Bounds the request before anything expensive happens.
 */
final class CapGate
{
    /**
     * Payload key holding the parsed field map.
     */
    public const FIELDS = 'fields';

    /**
     * Evaluate the request.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return Verdict
     */
    public function evaluate(RequestSnapshot $request, IngressConfig $config): Verdict
    {
        $max = $config->maxBodyBytes();

        // Declared first: a 50 MB body should never be read.
        $declared = $request->declaredLength();
        if (null !== $declared && $declared > $max) {
            return Verdict::reject('too_large', 413);
        }

        // Then the bytes actually received: the declaration can lie.
        if ($request->bodyBytes() > $max) {
            return Verdict::reject('too_large', 413);
        }

        $fields = $request->payload(self::FIELDS, []);
        if (is_array($fields) && count($fields) > $config->maxFields()) {
            return Verdict::reject('too_many_fields', 400);
        }

        return Verdict::allow();
    }
}
