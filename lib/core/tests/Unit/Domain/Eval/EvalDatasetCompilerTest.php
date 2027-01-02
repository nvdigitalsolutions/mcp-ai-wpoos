<?php

/**
 * Tests for the deterministic dataset compiler.
 *
 * The properties pinned here are the ones a pilot depends on: dedupe is
 * order-independent, a conflicting input is reported instead of collapsed,
 * the same seed always produces the same partition, every non-zero split sees
 * a small flow, and the holdout is not reachable through the training accessor.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

// phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames.evalFound -- False positive: PHP 8.0+ allows reserved keywords as namespace segments.
namespace Nvoos\Core\Tests\Unit\Domain\Eval;

use Nvoos\Core\Domain\Service\Eval\EvalDatasetCompiler;
use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;
use PHPUnit\Framework\TestCase;

final class EvalDatasetCompilerTest extends TestCase
{
    public function test_dedupe_drops_exact_duplicates(): void
    {
        $compiler = new EvalDatasetCompiler();

        $result = $compiler->dedupe(
            array(
                self::item('case-01', 'booking', array('question' => 'how?'), array('answer' => 'so.')),
                self::item('case-02', 'booking', array('question' => 'how?'), array('answer' => 'so.')),
                self::item('case-03', 'booking', array('question' => 'when?'), array('answer' => 'now.')),
            )
        );

        $this->assertSame(2, \count($result['items']));
        $this->assertSame(1, $result['duplicates']);
        $this->assertSame(array('case-02'), $result['duplicate_ids']);
        $this->assertSame(0, $result['conflicts']);
    }

    public function test_dedupe_ignores_object_key_order(): void
    {
        $compiler = new EvalDatasetCompiler();

        $result = $compiler->dedupe(
            array(
                self::item('case-01', 'booking', array('a' => 1, 'b' => 2), array('ok' => true)),
                self::item('case-02', 'booking', array('b' => 2, 'a' => 1), array('ok' => true)),
            )
        );

        $this->assertSame(1, \count($result['items']));
        $this->assertSame(1, $result['duplicates']);
    }

    public function test_dedupe_reports_a_conflict_without_collapsing_it_silently(): void
    {
        $compiler = new EvalDatasetCompiler();

        $result = $compiler->dedupe(
            array(
                self::item('case-01', 'booking', array('question' => 'how?'), array('answer' => 'so.')),
                self::item('case-02', 'booking', array('question' => 'how?'), array('answer' => 'differently.')),
            )
        );

        $this->assertSame(1, \count($result['items']));
        $this->assertSame(2, $result['conflicts']);
        $this->assertSame(array('case-01', 'case-02'), $result['conflict_ids']);
        $this->assertSame(0, $result['duplicates']);
    }

    public function test_dedupe_is_order_independent(): void
    {
        $compiler = new EvalDatasetCompiler();

        $items = array(
            self::item('case-01', 'booking', array('question' => 'how?'), array('answer' => 'so.')),
            self::item('case-02', 'booking', array('question' => 'how?'), array('answer' => 'so.')),
            self::item('case-03', 'booking', array('question' => 'when?'), array('answer' => 'now.')),
        );

        $forward  = $compiler->dedupe($items);
        $backward = $compiler->dedupe(\array_reverse($items));

        $this->assertSame(
            \array_map(static fn (EvalItem $item): string => $item->id, $forward['items']),
            \array_map(static fn (EvalItem $item): string => $item->id, $backward['items'])
        );
    }

    public function test_dedupe_normalises_floats_before_hashing(): void
    {
        $compiler = new EvalDatasetCompiler();

        $result = $compiler->dedupe(
            array(
                self::item('case-01', 'tuning', array('temperature' => 0.1), array('ok' => true)),
                self::item('case-02', 'tuning', array('temperature' => 0.1), array('ok' => true)),
                self::item('case-03', 'tuning', array('temperature' => 0.2), array('ok' => true)),
            )
        );

        $this->assertSame(2, \count($result['items']));
        $this->assertSame(1, $result['duplicates']);
        $this->assertSame(0, $result['conflicts']);
    }

    public function test_split_honours_the_ratios(): void
    {
        $compiler = new EvalDatasetCompiler();
        $split    = $compiler->split(self::flowItems('booking', 10));

        $this->assertCount(6, $split[ EvalItem::SPLIT_TRAIN ]);
        $this->assertCount(2, $split[ EvalItem::SPLIT_DEV ]);
        $this->assertCount(2, $split[ EvalItem::SPLIT_HOLDOUT ]);
    }

    public function test_split_is_deterministic_for_the_same_seed(): void
    {
        $compiler = new EvalDatasetCompiler();
        $items    = self::flowItems('booking', 12);

        $first  = self::idsBySplit($compiler->split($items, seed: 7));
        $second = self::idsBySplit($compiler->split($items, seed: 7));

        $this->assertSame($first, $second);
    }

    public function test_split_is_independent_of_input_order(): void
    {
        $compiler = new EvalDatasetCompiler();
        $items    = self::flowItems('booking', 12);

        $forward  = self::idsBySplit($compiler->split($items, seed: 7));
        $backward = self::idsBySplit($compiler->split(\array_reverse($items), seed: 7));

        $this->assertSame($forward, $backward);
    }

    public function test_a_different_seed_changes_the_assignment(): void
    {
        $compiler = new EvalDatasetCompiler();
        $items    = self::flowItems('booking', 30);

        $this->assertNotSame(
            self::idsBySplit($compiler->split($items, seed: 7)),
            self::idsBySplit($compiler->split($items, seed: 8))
        );
    }

    public function test_every_split_sees_a_flow_with_three_items(): void
    {
        $compiler = new EvalDatasetCompiler();
        $split    = $compiler->split(self::flowItems('booking', 3));

        $this->assertCount(1, $split[ EvalItem::SPLIT_TRAIN ]);
        $this->assertCount(1, $split[ EvalItem::SPLIT_DEV ]);
        $this->assertCount(1, $split[ EvalItem::SPLIT_HOLDOUT ]);
    }

    public function test_a_zero_ratio_split_never_receives_items(): void
    {
        $compiler = new EvalDatasetCompiler();
        $split    = $compiler->split(self::flowItems('booking', 10), 0.8, 0.2, 0.0);

        $this->assertCount(8, $split[ EvalItem::SPLIT_TRAIN ]);
        $this->assertCount(2, $split[ EvalItem::SPLIT_DEV ]);
        $this->assertCount(0, $split[ EvalItem::SPLIT_HOLDOUT ]);
    }

    public function test_split_does_not_mutate_the_input_items(): void
    {
        $compiler = new EvalDatasetCompiler();
        $items    = self::flowItems('booking', 6);
        $compiler->split($items);

        foreach ($items as $item) {
            $this->assertSame(EvalItem::SPLIT_TRAIN, $item->split);
        }
    }

    public function test_split_rejects_ratios_that_do_not_sum_to_one(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new EvalDatasetCompiler())->split(self::flowItems('booking', 5), 0.5, 0.2, 0.2);
    }

    public function test_split_rejects_a_negative_ratio(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new EvalDatasetCompiler())->split(self::flowItems('booking', 5), 0.9, 0.2, -0.1);
    }

    public function test_stratify_falls_back_to_unassigned(): void
    {
        $compiler = new EvalDatasetCompiler();
        $item     = new EvalItem(
            'case-01',
            array('question' => 'how?'),
            array('answer' => 'so.'),
            EvalItem::SPLIT_TRAIN,
            self::provenance()
        );

        $groups = $compiler->stratify(array($item));

        $this->assertArrayHasKey('unassigned', $groups);
    }

    public function test_stratify_groups_by_a_custom_path(): void
    {
        $compiler = new EvalDatasetCompiler();
        $items    = array(
            self::item('case-01', 'booking', array('a' => 1), array('ok' => true)),
            self::item('case-02', 'booking', array('a' => 2), array('ok' => true)),
            self::item('case-03', 'refund', array('a' => 3), array('ok' => true)),
        );

        $groups = $compiler->stratify($items, 'metadata.flow');

        $this->assertSame(array('booking' => 2, 'refund' => 1), \array_map('count', $groups));
    }

    public function test_compile_reports_groups_duplicates_and_conflicts(): void
    {
        $compiler = new EvalDatasetCompiler();
        $items    = array(
            self::item('case-01', 'booking', array('q' => 'a'), array('a' => 'x')),
            self::item('case-02', 'booking', array('q' => 'a'), array('a' => 'x')),
            self::item('case-03', 'booking', array('q' => 'b'), array('a' => 'y')),
            self::item('case-04', 'refund', array('q' => 'c'), array('a' => 'z')),
            self::item('case-05', 'refund', array('q' => 'c'), array('a' => 'w')),
        );

        $compiled = $compiler->compile($items);

        $this->assertSame(1, $compiled['duplicates']);
        $this->assertSame(2, $compiled['conflicts']);
        $this->assertSame(array('booking' => 2, 'refund' => 1), $compiled['groups']);
        $this->assertSame(
            3,
            \count($compiled['train']) + \count($compiled['dev']) + \count($compiled['holdout'])
        );
    }

    public function test_training_splits_exclude_the_holdout(): void
    {
        $compiler = new EvalDatasetCompiler();
        $compiled = $compiler->compile(self::flowItems('booking', 10));
        $training = $compiler->trainingSplits($compiled);

        $this->assertArrayNotHasKey('holdout', $training);
        $this->assertSame($compiled['train'], $training['train']);
        $this->assertSame($compiled['dev'], $training['dev']);

        $holdoutIds = \array_map(static fn (EvalItem $item): string => $item->id, $compiled['holdout']);
        $trainingIds = \array_merge(
            \array_map(static fn (EvalItem $item): string => $item->id, $training['train']),
            \array_map(static fn (EvalItem $item): string => $item->id, $training['dev'])
        );

        $this->assertSame(array(), \array_intersect($holdoutIds, $trainingIds));
    }

    public function test_compile_accepts_ratio_and_seed_options(): void
    {
        $compiler = new EvalDatasetCompiler();
        $compiled = $compiler->compile(
            self::flowItems('booking', 10),
            array('train' => 0.8, 'dev' => 0.1, 'holdout' => 0.1, 'seed' => 11)
        );

        $this->assertCount(8, $compiled['train']);
        $this->assertCount(1, $compiled['dev']);
        $this->assertCount(1, $compiled['holdout']);
    }

    /**
     * Build N items in one flow.
     *
     * @return list<EvalItem>
     */
    private static function flowItems(string $flow, int $count): array
    {
        $items = array();

        for ($index = 1; $index <= $count; ++$index) {
            $id      = \sprintf('case-%02d', $index);
            $items[] = self::item(
                $id,
                $flow,
                array('question' => 'question ' . $index),
                array('answer' => 'answer ' . $index)
            );
        }

        return $items;
    }

    /**
     * @param array<string, list<EvalItem>> $split
     *
     * @return array<string, list<string>>
     */
    private static function idsBySplit(array $split): array
    {
        $ids = array();

        foreach ($split as $name => $items) {
            $ids[ $name ] = \array_map(static fn (EvalItem $item): string => $item->id, $items);
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $expected
     */
    private static function item(
        string $id,
        string $flow,
        array $input,
        array $expected,
        string $split = EvalItem::SPLIT_TRAIN
    ): EvalItem {
        return new EvalItem(
            $id,
            $input,
            $expected,
            $split,
            self::provenance($id),
            array('flow' => $flow)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function provenance(string $id = 'case-01'): array
    {
        return array(
            'source'       => 'synthetic',
            'source_id'    => 'seed-' . $id,
            'created_at'   => '2026-12-01T00:00:00Z',
            'pii_scrubbed' => true,
        );
    }
}
