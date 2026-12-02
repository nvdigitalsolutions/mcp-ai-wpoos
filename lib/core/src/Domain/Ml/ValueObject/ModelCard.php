<?php

/**
 * Governance record generated for a trained model.
 *
 * The card is generated from the artifact and evaluation report; it is never
 * hand-authored in the normal path.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

final class ModelCard
{
    /**
     * @param array<string,mixed>          $factors              Intended factors.
     * @param array<string,string>         $trainingWindow       Window with `from` and `to`.
     * @param array<string,float|int|null> $metrics              Metric results.
     * @param array<string,float|int|null> $baseline             Baseline metrics.
     * @param array<string,mixed>          $calibration          Calibration report.
     * @param array<string,mixed>          $evaluationData       Evaluation provenance.
     * @param list<string>                 $caveats              Known caveats and warnings.
     * @param list<string>                 $piiFlags             PII-bearing feature names.
     * @param list<string>                 $ethicalConsiderations Ethical notes.
     */
    public function __construct(
        public readonly string $intendedUse = '',
        public readonly string $outOfScope = '',
        public readonly array $factors = array(),
        public readonly array $trainingWindow = array(),
        public readonly int $rowCount = 0,
        public readonly int $featureCount = 0,
        public readonly string $labelDefinition = '',
        public readonly array $metrics = array(),
        public readonly array $baseline = array(),
        public readonly array $calibration = array(),
        public readonly array $evaluationData = array(),
        public readonly array $caveats = array(),
        public readonly array $piiFlags = array(),
        public readonly array $ethicalConsiderations = array(),
        public readonly string $owner = '',
        public readonly string $approver = '',
        public readonly string $createdAt = ''
    ) {
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'intended_use'             => $this->intendedUse,
            'out_of_scope'             => $this->outOfScope,
            'factors'                  => $this->factors,
            'training_window'          => $this->trainingWindow,
            'row_count'                => $this->rowCount,
            'feature_count'            => $this->featureCount,
            'label_definition'         => $this->labelDefinition,
            'metrics'                  => $this->metrics,
            'baseline'                 => $this->baseline,
            'calibration'              => $this->calibration,
            'evaluation_data'          => $this->evaluationData,
            'caveats'                  => $this->caveats,
            'pii_flags'                => $this->piiFlags,
            'ethical_considerations'   => $this->ethicalConsiderations,
            'owner'                    => $this->owner,
            'approver'                 => $this->approver,
            'created_at'               => $this->createdAt,
        );
    }

    /** @param array<string,mixed> $data Serialised card. */
    public static function fromArray(array $data): self
    {
        $factors = isset($data['factors']) && is_array($data['factors']) ? $data['factors'] : array();

        $trainingWindow = array();
        if (isset($data['training_window']) && is_array($data['training_window'])) {
            foreach ($data['training_window'] as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $trainingWindow[$key] = $value;
                }
            }
        }

        $metrics = array();
        if (isset($data['metrics']) && is_array($data['metrics'])) {
            foreach ($data['metrics'] as $key => $value) {
                if (is_string($key) && ($value === null || is_float($value) || is_int($value))) {
                    $metrics[$key] = $value;
                }
            }
        }

        $baseline = array();
        if (isset($data['baseline']) && is_array($data['baseline'])) {
            foreach ($data['baseline'] as $key => $value) {
                if (is_string($key) && ($value === null || is_float($value) || is_int($value))) {
                    $baseline[$key] = $value;
                }
            }
        }

        $calibration = isset($data['calibration']) && is_array($data['calibration']) ? $data['calibration'] : array();
        $evaluationData = isset($data['evaluation_data']) && is_array($data['evaluation_data']) ? $data['evaluation_data'] : array();

        return new self(
            isset($data['intended_use']) ? (string) $data['intended_use'] : '',
            isset($data['out_of_scope']) ? (string) $data['out_of_scope'] : '',
            $factors,
            $trainingWindow,
            isset($data['row_count']) ? (int) $data['row_count'] : 0,
            isset($data['feature_count']) ? (int) $data['feature_count'] : 0,
            isset($data['label_definition']) ? (string) $data['label_definition'] : '',
            $metrics,
            $baseline,
            $calibration,
            $evaluationData,
            self::stringList($data['caveats'] ?? array()),
            self::stringList($data['pii_flags'] ?? array()),
            self::stringList($data['ethical_considerations'] ?? array()),
            isset($data['owner']) ? (string) $data['owner'] : '',
            isset($data['approver']) ? (string) $data['approver'] : '',
            isset($data['created_at']) ? (string) $data['created_at'] : ''
        );
    }

    /**
     * @param mixed $value Candidate list.
     *
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return array();
        }

        $result = array();
        foreach ($value as $item) {
            if (is_string($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }
}
