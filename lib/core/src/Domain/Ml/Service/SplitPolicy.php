<?php

/**
 * Split-policy selection and application.
 *
 * Policy order (first match wins): explicit temporal, explicit group,
 * stratified for imbalanced classification, otherwise random. A random request
 * is overridden when a time or entity key is present unless the caller opts
 * out explicitly.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use InvalidArgumentException;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;

final class SplitPolicy
{
    /**
     * @param list<array<string,mixed>> $rows   Training rows.
     * @param list<int|float|string>    $labels Labels.
     *
     * @return array{
     *     policy:string,
     *     target:string,
     *     time_key:string|null,
     *     entity_key:string|null,
     *     test_size:float,
     *     gap:int,
     *     seed:int|null,
     *     overridden:bool,
     *     warnings:list<string>
     * }
     */
    public static function decide(
        TrainingRequest $request,
        array $rows,
        array $labels,
        bool $classifier,
        ?int $seed
    ): array {
        $target   = $request->target !== ''
            ? $request->target
            : ($request->featureSpec?->targetKey() ?? '');
        $time_key = $request->timeKey ?? $request->featureSpec?->timeKey();
        $entity_key = $request->entityKey ?? $request->featureSpec?->entityKey();
        $policy   = $request->splitPolicy;
        $warnings = array();
        $overridden = false;

        if ($policy === TrainingRequest::SPLIT_AUTO) {
            if ($time_key !== null && $time_key !== '') {
                $policy = TrainingRequest::SPLIT_TEMPORAL;
            } elseif ($entity_key !== null && $entity_key !== '') {
                $policy = TrainingRequest::SPLIT_GROUP;
            } elseif ($classifier && self::minorityRatio($labels) < 0.2) {
                $policy = TrainingRequest::SPLIT_STRATIFIED;
            } else {
                $policy = TrainingRequest::SPLIT_RANDOM;
            }
        }

        if (
            $policy === TrainingRequest::SPLIT_RANDOM
            && $time_key !== null
            && $time_key !== ''
            && ! $request->allowRandomSplit
        ) {
            $policy = TrainingRequest::SPLIT_TEMPORAL;
            $overridden = true;
            $warnings[] = 'temporal_split_forced';
        } elseif (
            $policy === TrainingRequest::SPLIT_RANDOM
            && $entity_key !== null
            && $entity_key !== ''
            && ! $request->allowRandomSplit
        ) {
            $policy = TrainingRequest::SPLIT_GROUP;
            $overridden = true;
            $warnings[] = 'group_split_forced';
        }

        if ($policy === TrainingRequest::SPLIT_TEMPORAL && ($time_key === null || $time_key === '')) {
            throw new InvalidArgumentException('Temporal split requires a time key.');
        }

        if ($policy === TrainingRequest::SPLIT_GROUP && ($entity_key === null || $entity_key === '')) {
            throw new InvalidArgumentException('Group split requires an entity key.');
        }

        if ($policy === TrainingRequest::SPLIT_STRATIFIED && (! $classifier || $labels === array() || $target === '')) {
            $policy = TrainingRequest::SPLIT_RANDOM;
            $warnings[] = 'stratified_not_applicable';
        }

        return array(
            'policy'     => $policy,
            'target'     => $target,
            'time_key'   => $time_key,
            'entity_key' => $entity_key,
            'test_size'  => $request->testSize,
            'gap'        => $request->gap,
            'seed'       => $seed,
            'overridden' => $overridden,
            'warnings'   => $warnings,
        );
    }

    /**
     * @param list<array<string,mixed>> $rows     Rows.
     * @param array<string,mixed>       $decision Decision from decide().
     *
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    public static function split(array $rows, array $decision): array
    {
        $policy = (string) ($decision['policy'] ?? TrainingRequest::SPLIT_RANDOM);

        return match ($policy) {
            TrainingRequest::SPLIT_TEMPORAL => TimeSeriesCrossValidator::trainTest(
                $rows,
                (string) ($decision['time_key'] ?? ''),
                (float) ($decision['test_size'] ?? 0.2),
                (int) ($decision['gap'] ?? 0)
            ),
            TrainingRequest::SPLIT_GROUP => GroupKFold::trainTest(
                $rows,
                (string) ($decision['entity_key'] ?? ''),
                (float) ($decision['test_size'] ?? 0.2),
                isset($decision['seed']) ? (int) $decision['seed'] : null
            ),
            TrainingRequest::SPLIT_STRATIFIED => TrainTestSplitter::stratified(
                $rows,
                (string) ($decision['target'] ?? ''),
                (float) ($decision['test_size'] ?? 0.2),
                isset($decision['seed']) ? (int) $decision['seed'] : null
            ),
            default => TrainTestSplitter::random(
                $rows,
                (float) ($decision['test_size'] ?? 0.2),
                isset($decision['seed']) ? (int) $decision['seed'] : null
            ),
        };
    }

    /**
     * @param list<int|float|string> $labels Labels.
     */
    private static function minorityRatio(array $labels): float
    {
        if ($labels === array()) {
            return 1.0;
        }

        $counts = array();
        foreach ($labels as $label) {
            $key = (string) $label;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return min($counts) / count($labels);
    }
}
