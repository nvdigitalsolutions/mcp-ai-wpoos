<?php

/**
 * Tests for content-addressed dataset versioning.
 *
 * These pin the property Decision D3 depends on: the same items always produce
 * the same hash, any change to the scored payload produces a different hash, and
 * a manifest cannot claim a hash that does not match its items.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

// phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames.evalFound -- False positive: PHP 8.0+ allows reserved keywords as namespace segments.
namespace Nvoos\Core\Tests\Unit\Domain\Eval;

use Nvoos\Core\Domain\Error\ValidationException;
use Nvoos\Core\Domain\Service\Eval\DatasetVersioner;
use Nvoos\Core\Domain\ValueObject\Eval\DatasetVersion;
use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;
use PHPUnit\Framework\TestCase;

final class DatasetVersionerTest extends TestCase
{
    private const SCHEMA_HASH = 'sha256:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function test_version_is_stable_across_item_order(): void
    {
        $versioner = new DatasetVersioner();
        $items     = self::items();

        $first  = $versioner->version($items, self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');
        $second = $versioner->version(\array_reverse($items), self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');

        $this->assertSame($first->contentHash, $second->contentHash);
        $this->assertSame($first->itemHashes, $second->itemHashes);
    }

    public function test_adding_an_item_changes_the_content_hash(): void
    {
        $versioner = new DatasetVersioner();
        $items     = self::items();

        $first  = $versioner->version($items, self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');
        $items[] = self::item('case-03', 'why?', 'because.');
        $second = $versioner->version($items, self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');

        $this->assertNotSame($first->contentHash, $second->contentHash);
    }

    public function test_the_tag_does_not_change_the_content_hash(): void
    {
        $versioner = new DatasetVersioner();

        $prod = $versioner->version(self::items(), self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');
        $next = $versioner->version(self::items(), self::SCHEMA_HASH, '2026-12-03.1', '2026-12-03T00:00:00Z');

        $this->assertSame($prod->contentHash, $next->contentHash);
    }

    public function test_duplicate_items_are_rejected(): void
    {
        $versioner = new DatasetVersioner();
        $item      = self::item('case-01', 'how?', 'so.');

        $this->expectException(ValidationException::class);

        $versioner->version(array($item, $item), self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');
    }

    public function test_an_empty_dataset_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new DatasetVersioner())->version(array(), self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');
    }

    public function test_a_tampered_content_hash_is_rejected(): void
    {
        $version = (new DatasetVersioner())->version(self::items(), self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');

        $this->expectException(\InvalidArgumentException::class);

        new DatasetVersion(
            $version->tag,
            $version->schemaHash,
            $version->itemHashes,
            'sha256:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
            null,
            $version->createdAt
        );
    }

    public function test_unsorted_item_hashes_are_rejected(): void
    {
        $version = (new DatasetVersioner())->version(self::items(), self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');
        $hashes  = \array_reverse($version->itemHashes);

        $this->expectException(\InvalidArgumentException::class);

        new DatasetVersion(
            $version->tag,
            $version->schemaHash,
            $hashes,
            DatasetVersion::contentHashFor($version->schemaHash, $hashes),
            null,
            $version->createdAt
        );
    }

    public function test_matches_detects_an_edited_item(): void
    {
        $versioner = new DatasetVersioner();
        $items     = self::items();
        $version   = $versioner->version($items, self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');

        $this->assertTrue($versioner->matches($version, $items));

        $edited               = $items;
        $edited[0]            = self::item('case-01', 'how?', 'a different answer.');

        $this->assertFalse($versioner->matches($version, $edited));
    }

    public function test_a_manifest_round_trips(): void
    {
        $version = (new DatasetVersioner())->version(self::items(), self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');

        $this->assertSame($version->toArray(), DatasetVersion::fromArray($version->toArray())->toArray());
    }

    public function test_a_parent_records_the_previous_hash(): void
    {
        $versioner = new DatasetVersioner();
        $first     = $versioner->version(self::items(), self::SCHEMA_HASH, 'prod', '2026-12-03T00:00:00Z');
        $items     = self::items();
        $items[]   = self::item('case-03', 'why?', 'because.');
        $second    = $versioner->version($items, self::SCHEMA_HASH, 'prod', '2026-12-03T01:00:00Z', $first);

        $this->assertSame($first->contentHash, $second->parentHash);
    }

    public function test_item_content_hash_ignores_key_order(): void
    {
        $first  = self::itemWithInput(array('a' => 1, 'b' => 2));
        $second = self::itemWithInput(array('b' => 2, 'a' => 1));

        $this->assertSame($first->contentHash(), $second->contentHash());
    }

    public function test_item_content_hash_changes_with_the_expected_output(): void
    {
        $first  = self::item('case-01', 'how?', 'so.');
        $second = self::item('case-01', 'how?', 'differently.');

        $this->assertNotSame($first->contentHash(), $second->contentHash());
    }

    /**
     * @return list<EvalItem>
     */
    private static function items(): array
    {
        return array(
            self::item('case-01', 'how?', 'so.'),
            self::item('case-02', 'when?', 'now.'),
        );
    }

    private static function item(string $id, string $question, string $answer): EvalItem
    {
        return self::itemWithInput(array('question' => $question), array('answer' => $answer), $id);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $expected
     */
    private static function itemWithInput(
        array $input,
        array $expected = array('answer' => 'so.'),
        string $id = 'case-99'
    ): EvalItem {
        return new EvalItem(
            $id,
            $input,
            $expected,
            EvalItem::SPLIT_TRAIN,
            array(
                'source'       => 'synthetic',
                'source_id'    => 'seed-' . $id,
                'created_at'   => '2026-12-01T00:00:00Z',
                'pii_scrubbed' => true,
            )
        );
    }
}
