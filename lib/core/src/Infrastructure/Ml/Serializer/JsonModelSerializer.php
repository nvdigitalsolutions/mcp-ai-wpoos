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
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;

final class JsonModelSerializer
{
    public const MAX_PAYLOAD_BYTES = 1048576;

    /**
     * @throws ModelSchemaException When the artifact cannot be encoded.
     */
    public function serialize(ModelArtifact $artifact): string
    {
        try {
            $encoded = json_encode($artifact->toArray(), JSON_THROW_ON_ERROR);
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
        if ($schema_version !== ModelArtifact::SCHEMA_VERSION) {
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
