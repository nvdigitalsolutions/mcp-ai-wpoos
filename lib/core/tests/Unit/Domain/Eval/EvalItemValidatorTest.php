<?php

/**
 * Tests for the eval item validator.
 *
 * The contract is the gate an import passes through: identity, input, expected
 * output, split, and provenance. Each missing or malformed field must name
 * itself in the error map.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

// phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames.evalFound -- False positive: PHP 8.0+ allows reserved keywords as namespace segments.
namespace Nvoos\Core\Tests\Unit\Domain\Eval;

use Nvoos\Core\Domain\Error\ValidationException;
use Nvoos\Core\Domain\Service\Eval\EvalItemValidator;
use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;
use PHPUnit\Framework\TestCase;

final class EvalItemValidatorTest extends TestCase
{
    public function test_a_valid_item_loads(): void
    {
        $item = EvalItemValidator::fromArray($this->item());

        $this->assertSame('orders-001', $item->id);
        $this->assertSame('holdout', $item->split);
        $this->assertSame('langsmith', $item->provenance['source']);
        $this->assertSame('1.0', $item->rubricVersion);
        $this->assertSame('orders-001', $item->toArray()['id']);
    }

    public function test_provenance_is_required(): void
    {
        $data = $this->item();
        unset($data['provenance']);

        try {
            EvalItemValidator::fromArray($data);
            $this->fail('Missing provenance must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('provenance', $exception->errors);
        }
    }

    public function test_an_invalid_source_is_rejected(): void
    {
        $data = $this->item();
        $data['provenance']['source'] = 'spreadsheet';

        try {
            EvalItemValidator::fromArray($data);
            $this->fail('An unknown source must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('provenance.source', $exception->errors);
        }
    }

    public function test_an_invalid_split_is_rejected(): void
    {
        $data = $this->item();
        $data['split'] = 'test';

        try {
            EvalItemValidator::fromArray($data);
            $this->fail('An unknown split must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('split', $exception->errors);
        }
    }

    public function test_an_invalid_id_is_rejected(): void
    {
        $data = $this->item();
        $data['id'] = 'Orders_001';

        try {
            EvalItemValidator::fromArray($data);
            $this->fail('An invalid id must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('id', $exception->errors);
        }
    }

    public function test_empty_input_is_rejected(): void
    {
        $data = $this->item();
        $data['input'] = array();

        try {
            EvalItemValidator::fromArray($data);
            $this->fail('Empty input must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('input', $exception->errors);
        }
    }

    public function test_an_unknown_key_is_rejected(): void
    {
        $data = $this->item();
        $data['label'] = 'x';

        try {
            EvalItemValidator::fromArray($data);
            $this->fail('An unknown key must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('$', $exception->errors);
        }
    }

    public function test_an_invalid_date_is_rejected(): void
    {
        $data = $this->item();
        $data['provenance']['created_at'] = 'not-a-date';

        try {
            EvalItemValidator::fromArray($data);
            $this->fail('An invalid date must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('provenance.created_at', $exception->errors);
        }
    }

    public function test_pii_scrubbed_must_be_boolean(): void
    {
        $data = $this->item();
        $data['provenance']['pii_scrubbed'] = 'yes';

        try {
            EvalItemValidator::fromArray($data);
            $this->fail('A non-boolean scrub flag must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('provenance.pii_scrubbed', $exception->errors);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function item(): array
    {
        return array(
            'id'              => 'orders-001',
            'input'           => array('question' => 'How many orders shipped last week?'),
            'expected_output' => array('answer' => '412'),
            'split'           => EvalItem::SPLIT_HOLDOUT,
            'provenance'      => array(
                'source'       => 'langsmith',
                'source_id'    => 'run-2026-12-03-001',
                'created_at'   => '2026-12-03T12:00:00Z',
                'pii_scrubbed' => true,
            ),
            'metadata'        => array('flow' => 'reporting'),
            'rubric_version'  => '1.0',
        );
    }
}
