<?php

/**
 * One NPS response and the summary computed from responses.
 *
 * NPS is computed from the 0–10 score at read time: 9–10 promoter, 7–8
 * passive, 0–6 detractor; NPS = (% promoters − % detractors) × 100. It is never
 * stored as a mutable field, so a corrected score changes the trend.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use DateTimeImmutable;
use InvalidArgumentException;

final class SurveyResponse
{
    public const PROMOTER = 'promoter';
    public const PASSIVE  = 'passive';
    public const DETRACTOR = 'detractor';

    public const MAX_COMMENT = 1000;

    public function __construct(
        public readonly string $surveyId,
        public readonly int $contactId,
        public readonly int $score,
        public readonly string $comment = '',
        public readonly ?DateTimeImmutable $submittedAt = null,
    ) {
        if ($score < 0 || $score > 10) {
            throw new InvalidArgumentException('An NPS score must be between 0 and 10.');
        }

        if ($contactId <= 0) {
            throw new InvalidArgumentException('A survey response needs a contact id.');
        }

        if (strlen($comment) > self::MAX_COMMENT) {
            throw new InvalidArgumentException(sprintf('A survey comment may be at most %d characters.', self::MAX_COMMENT));
        }
    }

    public function band(): string
    {
        if ($this->score >= 9) {
            return self::PROMOTER;
        }

        return $this->score >= 7 ? self::PASSIVE : self::DETRACTOR;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'survey_id'    => $this->surveyId,
            'contact_id'   => $this->contactId,
            'score'        => $this->score,
            'band'         => $this->band(),
            'comment'      => $this->comment,
            'submitted_at' => null !== $this->submittedAt
                ? $this->submittedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
                : null,
        );
    }

    /**
     * @param list<self> $responses Responses.
     * @return array{promoters: int, passives: int, detractors: int, total: int, nps: float}
     */
    public static function summarise(array $responses): array
    {
        $promoters  = 0;
        $passives   = 0;
        $detractors = 0;

        foreach ($responses as $response) {
            if (self::PROMOTER === $response->band()) {
                ++$promoters;
            } elseif (self::DETRACTOR === $response->band()) {
                ++$detractors;
            } else {
                ++$passives;
            }
        }

        $total = count($responses);
        $nps   = 0.0;

        if ($total > 0) {
            $nps = round(( ( $promoters - $detractors ) / $total ) * 100, 1);
        }

        return array(
            'promoters'  => $promoters,
            'passives'   => $passives,
            'detractors' => $detractors,
            'total'      => $total,
            'nps'        => $nps,
        );
    }
}
