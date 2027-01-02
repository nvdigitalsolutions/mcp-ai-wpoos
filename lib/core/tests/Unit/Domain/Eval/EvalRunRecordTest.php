<?php

/**
 * Tests for the eval run pin.
 *
 * The record is what makes a run comparable, so these pin the two ways it can
 * lie: naming a dataset tag whose content has moved, or carrying a decoding
 * value that cannot survive a round trip.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

// phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames.evalFound -- False positive: PHP 8.0+ allows reserved keywords as namespace segments.
namespace Nvoos\Core\Tests\Unit\Domain\Eval;

use Nvoos\Core\Domain\Service\Eval\DatasetVersioner;
use Nvoos\Core\Domain\ValueObject\Eval\DatasetVersion;
use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;
use Nvoos\Core\Domain\ValueObject\Eval\EvalRunRecord;
use PHPUnit\Framework\TestCase;

final class EvalRunRecordTest extends TestCase
{
    private const SCHEMA_HASH = 'sha256:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function test_a_matching_run_pins_the_version(): void
    {
        $version = self::version();
        $run     = self::record($version->tag, $version->contentHash);

        $this->assertTrue($run->pins($version));
    }

    public function test_a_different_hash_does_not_pin(): void
    {
        $version = self::version();
        $run     = self::record(
            $version->tag,
            'sha256:cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc'
        );

        $this->assertFalse($run->pins($version));
    }

    public function test_a_different_tag_does_not_pin(): void
    {
        $version = self::version();
        $run     = self::record('staging', $version->contentHash);

        $this->assertFalse($run->pins($version));
    }

    public function test_float_decoding_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::record('prod', self::version()->contentHash, array('temperature' => 0.2));
    }

    public function test_a_run_needs_at_least_one_repetition(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::record('prod', self::version()->contentHash, array(), 0);
    }

    public function test_an_unknown_judge_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::record('prod', self::version()->contentHash, array(), 1, 'vibes');
    }

    public function test_a_record_round_trips(): void
    {
        $run = self::record('prod', self::version()->contentHash);

        $this->assertSame($run->toArray(), EvalRunRecord::fromArray($run->toArray())->toArray());
    }

    public function test_scalar_decoding_survives_the_record(): void
    {
        $run = self::record(
            'prod',
            self::version()->contentHash,
            array('temperature' => '0.2', 'top_p' => 1, 'seed' => 42, 'stream' => false, 'stop' => null)
        );

        $this->assertSame($run->decoding, EvalRunRecord::fromArray($run->toArray())->decoding);
    }

    private static function version(): DatasetVersion
    {
        $item = new EvalItem(
            'case-01',
            array('question' => 'how?'),
            array('answer' => 'so.'),
            EvalItem::SPLIT_TRAIN,
            array(
                'source'       => 'synthetic',
                'source_id'    => 'seed-case-01',
                'created_at'   => '2026-12-01T00:00:00Z',
                'pii_scrubbed' => true,
            )
        );

        return (new DatasetVersioner())->version(
            array($item),
            self::SCHEMA_HASH,
            'prod',
            '2026-12-03T00:00:00Z'
        );
    }

    /**
     * @param array<string, string|int|bool|null> $decoding Decoding parameters.
     */
    private static function record(
        string $tag,
        string $hash,
        array $decoding = array('temperature' => '0.2'),
        int $repetitions = 1,
        string $judge = EvalRunRecord::JUDGE_DETERMINISTIC
    ): EvalRunRecord {
        return new EvalRunRecord(
            'run-001',
            $tag,
            $hash,
            'prompt-v3',
            'openai',
            'gpt-5.2',
            $decoding,
            $judge,
            $repetitions,
            '2026-12-03T00:00:00Z',
            'trace-001'
        );
    }
}
