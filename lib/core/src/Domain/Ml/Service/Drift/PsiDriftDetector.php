<?php

/**
 * PSI drift detector.
 *
 * Wraps the existing population-stability-index comparison so the router,
 * benchmark, and monitor can select PSI through the same interface as the
 * statistical detectors. The status vocabulary is unchanged: `detected`
 * means "at or above the moderate band", and `severity` is the report's own
 * `stable|moderate|significant`.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service\Drift;

use Nvoos\Core\Domain\Ml\Service\DriftDetector;
use Nvoos\Core\Domain\Ml\ValueObject\DriftReport;

final class PsiDriftDetector implements DriftDetectorInterface
{
    public const NAME = 'psi';

    /**
     * PSI at which drift is reported. This is the band edge between `stable`
     * and `moderate` in {@see DriftReport::statusFor()}.
     */
    public const DRIFT_THRESHOLD = 0.1;

    /**
     * PSI at which an alert is raised. This is the band edge between
     * `moderate` and `significant`.
     */
    public const ALERT_THRESHOLD = 0.25;

    public function __construct(private readonly ?DriftDetector $detector = null)
    {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function detect(DriftRequest $request): DriftSignal
    {
        if ($request->featureSpec === null || ! $request->hasRows()) {
            return DriftSignal::noSignal(self::NAME, 'missing_rows');
        }

        $report = ($this->detector ?? new DriftDetector())->compare(
            $request->featureSpec,
            $request->referenceRows,
            $request->currentRows,
            $request->effectiveBins()
        );

        return new DriftSignal(
            self::NAME,
            DriftReport::STATUS_STABLE !== $report->overallStatus,
            $report->overallPsi,
            self::DRIFT_THRESHOLD,
            $report->overallStatus,
            $report->features,
            array(
                'warnings'        => $report->warnings,
                'reference_rows'  => $report->referenceRows,
                'current_rows'    => $report->currentRows,
                'bins'            => $request->effectiveBins(),
                'alert_threshold' => self::ALERT_THRESHOLD,
            )
        );
    }
}
