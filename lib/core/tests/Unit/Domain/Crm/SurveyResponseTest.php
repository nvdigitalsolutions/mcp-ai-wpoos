<?php

/**
 * SurveyResponse banding and NPS summary.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Crm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Crm\SurveyResponse;
use PHPUnit\Framework\TestCase;

final class SurveyResponseTest extends TestCase
{
    public function test_scores_band_at_the_nps_boundaries(): void
    {
        $this->assertSame(SurveyResponse::PROMOTER, ( new SurveyResponse('nps', 1, 10) )->band());
        $this->assertSame(SurveyResponse::PROMOTER, ( new SurveyResponse('nps', 1, 9) )->band());
        $this->assertSame(SurveyResponse::PASSIVE, ( new SurveyResponse('nps', 1, 8) )->band());
        $this->assertSame(SurveyResponse::PASSIVE, ( new SurveyResponse('nps', 1, 7) )->band());
        $this->assertSame(SurveyResponse::DETRACTOR, ( new SurveyResponse('nps', 1, 6) )->band());
        $this->assertSame(SurveyResponse::DETRACTOR, ( new SurveyResponse('nps', 1, 0) )->band());
    }

    public function test_an_out_of_range_score_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SurveyResponse('nps', 1, 11);
    }

    public function test_nps_is_the_promoter_detractor_spread(): void
    {
        $responses = array();

        foreach (array( 10, 10, 9, 9, 9, 9, 8, 7, 6, 0 ) as $index => $score) {
            $responses[] = new SurveyResponse('nps', $index + 1, $score);
        }

        $summary = SurveyResponse::summarise($responses);

        $this->assertSame(6, $summary['promoters']);
        $this->assertSame(2, $summary['passives']);
        $this->assertSame(2, $summary['detractors']);
        $this->assertSame(10, $summary['total']);
        $this->assertSame(40.0, $summary['nps']);
    }

    public function test_an_empty_summary_is_zero_not_negative(): void
    {
        $summary = SurveyResponse::summarise(array());

        $this->assertSame(0, $summary['total']);
        $this->assertSame(0.0, $summary['nps']);
    }

    public function test_the_result_is_rounded_to_one_decimal(): void
    {
        $summary = SurveyResponse::summarise(array(
            new SurveyResponse('nps', 1, 10),
            new SurveyResponse('nps', 2, 0),
            new SurveyResponse('nps', 3, 0),
        ));

        $this->assertSame(-33.3, $summary['nps']);
    }
}
