<?php

/**
 * Binary support vector machine with linear and RBF kernels.
 *
 * Trained with sequential minimal optimisation (SMO). The kernel matrix is
 * O(n²), so a row ceiling is enforced rather than allowing a request to
 * exhaust memory.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Ml\Algorithm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\ClassifierInterface;
use Nvoos\Core\Domain\Ml\Exception\EstimatorNotFittedException;
use Nvoos\Core\Domain\Ml\Exception\InvalidTrainingDataException;
use Nvoos\Core\Domain\Ml\Service\ClassificationMetrics;
use Nvoos\Core\Infrastructure\Ml\Math\Distance;
use Nvoos\Core\Infrastructure\Ml\Math\SeededRandom;
use Nvoos\Core\Infrastructure\Ml\Math\Stats;

final class SupportVectorMachine implements ClassifierInterface
{
    private const MAX_TRAINING_ROWS = 2000;

    private float $c;

    private string $kernel;

    private string|float $gamma;

    private int $max_iter;

    private float $tolerance;

    private ?int $seed;

    /** @var list<string> */
    private array $feature_names = array();

    /** @var list<array<string,float>> */
    private array $samples = array();

    /** @var list<float> */
    private array $alpha = array();

    /** @var list<int> */
    private array $signs = array();

    private float $bias = 0.0;

    private float $gamma_value = 0.0;

    /** @var list<int|float|string> */
    private array $classes = array();

    private bool $fitted = false;

    /**
     * @param array<string,mixed> $params Hyperparameters.
     */
    public function __construct(array $params = array())
    {
        $this->c             = isset($params['C']) ? (float) $params['C'] : 1.0;
        $this->kernel        = isset($params['kernel']) ? (string) $params['kernel'] : 'linear';
        $this->gamma         = isset($params['gamma']) ? $params['gamma'] : 'scale';
        $this->max_iter      = isset($params['max_iter']) ? max(1, (int) $params['max_iter']) : 1000;
        $this->tolerance     = isset($params['tolerance']) ? (float) $params['tolerance'] : 1.0e-4;
        $this->seed          = isset($params['seed']) ? (int) $params['seed'] : null;

        if (! in_array($this->kernel, array('linear', 'rbf'), true)) {
            throw new InvalidArgumentException('SupportVectorMachine kernel must be linear or rbf.');
        }

        if ($this->c <= 0.0) {
            throw new InvalidArgumentException('SupportVectorMachine C must be > 0.');
        }
    }

    public function fit(array $samples, array $labels = array()): self
    {
        if ($samples === array() || count($samples) !== count($labels)) {
            throw new InvalidTrainingDataException('SupportVectorMachine requires samples and matching labels.');
        }

        if (count($samples) > self::MAX_TRAINING_ROWS) {
            throw new InvalidTrainingDataException('SupportVectorMachine training set exceeds the kernel-matrix ceiling.');
        }

        $this->feature_names = array_keys($samples[0]);
        $this->classes       = array();
        foreach ($labels as $label) {
            if (! in_array($label, $this->classes, true)) {
                $this->classes[] = $label;
            }
        }

        if (count($this->classes) !== 2) {
            throw new InvalidTrainingDataException('SupportVectorMachine supports exactly two classes.');
        }

        $this->samples = array();
        $this->signs   = array();
        foreach ($samples as $index => $sample) {
            $this->samples[] = $this->point($sample);
            $this->signs[]   = $labels[$index] === $this->classes[1] ? 1 : -1;
        }

        $this->gamma_value = $this->resolve_gamma();

        $count          = count($this->samples);
        $this->alpha    = array_fill(0, $count, 0.0);
        $this->bias     = 0.0;
        $random         = new SeededRandom($this->seed);
        $kernel_matrix  = $this->kernel_matrix();

        for ($iteration = 0; $iteration < $this->max_iter; ++$iteration) {
            $changed = 0;

            for ($i = 0; $i < $count; ++$i) {
                $error_i = $this->decision_from_kernel($kernel_matrix, $i) - $this->signs[$i];

                if (! $this->violates_kkt($i, $error_i)) {
                    continue;
                }

                $j = $random->int(0, $count - 1);
                if ($j === $i) {
                    continue;
                }

                $error_j = $this->decision_from_kernel($kernel_matrix, $j) - $this->signs[$j];

                $alpha_i_old = $this->alpha[$i];
                $alpha_j_old = $this->alpha[$j];

                if ($this->signs[$i] !== $this->signs[$j]) {
                    $lower = max(0.0, $alpha_j_old - $alpha_i_old);
                    $upper = min($this->c, $this->c + $alpha_j_old - $alpha_i_old);
                } else {
                    $lower = max(0.0, $alpha_i_old + $alpha_j_old - $this->c);
                    $upper = min($this->c, $alpha_i_old + $alpha_j_old);
                }

                if ($lower >= $upper) {
                    continue;
                }

                $eta = 2.0 * $kernel_matrix[$i][$j] - $kernel_matrix[$i][$i] - $kernel_matrix[$j][$j];
                if ($eta >= 0.0) {
                    continue;
                }

                $alpha_j = $alpha_j_old - ($this->signs[$j] * ($error_i - $error_j)) / $eta;
                $alpha_j = min($upper, max($lower, $alpha_j));

                if (abs($alpha_j - $alpha_j_old) < 1.0e-5) {
                    continue;
                }

                $alpha_i = $alpha_i_old + $this->signs[$i] * $this->signs[$j] * ($alpha_j_old - $alpha_j);

                $bias_1 = $this->bias - $error_i
                    - $this->signs[$i] * ($alpha_i - $alpha_i_old) * $kernel_matrix[$i][$i]
                    - $this->signs[$j] * ($alpha_j - $alpha_j_old) * $kernel_matrix[$i][$j];
                $bias_2 = $this->bias - $error_j
                    - $this->signs[$i] * ($alpha_i - $alpha_i_old) * $kernel_matrix[$i][$j]
                    - $this->signs[$j] * ($alpha_j - $alpha_j_old) * $kernel_matrix[$j][$j];

                $this->alpha[$i] = $alpha_i;
                $this->alpha[$j] = $alpha_j;

                if ($alpha_i > 0.0 && $alpha_i < $this->c) {
                    $this->bias = $bias_1;
                } elseif ($alpha_j > 0.0 && $alpha_j < $this->c) {
                    $this->bias = $bias_2;
                } else {
                    $this->bias = ($bias_1 + $bias_2) / 2.0;
                }

                ++$changed;
            }

            if (0 === $changed) {
                break;
            }
        }

        $this->fitted = true;

        return $this;
    }

    public function predict(array $samples): array
    {
        $decisions = $this->decision_function($samples);
        $predictions = array();

        foreach ($decisions as $decision) {
            $predictions[] = $decision >= 0.0 ? $this->classes[1] : $this->classes[0];
        }

        return $predictions;
    }

    public function predict_proba(array $samples): array
    {
        $decisions = $this->decision_function($samples);
        $result    = array();

        foreach ($decisions as $decision) {
            $positive = Stats::sigmoid($decision);
            $result[] = array(
                (string) $this->classes[0] => 1.0 - $positive,
                (string) $this->classes[1] => $positive,
            );
        }

        return $result;
    }

    public function score(array $samples, array $labels): float
    {
        return ClassificationMetrics::accuracy($labels, $this->predict($samples));
    }

    /** @return array<string,mixed> */
    public function get_params(): array
    {
        return array(
            'C'         => $this->c,
            'kernel'    => $this->kernel,
            'gamma'     => $this->gamma,
            'max_iter'  => $this->max_iter,
            'tolerance' => $this->tolerance,
            'seed'      => $this->seed,
        );
    }

    public function set_params(array $params): self
    {
        if (array_key_exists('C', $params)) {
            $c = (float) $params['C'];
            if ($c <= 0.0) {
                throw new InvalidArgumentException('SupportVectorMachine C must be > 0.');
            }
            $this->c = $c;
        }
        if (array_key_exists('kernel', $params)) {
            $kernel = (string) $params['kernel'];
            if (! in_array($kernel, array('linear', 'rbf'), true)) {
                throw new InvalidArgumentException('SupportVectorMachine kernel must be linear or rbf.');
            }
            $this->kernel = $kernel;
        }
        if (array_key_exists('gamma', $params)) {
            $this->gamma = $params['gamma'];
        }
        if (array_key_exists('max_iter', $params)) {
            $this->max_iter = max(1, (int) $params['max_iter']);
        }
        if (array_key_exists('tolerance', $params)) {
            $this->tolerance = (float) $params['tolerance'];
        }
        if (array_key_exists('seed', $params)) {
            $this->seed = $params['seed'] === null ? null : (int) $params['seed'];
        }

        return $this;
    }

    public function is_fitted(): bool
    {
        return $this->fitted;
    }

    public function support_vector_count(): int
    {
        $count = 0;
        foreach ($this->alpha as $alpha) {
            if ($alpha > 1.0e-8) {
                ++$count;
            }
        }

        return $count;
    }

    /** @return array<string,mixed> */
    public function export(): array
    {
        return array(
            'samples'       => $this->samples,
            'alpha'         => $this->alpha,
            'signs'         => $this->signs,
            'bias'          => $this->bias,
            'gamma_value'   => $this->gamma_value,
            'classes'       => $this->classes,
            'feature_names' => $this->feature_names,
            'params'        => $this->get_params(),
        );
    }

    /**
     * @param array<string,mixed> $state Exported state.
     */
    public static function import(array $state): self
    {
        $svm = new self(isset($state['params']) && is_array($state['params']) ? $state['params'] : array());

        $samples = array();
        if (isset($state['samples']) && is_array($state['samples'])) {
            foreach ($state['samples'] as $sample) {
                if (is_array($sample)) {
                    $point = array();
                    foreach ($sample as $name => $value) {
                        $point[(string) $name] = (float) $value;
                    }
                    $samples[] = $point;
                }
            }
        }
        $svm->samples = $samples;

        $alpha = array();
        if (isset($state['alpha']) && is_array($state['alpha'])) {
            foreach ($state['alpha'] as $value) {
                $alpha[] = (float) $value;
            }
        }
        $svm->alpha = $alpha;

        $signs = array();
        if (isset($state['signs']) && is_array($state['signs'])) {
            foreach ($state['signs'] as $value) {
                $signs[] = (int) $value;
            }
        }
        $svm->signs = $signs;

        $svm->bias        = isset($state['bias']) ? (float) $state['bias'] : 0.0;
        $svm->gamma_value = isset($state['gamma_value']) ? (float) $state['gamma_value'] : 0.0;
        $svm->classes     = isset($state['classes']) && is_array($state['classes'])
            ? array_values($state['classes'])
            : array();
        $svm->feature_names = isset($state['feature_names']) && is_array($state['feature_names'])
            ? array_values(array_map('strval', $state['feature_names']))
            : array();
        $svm->fitted = $samples !== array() && $alpha !== array();

        return $svm;
    }

    /**
     * @param list<array<string,float|int>> $samples Samples.
     *
     * @return list<float>
     */
    private function decision_function(array $samples): array
    {
        if (! $this->fitted) {
            throw new EstimatorNotFittedException('SupportVectorMachine has not been fitted.');
        }

        $decisions = array();
        foreach ($samples as $sample) {
            $point    = $this->point($sample);
            $decision = $this->bias;

            foreach ($this->samples as $index => $support) {
                if ($this->alpha[$index] <= 0.0) {
                    continue;
                }
                $decision += $this->alpha[$index] * $this->signs[$index] * $this->kernel_value($support, $point);
            }

            $decisions[] = $decision;
        }

        return $decisions;
    }

    /**
     * @param list<list<float>> $kernel Kernel matrix.
     */
    private function decision_from_kernel(array $kernel, int $index): float
    {
        $sum = $this->bias;
        foreach ($this->alpha as $j => $alpha) {
            if ($alpha > 0.0) {
                $sum += $alpha * $this->signs[$j] * $kernel[$j][$index];
            }
        }

        return $sum;
    }

    private function violates_kkt(int $index, float $error): bool
    {
        $y = $this->signs[$index];

        return ($y * $error < -$this->tolerance && $this->alpha[$index] < $this->c)
            || ($y * $error > $this->tolerance && $this->alpha[$index] > 0.0);
    }

    /**
     * @return list<list<float>>
     */
    private function kernel_matrix(): array
    {
        $matrix = array();
        foreach ($this->samples as $left) {
            $row = array();
            foreach ($this->samples as $right) {
                $row[] = $this->kernel_value($left, $right);
            }
            $matrix[] = $row;
        }

        return $matrix;
    }

    /**
     * @param array<string,float> $left  First point.
     * @param array<string,float> $right Second point.
     */
    private function kernel_value(array $left, array $right): float
    {
        if ('rbf' === $this->kernel) {
            return exp(-$this->gamma_value * Distance::squared_euclidean($left, $right));
        }

        $sum = 0.0;
        foreach ($left as $name => $value) {
            $sum += $value * ($right[$name] ?? 0.0);
        }

        return $sum;
    }

    private function resolve_gamma(): float
    {
        if (is_numeric($this->gamma)) {
            return max(1.0e-9, (float) $this->gamma);
        }

        $count = count($this->samples);
        if (0 === $count) {
            return 1.0;
        }

        $variance = 0.0;
        foreach ($this->feature_names as $name) {
            $values = array();
            foreach ($this->samples as $sample) {
                $values[] = $sample[$name];
            }
            $variance += Stats::variance($values);
        }

        $variance = max(1.0e-9, $variance / max(1, count($this->feature_names)));

        return 1.0 / $variance;
    }

    /**
     * @param array<string,float|int> $sample Sample.
     *
     * @return array<string,float>
     */
    private function point(array $sample): array
    {
        $point = array();
        foreach ($this->feature_names as $name) {
            if (! array_key_exists($name, $sample) || ! is_numeric($sample[$name])) {
                throw new InvalidTrainingDataException('SupportVectorMachine input is missing ' . $name . '.');
            }
            $point[$name] = (float) $sample[$name];
        }

        return $point;
    }
}
