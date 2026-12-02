<?php

/**
 * Estimator factory and JSON-safe state dispatcher.
 *
 * The factory is the allow-list boundary: only the eight supported algorithms
 * can be created or hydrated from stored state.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Ml;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\EstimatorInterface;
use Nvoos\Core\Infrastructure\Ml\Algorithm\DecisionTree;
use Nvoos\Core\Infrastructure\Ml\Algorithm\KMeans;
use Nvoos\Core\Infrastructure\Ml\Algorithm\KNearestNeighbors;
use Nvoos\Core\Infrastructure\Ml\Algorithm\LinearRegression;
use Nvoos\Core\Infrastructure\Ml\Algorithm\LogisticRegression;
use Nvoos\Core\Infrastructure\Ml\Algorithm\NaiveBayes;
use Nvoos\Core\Infrastructure\Ml\Algorithm\RandomForest;
use Nvoos\Core\Infrastructure\Ml\Algorithm\SupportVectorMachine;

final class EstimatorFactory
{
    public const LINEAR_REGRESSION      = 'linear_regression';
    public const LOGISTIC_REGRESSION    = 'logistic_regression';
    public const DECISION_TREE          = 'decision_tree';
    public const RANDOM_FOREST          = 'random_forest';
    public const K_NEAREST_NEIGHBORS    = 'k_nearest_neighbors';
    public const SUPPORT_VECTOR_MACHINE = 'support_vector_machine';
    public const K_MEANS                = 'k_means';
    public const NAIVE_BAYES            = 'naive_bayes';

    /** @var list<string> */
    public const ALGORITHMS = array(
        self::LINEAR_REGRESSION,
        self::LOGISTIC_REGRESSION,
        self::DECISION_TREE,
        self::RANDOM_FOREST,
        self::K_NEAREST_NEIGHBORS,
        self::SUPPORT_VECTOR_MACHINE,
        self::K_MEANS,
        self::NAIVE_BAYES,
    );

    /**
     * @param array<string,mixed> $params Hyperparameters.
     */
    public static function create(string $algorithm, array $params = array()): EstimatorInterface
    {
        return match ($algorithm) {
            self::LINEAR_REGRESSION      => new LinearRegression($params),
            self::LOGISTIC_REGRESSION    => new LogisticRegression($params),
            self::DECISION_TREE          => new DecisionTree($params),
            self::RANDOM_FOREST          => new RandomForest($params),
            self::K_NEAREST_NEIGHBORS    => new KNearestNeighbors($params),
            self::SUPPORT_VECTOR_MACHINE => new SupportVectorMachine($params),
            self::K_MEANS                => new KMeans($params),
            self::NAIVE_BAYES            => new NaiveBayes($params),
            default                      => throw new InvalidArgumentException('Unsupported ML algorithm: ' . $algorithm),
        };
    }

    /**
     * @param array<string,mixed> $state Exported estimator state.
     */
    public static function import(string $algorithm, array $state): EstimatorInterface
    {
        return match ($algorithm) {
            self::LINEAR_REGRESSION      => LinearRegression::import($state),
            self::LOGISTIC_REGRESSION    => LogisticRegression::import($state),
            self::DECISION_TREE          => DecisionTree::import($state),
            self::RANDOM_FOREST          => RandomForest::import($state),
            self::K_NEAREST_NEIGHBORS    => KNearestNeighbors::import($state),
            self::SUPPORT_VECTOR_MACHINE => SupportVectorMachine::import($state),
            self::K_MEANS                => KMeans::import($state),
            self::NAIVE_BAYES            => NaiveBayes::import($state),
            default                      => throw new InvalidArgumentException('Unsupported ML algorithm: ' . $algorithm),
        };
    }

    /**
     * @return array<string,mixed>
     */
    public static function export(EstimatorInterface $estimator): array
    {
        if ($estimator instanceof LinearRegression) {
            return $estimator->export();
        }
        if ($estimator instanceof LogisticRegression) {
            return $estimator->export();
        }
        if ($estimator instanceof DecisionTree) {
            return $estimator->export();
        }
        if ($estimator instanceof RandomForest) {
            return $estimator->export();
        }
        if ($estimator instanceof KNearestNeighbors) {
            return $estimator->export();
        }
        if ($estimator instanceof SupportVectorMachine) {
            return $estimator->export();
        }
        if ($estimator instanceof KMeans) {
            return $estimator->export();
        }
        if ($estimator instanceof NaiveBayes) {
            return $estimator->export();
        }

        throw new InvalidArgumentException('Estimator is not one of the supported ML algorithms.');
    }

    public static function is_supported(string $algorithm): bool
    {
        return in_array($algorithm, self::ALGORITHMS, true);
    }
}
