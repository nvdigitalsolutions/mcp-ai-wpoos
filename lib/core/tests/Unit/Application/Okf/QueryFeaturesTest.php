<?php

/**
 * Query features — the cheap, deterministic description a routing plan reads.
 *
 * These tests pin the two properties the router relies on. First, the features
 * are reproducible: the same string produces the same numbers, because they are
 * computed from characters and fixed patterns rather than a model or a locale.
 * Second, each feature means what its name says — an identifier is a code, a
 * digit ratio counts characters rather than bytes, and the language field is a
 * script hint rather than a guess at a natural language.
 *
 * The UTF-8 case is deliberate. `strlen()` counts bytes, so a byte-based digit
 * ratio would understate `café 123`; the suite pins the character count so the
 * bug cannot return.
 *
 * @package Nvoos\Core\Tests
 * @since   3.7.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Okf;

use Nvoos\Core\Application\Okf\QueryFeatures;
use PHPUnit\Framework\TestCase;

final class QueryFeaturesTest extends TestCase
{
    public function testIdentifiersAreCodesRatherThanOrdinaryWords(): void
    {
        $code = QueryFeatures::fromQuery('SKU-12');

        $this->assertSame(1, $code->token_count);
        $this->assertEqualsWithDelta(1.0, $code->identifier_ratio, 1e-12);
        $this->assertTrue($code->has_exact_terms, 'A dashed code is an exact term.');
        $this->assertEqualsWithDelta(2 / 6, $code->digit_ratio, 1e-12);

        $mixed = QueryFeatures::fromQuery('gpt4');

        $this->assertEqualsWithDelta(1.0, $mixed->identifier_ratio, 1e-12);
        $this->assertTrue($mixed->has_exact_terms, 'A letter/digit mix is an exact term.');

        $camel = QueryFeatures::fromQuery('camelCase');

        $this->assertEqualsWithDelta(1.0, $camel->identifier_ratio, 1e-12);
        $this->assertTrue($camel->has_exact_terms, 'An internal capital is an exact term.');
    }

    public function testPlainWordsAreNotIdentifiers(): void
    {
        $features = QueryFeatures::fromQuery('hello world');

        $this->assertSame(2, $features->token_count);
        $this->assertSame(0.0, $features->identifier_ratio);
        $this->assertFalse($features->has_exact_terms);
    }

    public function testTheIdentifierRatioIsAFractionOfTokens(): void
    {
        $features = QueryFeatures::fromQuery('refund policy SKU-12');

        $this->assertSame(3, $features->token_count);
        $this->assertEqualsWithDelta(1 / 3, $features->identifier_ratio, 1e-12);
    }

    public function testTheDigitRatioCountsCharactersNotBytes(): void
    {
        // "café123" is seven characters and eight bytes. A byte-based ratio
        // would return 3/8; the feature must return 3/7.
        $features = QueryFeatures::fromQuery('café 123');

        $this->assertEqualsWithDelta(3 / 7, $features->digit_ratio, 1e-12);
    }

    public function testQuestionFormsAreReadFromTheOpeningWords(): void
    {
        $cases = array(
            'what is a widget'             => QueryFeatures::QUESTION_DEFINITION,
            'what are widgets'             => QueryFeatures::QUESTION_DEFINITION,
            'define a widget'              => QueryFeatures::QUESTION_DEFINITION,
            'How do I install it?'         => QueryFeatures::QUESTION_PROCEDURAL,
            'how to bake bread'            => QueryFeatures::QUESTION_PROCEDURAL,
            'steps to reset the console'   => QueryFeatures::QUESTION_PROCEDURAL,
            'why is the sky blue?'         => QueryFeatures::QUESTION_OTHER,
            'is this correct'              => QueryFeatures::QUESTION_OTHER,
            'can I export the log'         => QueryFeatures::QUESTION_OTHER,
            'list all incidents'           => QueryFeatures::QUESTION_NONE,
            'refund policy'                => QueryFeatures::QUESTION_NONE,
        );

        foreach ($cases as $query => $expected) {
            $this->assertSame($expected, QueryFeatures::fromQuery($query)->question_form, $query);
        }
    }

    public function testTheLanguageFieldIsAScriptHint(): void
    {
        $this->assertSame(QueryFeatures::LANGUAGE_LATIN, QueryFeatures::fromQuery('refund policy')->language);
        $this->assertSame(
            QueryFeatures::LANGUAGE_LATIN,
            QueryFeatures::fromQuery('política de reembolso')->language,
            'Accented Latin letters are still Latin script.'
        );
        $this->assertSame(QueryFeatures::LANGUAGE_CJK, QueryFeatures::fromQuery('退款政策')->language);
        $this->assertSame(QueryFeatures::LANGUAGE_OTHER, QueryFeatures::fromQuery('Привет')->language);
        $this->assertSame(QueryFeatures::LANGUAGE_UNKNOWN, QueryFeatures::fromQuery('12345')->language);
        $this->assertSame(QueryFeatures::LANGUAGE_UNKNOWN, QueryFeatures::fromQuery('   ')->language);
    }

    public function testAnAcronymIsAnExactTermWithoutBeingAnIdentifier(): void
    {
        $features = QueryFeatures::fromQuery('what is GDPR');

        $this->assertTrue($features->has_exact_terms);
        $this->assertSame(0.0, $features->identifier_ratio, 'An acronym is a term, not a code token.');
        $this->assertSame(QueryFeatures::QUESTION_DEFINITION, $features->question_form);
    }

    public function testQuotedPhrasesAreExactTerms(): void
    {
        $this->assertTrue(QueryFeatures::fromQuery('find "exact phrase" here')->has_exact_terms);
        $this->assertTrue(QueryFeatures::fromQuery("find 'exact phrase' here")->has_exact_terms);
        $this->assertFalse(QueryFeatures::fromQuery('find exact phrase here')->has_exact_terms);
    }

    public function testSemanticMarkersAreReportedInTableOrder(): void
    {
        $this->assertSame(
            array('similar to'),
            QueryFeatures::fromQuery('something similar to a refund')->semantic_markers
        );
        $this->assertSame(
            array('recommend'),
            QueryFeatures::fromQuery('Recommend a policy')->semantic_markers
        );
        $this->assertSame(array(), QueryFeatures::fromQuery('refund policy')->semantic_markers);
    }

    public function testTokensAreCountedRatherThanDeduplicated(): void
    {
        $this->assertSame(3, QueryFeatures::fromQuery('step by step')->token_count);
    }

    public function testAnEmptyQueryIsDescribedWithoutInventingValues(): void
    {
        $features = QueryFeatures::fromQuery('   ');

        $this->assertSame(0, $features->length);
        $this->assertSame(0, $features->token_count);
        $this->assertSame(0.0, $features->identifier_ratio);
        $this->assertSame(0.0, $features->digit_ratio);
        $this->assertSame(QueryFeatures::QUESTION_NONE, $features->question_form);
        $this->assertSame(QueryFeatures::LANGUAGE_UNKNOWN, $features->language);
        $this->assertFalse($features->has_exact_terms);
        $this->assertSame(array(), $features->semantic_markers);
    }

    public function testLengthIsReportedInBytes(): void
    {
        // Four three-byte characters: 12 bytes, four characters.
        $this->assertSame(12, QueryFeatures::fromQuery('退款政策')->length);
    }

    public function testToArrayExposesTheClosedShape(): void
    {
        $array = QueryFeatures::fromQuery('what is GDPR')->toArray();

        $this->assertSame(
            array(
                'length',
                'token_count',
                'identifier_ratio',
                'digit_ratio',
                'question_form',
                'language',
                'has_exact_terms',
                'semantic_markers',
            ),
            array_keys($array)
        );
        $this->assertSame('definition', $array['question_form']);
        $this->assertSame(QueryFeatures::LANGUAGE_LATIN, $array['language']);
        $this->assertTrue($array['has_exact_terms']);
    }
}
