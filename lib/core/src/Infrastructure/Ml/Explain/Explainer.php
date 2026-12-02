<?php

/**
 * Model-agnostic explanation dispatcher.
 *
 * Prefers native explanation surfaces (coefficients, tree importance,
 * centroids, support vectors) and falls back to capped permutation importance
 * for estimators that expose none. Feature names always come from the fitted
 * `FeatureSpec`.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Ml\Explain;

use Nvoos\Core\Domain\Contract\EstimatorInterface;
use Nvoos\Core\Domain\Ml\ValueObject\ExplanationReport;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Infrastructure\Ml\Algorithm\DecisionTree;
use Nvoos\Core\Infrastructure\Ml\Algorithm\KMeans;
use Nvoos\Core\Infrastructure\Ml\Algorithm\LinearRegression;
use Nvoos\Core\Infrastructure\Ml\Algorithm\LogisticRegression;
use Nvoos\Core\Infrastructure\Ml\Algorithm\RandomForest;
use Nvoos\Core\Infrastructure\Ml\Algorithm\SupportVectorMachine;
use Nvoos\Core\Infrastructure\Ml\Math\SeededRandom;

final class Explainer
{
    public const MAX_PERMUTATION_FEATURES = 25;

    public const DEFAULT_PERMUTATIONS = 5;

    private int $permutations;

    private int $seed;

    public function __construct(int $permutations = self::DEFAULT_PERMUTATIONS, int $seed = 20261202)
    {
        $this->permutations = max(1, min(50, $permutations));
        $this->seed         = $seed;
    }

    /**
     * Explain a fitted estimator.
     *
     * @param EstimatorInterface        $estimator Fitted estimator.
     * @param FeatureSpec               $spec      Fitted feature specification.
     * @param list<array<string,mixed>> $samples   Background rows for permutation fallback.
     * @param list<int|float|string>    $labels    Labels for permutation fallback.
     */
    public function explain(
        EstimatorInterface $estimator,
        FeatureSpec $spec,
        array $samples = array(),
        array $labels = array()
    ): ExplanationReport {
        if ($estimator instanceof LinearRegression) {
            return $this->fromCoefficients($estimator->coefficients(), $estimator->intercept(), 'coefficients');
        }

        if ($estimator instanceof LogisticRegression) {
            return $this->fromCoefficients(
                $estimator->coefficients(),
                $estimator->intercept(),
                'logistic_coefficients'
            );
        }

        if ($estimator instanceof DecisionTree) {
            return $this->fromImportances($estimator->featureImportances(), 'tree_importance');
        }

        if ($estimator instanceof RandomForest) {
            return $this->fromImportances(
                $estimator->featureImportances(),
                'forest_importance',
                array(
                    'n_estimators' => $estimator->getParams()['n_estimators'] ?? null,
                    'oob_score'    => $estimator->oobScore(),
                )
            );
        }

        if ($estimator instanceof KMeans) {
            return $this->fromCentroids($estimator->getCentroids(), $estimator->getAssignments());
        }

        if ($estimator instanceof SupportVectorMachine) {
            $report  = $this->permutationImportance($estimator, $spec, $samples, $labels);
            $context = $report->context;

            $context['support_vectors'] = $estimator->supportVectorCount();
            $context['kernel']          = $estimator->getParams()['kernel'] ?? null;

            return new ExplanationReport(
                $report->method,
                $report->features,
                $context,
                $report->warnings
            );
        }

        return $this->permutationImportance($estimator, $spec, $samples, $labels);
    }

    /**
     * @param array<string,float> $coefficients Feature coefficients.
     */
    private function fromCoefficients(array $coefficients, float $intercept, string $method): ExplanationReport
    {
        $features = array();
        foreach ($coefficients as $name => $coefficient) {
            $value      = (float) $coefficient;
            $features[] = array(
                'feature'     => (string) $name,
                'importance'  => abs($value),
                'coefficient' => $value,
                'direction'   => $value >= 0.0 ? 'increases' : 'decreases',
            );
        }

        return new ExplanationReport($method, self::rank($features), array('intercept' => $intercept));
    }

    /**
     * @param array<string,float> $importances Feature importances.
     * @param array<string,mixed> $context     Extra context.
     */
    private function fromImportances(array $importances, string $method, array $context = array()): ExplanationReport
    {
        $features = array();
        foreach ($importances as $name => $importance) {
            $features[] = array(
                'feature'    => (string) $name,
                'importance' => (float) $importance,
            );
        }

        return new ExplanationReport($method, self::rank($features), $context);
    }

    /**
     * @param array<int,array<string,float>> $centroids   Cluster centroids.
     * @param list<int>                      $assignments Training assignments.
     */
    private function fromCentroids(array $centroids, array $assignments): ExplanationReport
    {
        $sizes = array();
        foreach ($assignments as $cluster) {
            $sizes[$cluster] = ($sizes[$cluster] ?? 0) + 1;
        }

        $spread = array();
        foreach ($centroids as $centroid) {
            foreach ($centroid as $name => $value) {
                $spread[$name][] = (float) $value;
            }
        }

        $features = array();
        foreach ($spread as $name => $values) {
            $mean = array_sum($values) / max(1, count($values));
            $variance = 0.0;
            foreach ($values as $value) {
                $variance += ($value - $mean) ** 2;
            }

            $features[] = array(
                'feature'    => (string) $name,
                'importance' => $variance / max(1, count($values)),
            );
        }

        return new ExplanationReport(
            'centroids',
            self::rank($features),
            array(
                'centroids'     => $centroids,
                'cluster_sizes' => $sizes,
            )
        );
    }

    /**
     * Permutation importance with a cap on features and permutations.
     *
     * @param list<array<string,mixed>> $samples Background rows.
     * @param list<int|float|string>    $labels  Background labels.
     */
    private function permutationImportance(
        EstimatorInterface $estimator,
        FeatureSpec $spec,
        array $samples,
        array $labels
    ): ExplanationReport {
        $feature_names = array_slice($spec->names(), 0, self::MAX_PERMUTATION_FEATURES);

        if ($samples === array() || $labels === array() || count($samples) !== count($labels)) {
            return new ExplanationReport(
                'permutation',
                array(),
                array('permutations' => 0),
                array('explanation_background_missing')
            );
        }

        $baseline = $estimator->score($samples, $labels);
        $features = array();
        $random   = new SeededRandom($this->seed);

        foreach ($feature_names as $name) {
            $drops = array();
            for ($iteration = 0; $iteration < $this->permutations; $iteration++) {
                $shuffled = $samples;
                $column   = array();
                foreach ($samples as $index => $sample) {
                    $column[$index] = $sample[$name] ?? null;
                }

                $column = $random->shuffle($column);
                foreach ($shuffled as $index => $sample) {
                    $shuffled[$index][$name] = $column[$index];
                }

                try {
                    $drops[] = $baseline - $estimator->score($shuffled, $labels);
                } catch (\Throwable) {
                    $drops = array();
                    break;
                }
            }

            if ($drops === array()) {
                return new ExplanationReport(
                    'permutation',
                    array(),
                    array('permutations' => $this->permutations, 'baseline' => $baseline),
                    array('explanation_permutation_failed')
                );
            }

            $features[] = array(
                'feature'    => $name,
                'importance' => max(0.0, array_sum($drops) / count($drops)),
            );
        }

        return new ExplanationReport(
            'permutation',
            self::rank($features),
            array(
                'baseline'     => $baseline,
                'permutations' => $this->permutations,
                'capped'       => count($spec->names()) > count($feature_names),
            )
        );
    }

    /**
     * @param list<array<string,mixed>> $features Feature records.
     *
     * @return list<array<string,mixed>>
     */
    private static function rank(array $features): array
    {
        usort(
            $features,
            static function (array $left, array $right): int {
                return abs((float) ($right['importance'] ?? 0.0)) <=> abs((float) ($left['importance'] ?? 0.0));
            }
        );

        return $features;
    }
}
