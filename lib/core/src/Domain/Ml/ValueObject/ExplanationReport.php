<?php

/**
 * Model explanation payload.
 *
 * Produced by the infrastructure explainer and surfaced by the shared ML
 * service: a model-level ranking of the features that drive predictions, plus
 * algorithm-specific context (intercept, centroids, support vectors).
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

final class ExplanationReport
{
    /**
     * @param string                             $method   Explanation strategy.
     * @param list<array<string,mixed>>          $features Ranked feature records.
     * @param array<string,mixed>                $context  Algorithm-specific context.
     * @param list<string>                       $warnings Non-fatal warnings.
     */
    public function __construct(
        public readonly string $method,
        public readonly array $features = array(),
        public readonly array $context = array(),
        public readonly array $warnings = array()
    ) {
    }

    /**
     * Highest-impact features first.
     *
     * @param int $limit Maximum records to return.
     *
     * @return list<array<string,mixed>>
     */
    public function top(int $limit = 10): array
    {
        $features = $this->features;
        usort(
            $features,
            static function (array $left, array $right): int {
                return abs((float) ($right['importance'] ?? 0.0)) <=> abs((float) ($left['importance'] ?? 0.0));
            }
        );

        return array_slice($features, 0, max(1, $limit));
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'method'   => $this->method,
            'features' => $this->features,
            'context'  => $this->context,
            'warnings' => $this->warnings,
        );
    }

    /** @param array<string,mixed> $data Serialised report. */
    public static function fromArray(array $data): self
    {
        $features = array();
        if (isset($data['features']) && is_array($data['features'])) {
            foreach ($data['features'] as $feature) {
                if (is_array($feature)) {
                    $features[] = $feature;
                }
            }
        }

        return new self(
            isset($data['method']) ? (string) $data['method'] : 'unknown',
            $features,
            isset($data['context']) && is_array($data['context']) ? $data['context'] : array(),
            isset($data['warnings']) && is_array($data['warnings'])
                ? array_values(array_map('strval', $data['warnings']))
                : array()
        );
    }
}
