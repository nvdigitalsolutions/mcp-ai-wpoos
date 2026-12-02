<?php

/**
 * Explainer tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Ml\Explain;

use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Infrastructure\Ml\Algorithm\DecisionTree;
use Nvoos\Core\Infrastructure\Ml\Algorithm\KMeans;
use Nvoos\Core\Infrastructure\Ml\Algorithm\KNearestNeighbors;
use Nvoos\Core\Infrastructure\Ml\Algorithm\LinearRegression;
use Nvoos\Core\Infrastructure\Ml\Algorithm\SupportVectorMachine;
use Nvoos\Core\Infrastructure\Ml\Explain\Explainer;
use PHPUnit\Framework\TestCase;

final class ExplainerTest extends TestCase
{
    public function test_linear_regression_explains_with_coefficients(): void
    {
        $samples = array();
        $labels  = array();
        for ($index = 1; $index <= 20; $index++) {
            $samples[] = array('x1' => (float) $index, 'x2' => (float) ($index % 3));
            $labels[]  = 5.0 * $index + 2.0 * ($index % 3) + 1.0;
        }

        $estimator = (new LinearRegression())->fit($samples, $labels);
        $report    = (new Explainer())->explain($estimator, new FeatureSpec(array('x1', 'x2')));

        $this->assertSame('coefficients', $report->method);
        $this->assertCount(2, $report->features);
        $this->assertArrayHasKey('intercept', $report->context);
        $this->assertSame('x1', $report->features[0]['feature']);
        $this->assertSame('increases', $report->features[0]['direction']);
    }

    public function test_decision_tree_explains_with_native_importance(): void
    {
        $samples = array();
        $labels  = array();
        for ($index = 1; $index <= 30; $index++) {
            $samples[] = array('x1' => (float) $index, 'x2' => (float) ($index % 2));
            $labels[]  = $index > 15 ? 1 : 0;
        }

        $estimator = (new DecisionTree(array('max_depth' => 3, 'seed' => 7)))->fit($samples, $labels);
        $report    = (new Explainer())->explain($estimator, new FeatureSpec(array('x1', 'x2')));

        $this->assertSame('tree_importance', $report->method);
        $this->assertNotEmpty($report->features);
        $this->assertSame('x1', $report->features[0]['feature']);
    }

    public function test_kmeans_explains_with_centroids(): void
    {
        $samples = array();
        for ($index = 0; $index < 8; $index++) {
            $samples[] = array('x' => $index < 4 ? (float) $index : (float) (100 + $index));
        }

        $estimator = (new KMeans(array('k' => 2, 'seed' => 42)))->fit($samples);
        $report    = (new Explainer())->explain($estimator, new FeatureSpec(array('x')));

        $this->assertSame('centroids', $report->method);
        $this->assertArrayHasKey('centroids', $report->context);
        $this->assertSame(8, array_sum($report->context['cluster_sizes']));
    }

    public function test_knn_falls_back_to_permutation_importance(): void
    {
        $samples = array();
        $labels  = array();
        for ($index = 1; $index <= 12; $index++) {
            $samples[] = array('x' => (float) $index);
            $labels[]  = $index > 6 ? 1 : 0;
        }

        $estimator = (new KNearestNeighbors(array('k' => 3)))->fit($samples, $labels);
        $report    = (new Explainer())->explain($estimator, new FeatureSpec(array('x')), $samples, $labels);

        $this->assertSame('permutation', $report->method);
        $this->assertNotEmpty($report->features);
    }

    public function test_missing_background_is_reported(): void
    {
        $samples = array(array('x' => 1.0), array('x' => 2.0), array('x' => 3.0), array('x' => 4.0));
        $labels  = array(0, 0, 1, 1);

        $estimator = (new KNearestNeighbors())->fit($samples, $labels);
        $report    = (new Explainer())->explain($estimator, new FeatureSpec(array('x')));

        $this->assertSame('permutation', $report->method);
        $this->assertContains('explanation_background_missing', $report->warnings);
    }

    public function test_svm_reports_support_vectors_and_kernel(): void
    {
        $samples = array();
        $labels  = array();
        for ($index = 1; $index <= 12; $index++) {
            $samples[] = array('x' => (float) $index);
            $labels[]  = $index > 6 ? 1 : 0;
        }

        $estimator = (new SupportVectorMachine(array('kernel' => 'linear', 'seed' => 3)))->fit($samples, $labels);
        $report    = (new Explainer())->explain($estimator, new FeatureSpec(array('x')), $samples, $labels);

        $this->assertArrayHasKey('support_vectors', $report->context);
        $this->assertSame('linear', $report->context['kernel']);
    }
}
