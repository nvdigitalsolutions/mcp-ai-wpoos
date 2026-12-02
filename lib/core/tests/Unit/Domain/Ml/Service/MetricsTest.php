<?php

/**
 * Metric tests, including edge cases.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Service\ClassificationMetrics;
use Nvoos\Core\Domain\Ml\Service\ClusteringMetrics;
use Nvoos\Core\Domain\Ml\Service\RegressionMetrics;
use PHPUnit\Framework\TestCase;

final class MetricsTest extends TestCase
{
    public function test_regression_metrics(): void
    {
        $actual    = array(3.0, 5.0, 7.0);
        $predicted = array(3.0, 5.0, 7.0);

        $this->assertEqualsWithDelta(0.0, RegressionMetrics::mae($actual, $predicted), 1.0e-9);
        $this->assertEqualsWithDelta(1.0, RegressionMetrics::r2($actual, $predicted), 1.0e-9);
    }

    public function test_mape_returns_null_on_zero_actual(): void
    {
        $this->assertNull(RegressionMetrics::mape(array(0.0, 1.0), array(1.0, 1.0)));
    }

    public function test_classification_metrics(): void
    {
        $actual    = array(0, 1, 1, 0);
        $predicted = array(0, 1, 0, 1);

        $this->assertEqualsWithDelta(0.5, ClassificationMetrics::accuracy($actual, $predicted), 1.0e-9);

        $matrix = ClassificationMetrics::confusion_matrix($actual, $predicted);
        $this->assertSame(1, $matrix['tp']);
        $this->assertSame(1, $matrix['fp']);
        $this->assertSame(1, $matrix['tn']);
        $this->assertSame(1, $matrix['fn']);

        $this->assertEqualsWithDelta(0.5, ClassificationMetrics::precision($actual, $predicted), 1.0e-9);
        $this->assertEqualsWithDelta(0.5, ClassificationMetrics::recall($actual, $predicted), 1.0e-9);
        $this->assertEqualsWithDelta(0.5, ClassificationMetrics::f1($actual, $predicted), 1.0e-9);
    }

    public function test_roc_auc_and_log_loss(): void
    {
        $scores = array(0.1, 0.9, 0.8, 0.2);
        $this->assertEqualsWithDelta(1.0, (float) ClassificationMetrics::roc_auc(array(0, 1, 1, 0), $scores), 1.0e-9);
        $this->assertGreaterThan(0.0, ClassificationMetrics::log_loss(array(0, 1, 1, 0), $scores));
    }

    public function test_clustering_metrics(): void
    {
        $samples = array(
            array('x' => 0.0),
            array('x' => 1.0),
            array('x' => 10.0),
            array('x' => 11.0),
        );
        $centroids   = array(array('x' => 0.5), array('x' => 10.5));
        $assignments = array(0, 0, 1, 1);

        $this->assertEqualsWithDelta(1.0, ClusteringMetrics::inertia($samples, $centroids, $assignments), 1.0e-9);
        $this->assertNotNull(ClusteringMetrics::silhouette($samples, $assignments));
    }
}
