<?php

/**
 * JSON model serializer.
 *
 * Deliberately JSON-only: model payloads are data, never PHP objects, so a
 * tampered artifact cannot trigger object injection through unserialize().
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Ml\Serializer;

use JsonException;
use Nvoos\Core\Domain\Ml\Exception\ModelSchemaException;
use Nvoos\Core\Domain\Ml\Service\CanonicalJson;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;

final class JsonModelSerializer
{
    public const MAX_PAYLOAD_BYTES = 1048576;

    public function __construct(private readonly ?string $hmac_secret = null)
    {
    }

    /**
     * @throws ModelSchemaException When the artifact cannot be encoded.
     */
    public function serialize(ModelArtifact $artifact): string
    {
        $data = $artifact->toArray();
        if ($this->hmac_secret !== null && $this->hmac_secret !== '') {
            $data['hmac'] = hash_hmac('sha256', CanonicalJson::encode($artifact->payload()), $this->hmac_secret);
        }

        try {
            $encoded = json_encode($data, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw ModelSchemaException::withCode(
                ModelSchemaException::MALFORMED_PAYLOAD,
                'Model artifact could not be encoded: ' . $exception->getMessage()
            );
        }

        if (strlen($encoded) > self::MAX_PAYLOAD_BYTES) {
            throw ModelSchemaException::withCode(
                ModelSchemaException::OVERSIZED_PAYLOAD,
                'Model artifact exceeds the maximum serialized size.'
            );
        }

        return $encoded;
    }

    /**
     * @throws ModelSchemaException When the artifact is malformed or unsupported.
     */
    public function deserialize(string $json): ModelArtifact
    {
        if (strlen($json) > self::MAX_PAYLOAD_BYTES) {
            throw ModelSchemaException::withCode(
                ModelSchemaException::OVERSIZED_PAYLOAD,
                'Model artifact exceeds the maximum serialized size.'
            );
        }

        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw ModelSchemaException::withCode(
                ModelSchemaException::MALFORMED_PAYLOAD,
                'Model artifact is not valid JSON: ' . $exception->getMessage()
            );
        }

        if (! is_array($data)) {
            throw ModelSchemaException::withCode(
                ModelSchemaException::MALFORMED_PAYLOAD,
                'Model artifact must decode to an object.'
            );
        }

        $schema_version = isset($data['schema_version']) ? (int) $data['schema_version'] : 0;
        if (! in_array($schema_version, ModelArtifact::SUPPORTED_SCHEMA_VERSIONS, true)) {
            throw ModelSchemaException::withCode(
                ModelSchemaException::UNKNOWN_SCHEMA,
                'Unsupported model schema version: ' . $schema_version
            );
        }

        $algorithm = isset($data['algorithm']) ? (string) $data['algorithm'] : '';
        if (! EstimatorFactory::isSupported($algorithm)) {
            throw ModelSchemaException::withCode(
                ModelSchemaException::UNKNOWN_ALGORITHM,
                'Unsupported model algorithm: ' . $algorithm
            );
        }

        foreach (array('id', 'version', 'payload', 'feature_spec') as $required) {
            if (! array_key_exists($required, $data)) {
                throw ModelSchemaException::withCode(
                    ModelSchemaException::MALFORMED_PAYLOAD,
                    'Model artifact is missing required field: ' . $required
                );
            }
        }

        if (isset($data['content_hash']) && is_string($data['content_hash']) && $data['content_hash'] !== '') {
            $actual = CanonicalJson::hash($data['payload']);
            if (! hash_equals($data['content_hash'], $actual)) {
                throw ModelSchemaException::withCode(
                    ModelSchemaException::CONTENT_HASH_MISMATCH,
                    'Model artifact content hash does not match its payload.'
                );
            }
        }

        if (isset($data['hmac']) && is_string($data['hmac']) && $data['hmac'] !== '') {
            if ($this->hmac_secret === null || $this->hmac_secret === '') {
                throw ModelSchemaException::withCode(
                    ModelSchemaException::HMAC_MISMATCH,
                    'Model artifact carries an HMAC but no verification secret is configured.'
                );
            }

            $actual = hash_hmac('sha256', CanonicalJson::encode($data['payload']), $this->hmac_secret);
            if (! hash_equals($data['hmac'], $actual)) {
                throw ModelSchemaException::withCode(
                    ModelSchemaException::HMAC_MISMATCH,
                    'Model artifact HMAC does not match its payload.'
                );
            }
        }

        try {
            return ModelArtifact::fromArray($data);
        } catch (\Throwable $exception) {
            throw ModelSchemaException::withCode(
                ModelSchemaException::MALFORMED_PAYLOAD,
                'Model artifact could not be hydrated: ' . $exception->getMessage()
            );
        }
    }
}
