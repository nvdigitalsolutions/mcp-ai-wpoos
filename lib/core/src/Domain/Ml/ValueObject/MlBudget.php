<?php

/**
 * Machine-learning resource budget.
 *
 * A caller may lower a cap but never raise it above the engine defaults.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

final class MlBudget
{
    public const MAX_ROWS          = 100000;
    public const MAX_FEATURES      = 200;
    public const MAX_TREES         = 100;
    public const MAX_DEPTH         = 12;
    public const MAX_SECONDS       = 600;
    public const MAX_PAYLOAD_BYTES = 1048576;

    public readonly int $maxRows;
    public readonly int $maxFeatures;
    public readonly int $maxTrees;
    public readonly int $maxDepth;
    public readonly int $maxSeconds;
    public readonly int $maxPayloadBytes;

    public function __construct(
        int $maxRows = self::MAX_ROWS,
        int $maxFeatures = self::MAX_FEATURES,
        int $maxTrees = self::MAX_TREES,
        int $maxDepth = self::MAX_DEPTH,
        int $maxSeconds = self::MAX_SECONDS,
        int $maxPayloadBytes = self::MAX_PAYLOAD_BYTES
    ) {
        $this->maxRows          = max(1, min($maxRows, self::MAX_ROWS));
        $this->maxFeatures      = max(1, min($maxFeatures, self::MAX_FEATURES));
        $this->maxTrees         = max(1, min($maxTrees, self::MAX_TREES));
        $this->maxDepth         = max(1, min($maxDepth, self::MAX_DEPTH));
        $this->maxSeconds       = max(1, min($maxSeconds, self::MAX_SECONDS));
        $this->maxPayloadBytes  = max(1024, min($maxPayloadBytes, self::MAX_PAYLOAD_BYTES));
    }

    /** @return array<string,int> */
    public function toArray(): array
    {
        return array(
            'max_rows'          => $this->maxRows,
            'max_features'      => $this->maxFeatures,
            'max_trees'         => $this->maxTrees,
            'max_depth'         => $this->maxDepth,
            'max_seconds'       => $this->maxSeconds,
            'max_payload_bytes' => $this->maxPayloadBytes,
        );
    }

    /** @param array<string,mixed> $data Serialised budget. */
    public static function fromArray(array $data): self
    {
        return new self(
            isset($data['max_rows']) ? (int) $data['max_rows'] : self::MAX_ROWS,
            isset($data['max_features']) ? (int) $data['max_features'] : self::MAX_FEATURES,
            isset($data['max_trees']) ? (int) $data['max_trees'] : self::MAX_TREES,
            isset($data['max_depth']) ? (int) $data['max_depth'] : self::MAX_DEPTH,
            isset($data['max_seconds']) ? (int) $data['max_seconds'] : self::MAX_SECONDS,
            isset($data['max_payload_bytes']) ? (int) $data['max_payload_bytes'] : self::MAX_PAYLOAD_BYTES
        );
    }
}
