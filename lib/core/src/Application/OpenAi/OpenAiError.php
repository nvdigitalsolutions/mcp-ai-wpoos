<?php

/**
 * Map a host error object to an OpenAI error response.
 *
 * The facade is consumed by OpenAI SDKs, so failures must arrive in the shape
 * those clients understand: `{"error":{message,type,param,code}}` with a useful
 * HTTP status and a `Retry-After` header when the host supplied one.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\OpenAi;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;

final class OpenAiError
{
    /**
     * @return array{
     *     status: int,
     *     headers: array<string, string>,
     *     body: array{error: array{message: string, type: string, param: string|null, code: string}}
     * }
     */
    public static function fromError(mixed $error, ErrorFactoryInterface $errors): array
    {
        $normalized = $errors->normalize($error);

        $code    = '' !== $normalized['code'] ? $normalized['code'] : 'server_error';
        $message = '' !== $normalized['message'] ? $normalized['message'] : 'The request failed.';
        $message = self::redact($message);
        $data    = $normalized['data'];

        [$status, $type] = self::statusAndType($code, $data);

        $headers    = array();
        $retryAfter = isset($data['retry_after']) && is_numeric($data['retry_after'])
            ? (int) $data['retry_after']
            : 0;

        if ($retryAfter > 0) {
            $headers['Retry-After'] = (string) $retryAfter;
        }

        return array(
            'status'  => $status,
            'headers' => $headers,
            'body'    => array(
                'error' => array(
                    'message' => $message,
                    'type'    => $type,
                    'param'   => self::param($data),
                    'code'    => $code,
                ),
            ),
        );
    }

    /**
     * Mask credential-shaped substrings in an error message.
     *
     * Upstream bodies and host errors are the two places a key can appear in
     * prose. The facade must never echo one back to a caller: the caller may be
     * a shared Flow instance whose logs are less protected than this estate's.
     * Only known prefixes are matched, so ordinary text survives intact.
     */
    private static function redact(string $message): string
    {
        $patterns = array(
            '/\bsk-[A-Za-z0-9_\-]{8,}/' => 'sk-[redacted]',
            '/\bAIza[0-9A-Za-z_\-]{20,}/' => '[redacted]',
            '/\bcred_[A-Za-z0-9]+\.[A-Za-z0-9_\-\.]+/' => 'cred_[redacted]',
            '/(\bBearer\s+)[A-Za-z0-9._\-]{8,}/i' => '$1[redacted]',
        );

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $message);
    }

    /**
     * @param array<string, mixed> $data Error payload.
     *
     * @return array{0: int, 1: string}
     */
    private static function statusAndType(string $code, array $data): array
    {
        $map = array(
            'validation_failed'          => array( 400, 'invalid_request_error' ),
            'invalid_request'            => array( 400, 'invalid_request_error' ),
            'invalid_argument'           => array( 400, 'invalid_request_error' ),
            'json_encode_failed'         => array( 400, 'invalid_request_error' ),
            'assistant_mode_unavailable' => array( 400, 'invalid_request_error' ),
            'raw_mode_required'          => array( 400, 'invalid_request_error' ),
            'unsupported_parameter'      => array( 400, 'invalid_request_error' ),
            'unsupported_provider'       => array( 400, 'invalid_request_error' ),
            'invalid_tool'               => array( 400, 'invalid_request_error' ),
            'authentication_failed'      => array( 401, 'authentication_error' ),
            'auth_failed'                => array( 401, 'authentication_error' ),
            'unauthorized'               => array( 401, 'authentication_error' ),
            'invalid_api_key'            => array( 401, 'authentication_error' ),
            'forbidden'                  => array( 403, 'permission_error' ),
            'permission_denied'          => array( 403, 'permission_error' ),
            'assistant_mismatch'         => array( 403, 'permission_error' ),
            'not_found'                  => array( 404, 'not_found_error' ),
            'model_not_found'            => array( 404, 'not_found_error' ),
            'assistant_not_found'        => array( 404, 'not_found_error' ),
            'provider_not_found'         => array( 404, 'not_found_error' ),
            'rate_limited'               => array( 429, 'rate_limit_error' ),
            'rate_limit_exceeded'        => array( 429, 'rate_limit_error' ),
            'provider_bad_response'      => array( 502, 'server_error' ),
            'invalid_response'           => array( 502, 'server_error' ),
            'provider_not_configured'    => array( 503, 'server_error' ),
            'bad_response'               => array( 502, 'server_error' ),
            'upstream_error'             => array( 502, 'server_error' ),
            'server_error'               => array( 500, 'server_error' ),
        );

        if (isset($map[ $code ])) {
            return $map[ $code ];
        }

        $status = isset($data['status']) && is_numeric($data['status']) ? (int) $data['status'] : 500;

        if ($status < 400 || $status > 599) {
            $status = 500;
        }

        return array( $status, self::typeForStatus($status) );
    }

    private static function typeForStatus(int $status): string
    {
        if (401 === $status) {
            return 'authentication_error';
        }

        if (403 === $status) {
            return 'permission_error';
        }

        if (404 === $status) {
            return 'not_found_error';
        }

        if (429 === $status) {
            return 'rate_limit_error';
        }

        return $status >= 500 ? 'server_error' : 'invalid_request_error';
    }

    /**
     * @param array<string, mixed> $data Error payload.
     */
    private static function param(array $data): ?string
    {
        if (isset($data['errors']) && is_array($data['errors'])) {
            foreach (array_keys($data['errors']) as $field) {
                if (is_string($field) && '' !== $field) {
                    return $field;
                }
            }
        }

        return isset($data['param']) && is_string($data['param']) && '' !== $data['param']
            ? $data['param']
            : null;
    }
}
