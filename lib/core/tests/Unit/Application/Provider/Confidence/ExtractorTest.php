<?php

/**
 * Tests for the confidence extractors, aggregator and calibrators.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Provider\Confidence;

use InvalidArgumentException;
use Nvoos\Core\Application\Provider\Confidence\ConfidenceAggregator;
use Nvoos\Core\Application\Provider\Confidence\ConfidenceExtractorChain;
use Nvoos\Core\Application\Provider\Confidence\ConfidenceExtractorFactory;
use Nvoos\Core\Application\Provider\Confidence\GeminiLogprobExtractor;
use Nvoos\Core\Application\Provider\Confidence\HuggingFaceLogprobExtractor;
use Nvoos\Core\Application\Provider\Confidence\IdentityConfidenceCalibrator;
use Nvoos\Core\Application\Provider\Confidence\IsotonicConfidenceCalibrator;
use Nvoos\Core\Application\Provider\Confidence\NullConfidenceExtractor;
use Nvoos\Core\Application\Provider\Confidence\OpenAiLogprobExtractor;
use Nvoos\Core\Domain\ValueObject\ResponseConfidence;
use PHPUnit\Framework\TestCase;

final class ExtractorTest extends TestCase
{
    private const LN_HALF = -0.6931471805599453;

    public function test_aggregator_uses_min_by_default(): void
    {
        $result = (new ConfidenceAggregator())->aggregate(array( 0.9, 0.4, 0.7 ));

        $this->assertSame(0.4, $result['value']);
        $this->assertSame(3, $result['sample_size']);
    }

    public function test_aggregator_computes_geometric_mean(): void
    {
        $result = (new ConfidenceAggregator())->aggregate(array( 1.0, 0.25 ), ResponseConfidence::METHOD_GEOMETRIC_MEAN);

        $this->assertEqualsWithDelta(0.5, $result['value'], 1.0e-9);
        $this->assertSame(2, $result['sample_size']);
    }

    public function test_aggregator_p10_uses_lower_percentile(): void
    {
        $result = (new ConfidenceAggregator())->aggregate(
            array( 0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 0.9, 1.0 ),
            ResponseConfidence::METHOD_P10
        );

        $this->assertSame(0.1, $result['value']);
        $this->assertSame(10, $result['sample_size']);
    }

    public function test_aggregator_ignores_non_numeric_entries_and_clamps(): void
    {
        $result = (new ConfidenceAggregator())->aggregate(array( 1.5, 'nope', 0.5 ));

        $this->assertSame(0.5, $result['value']);
        $this->assertSame(2, $result['sample_size']);
    }

    public function test_aggregator_reports_zero_sample_for_empty_input(): void
    {
        $result = (new ConfidenceAggregator())->aggregate(array());

        $this->assertSame(0.0, $result['value']);
        $this->assertSame(0, $result['sample_size']);
    }

    public function test_aggregator_rejects_unknown_method(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ConfidenceAggregator())->aggregate(array( 0.5 ), 'median');
    }

    public function test_openai_extractor_reads_content_logprobs(): void
    {
        $response = array(
            'choices' => array(
                array(
                    'logprobs' => array(
                        'content' => array(
                            array( 'token' => 'Hello', 'logprob' => 0.0 ),
                            array( 'token' => ' there', 'logprob' => self::LN_HALF ),
                        ),
                    ),
                ),
            ),
        );

        $confidence = (new OpenAiLogprobExtractor())->extract($response, 'openai', 'gpt-tier1');

        $this->assertTrue($confidence->isAvailable());
        $this->assertEqualsWithDelta(0.5, $confidence->value(), 1.0e-9);
        $this->assertSame(ResponseConfidence::SOURCE_LOGPROB, $confidence->source());
        $this->assertSame(ResponseConfidence::METHOD_MIN, $confidence->method());
        $this->assertSame(2, $confidence->sampleSize());
        $this->assertSame('openai', $confidence->provider());
        $this->assertSame('gpt-tier1', $confidence->model());
    }

    public function test_openai_extractor_falls_back_to_the_response_model(): void
    {
        $response = array(
            'model'   => 'gpt-actual',
            'choices' => array(
                array( 'logprobs' => array( 'content' => array( array( 'logprob' => self::LN_HALF ) ) ) ),
            ),
        );

        $confidence = (new OpenAiLogprobExtractor())->extract($response, 'openai');

        $this->assertSame('gpt-actual', $confidence->model());
    }

    public function test_gemini_extractor_falls_back_to_model_version(): void
    {
        $response = array(
            'modelVersion' => 'gemini-actual',
            'candidates'   => array(
                array(
                    'logprobsResult' => array(
                        'chosenCandidates' => array(
                            array( 'logProbability' => self::LN_HALF ),
                        ),
                    ),
                ),
            ),
        );

        $confidence = (new GeminiLogprobExtractor())->extract($response, 'gemini');

        $this->assertSame('gemini-actual', $confidence->model());
    }

    public function test_openai_extractor_reads_legacy_token_logprobs(): void
    {
        $response = array(
            'choices' => array(
                array(
                    'logprobs' => array(
                        'token_logprobs' => array( -0.10536051565782628 ),
                    ),
                ),
            ),
        );

        $confidence = (new OpenAiLogprobExtractor())->extract($response, 'openai');

        $this->assertTrue($confidence->isAvailable());
        $this->assertEqualsWithDelta(0.9, $confidence->value(), 1.0e-9);
        $this->assertSame(1, $confidence->sampleSize());
    }

    public function test_openai_extractor_is_unavailable_without_logprobs(): void
    {
        $confidence = (new OpenAiLogprobExtractor())->extract(array( 'choices' => array( array() ) ), 'openai');

        $this->assertFalse($confidence->isAvailable());
        $this->assertSame(0.0, $confidence->value());
        $this->assertSame('logprobs_missing', $confidence->reason());
    }

    public function test_openai_extractor_is_unavailable_for_empty_content(): void
    {
        $response = array(
            'choices' => array(
                array( 'logprobs' => array( 'content' => array() ) ),
            ),
        );

        $confidence = (new OpenAiLogprobExtractor())->extract($response, 'openai');

        $this->assertFalse($confidence->isAvailable());
        $this->assertSame('logprobs_empty', $confidence->reason());
    }

    public function test_openai_extractor_is_unavailable_without_choices(): void
    {
        $confidence = (new OpenAiLogprobExtractor())->extract(array( 'content' => 'plain string' ), 'openai');

        $this->assertFalse($confidence->isAvailable());
        $this->assertSame('missing_choice', $confidence->reason());
    }

    public function test_gemini_extractor_reads_normalised_logprobs(): void
    {
        $response = array(
            'choices' => array(
                array(
                    'logprobs' => array(
                        'content' => array(
                            array( 'token' => 'A', 'logprob' => 0.0 ),
                            array( 'token' => 'B', 'logprob' => self::LN_HALF ),
                        ),
                    ),
                ),
            ),
        );

        $confidence = (new GeminiLogprobExtractor())->extract($response, 'gemini');

        $this->assertTrue($confidence->isAvailable());
        $this->assertEqualsWithDelta(0.5, $confidence->value(), 1.0e-9);
        $this->assertSame(2, $confidence->sampleSize());
    }

    public function test_gemini_extractor_reads_raw_candidates(): void
    {
        $response = array(
            'candidates' => array(
                array(
                    'logprobsResult' => array(
                        'chosenCandidates' => array(
                            array( 'token' => 'A', 'logProbability' => 0.0 ),
                            array( 'token' => 'B', 'logProbability' => self::LN_HALF ),
                        ),
                    ),
                ),
            ),
        );

        $confidence = (new GeminiLogprobExtractor())->extract($response, 'gemini');

        $this->assertTrue($confidence->isAvailable());
        $this->assertEqualsWithDelta(0.5, $confidence->value(), 1.0e-9);
    }

    public function test_gemini_extractor_is_unavailable_without_logprobs(): void
    {
        $confidence = (new GeminiLogprobExtractor())->extract(array( 'candidates' => array( array() ) ), 'gemini');

        $this->assertFalse($confidence->isAvailable());
        $this->assertSame('logprobs_missing', $confidence->reason());
    }

    public function test_huggingface_extractor_delegates_to_openai_shape(): void
    {
        $response = array(
            'choices' => array(
                array( 'logprobs' => array( 'content' => array( array( 'logprob' => self::LN_HALF ) ) ) ),
            ),
        );

        $confidence = (new HuggingFaceLogprobExtractor())->extract($response, 'huggingface');

        $this->assertTrue($confidence->isAvailable());
        $this->assertEqualsWithDelta(0.5, $confidence->value(), 1.0e-9);
        $this->assertTrue((new HuggingFaceLogprobExtractor())->supports('HF'));
    }

    public function test_openai_extractor_supports_unsloth(): void
    {
        $extractor = new OpenAiLogprobExtractor();

        $this->assertTrue($extractor->supports('unsloth'));
        $this->assertTrue($extractor->supports('unsloth_studio'));
        $this->assertTrue($extractor->supports('unsloth-studio'));
    }

    public function test_chain_delegates_to_the_first_supporting_extractor(): void
    {
        $chain = new ConfidenceExtractorChain(
            array(
                new GeminiLogprobExtractor(),
                new OpenAiLogprobExtractor(),
            )
        );

        $response = array(
            'choices' => array(
                array( 'logprobs' => array( 'content' => array( array( 'logprob' => self::LN_HALF ) ) ) ),
            ),
        );

        $this->assertTrue($chain->supports('openai'));
        $this->assertTrue($chain->supports('gemini'));
        $this->assertFalse($chain->supports('anthropic'));

        $confidence = $chain->extract($response, 'openai', 'gpt-tier1');
        $this->assertTrue($confidence->isAvailable());
        $this->assertEqualsWithDelta(0.5, $confidence->value(), 1.0e-9);
    }

    public function test_chain_is_unavailable_for_an_unsupported_provider(): void
    {
        $chain = new ConfidenceExtractorChain(array( new OpenAiLogprobExtractor() ));

        $confidence = $chain->extract(array( 'choices' => array( array() ) ), 'anthropic');

        $this->assertFalse($confidence->isAvailable());
        $this->assertSame('provider_does_not_support_logprobs', $confidence->reason());
    }

    public function test_null_extractor_is_always_unavailable(): void
    {
        $extractor  = new NullConfidenceExtractor();
        $confidence = $extractor->extract(array( 'anything' ), 'jais');

        $this->assertFalse($extractor->supports('jais'));
        $this->assertFalse($confidence->isAvailable());
        $this->assertSame('provider_does_not_support_logprobs', $confidence->reason());
    }

    public function test_factory_selects_by_provider_and_falls_back_to_null(): void
    {
        $this->assertInstanceOf(OpenAiLogprobExtractor::class, ConfidenceExtractorFactory::create('openai'));
        $this->assertInstanceOf(GeminiLogprobExtractor::class, ConfidenceExtractorFactory::create('gemini'));
        $this->assertInstanceOf(HuggingFaceLogprobExtractor::class, ConfidenceExtractorFactory::create('hf'));
        $this->assertInstanceOf(NullConfidenceExtractor::class, ConfidenceExtractorFactory::create('jais'));
    }

    public function test_identity_calibrator_returns_input_unchanged(): void
    {
        $raw        = new ResponseConfidence(0.7, ResponseConfidence::SOURCE_LOGPROB, ResponseConfidence::METHOD_MIN, 4);
        $calibrated = (new IdentityConfidenceCalibrator())->calibrate($raw);

        $this->assertSame($raw->toArray(), $calibrated->toArray());
    }

    public function test_isotonic_calibrator_maps_between_fitted_points(): void
    {
        $calibrator = new IsotonicConfidenceCalibrator(
            array(
                array( 'raw' => 0.5, 'calibrated' => 0.4 ),
                array( 'raw' => 0.9, 'calibrated' => 0.8 ),
            ),
            'iso-test'
        );

        $raw = new ResponseConfidence(0.7, ResponseConfidence::SOURCE_LOGPROB, ResponseConfidence::METHOD_MIN, 4);

        $calibrated = $calibrator->calibrate($raw);

        $this->assertEqualsWithDelta(0.6, $calibrated->value(), 1.0e-9);
        $this->assertSame('iso-test', $calibrated->calibrationId());
        $this->assertTrue($calibrated->inBounds());
        $this->assertSame(ResponseConfidence::SOURCE_LOGPROB, $calibrated->source());
    }

    public function test_isotonic_calibrator_clamps_and_flags_out_of_bounds(): void
    {
        $calibrator = new IsotonicConfidenceCalibrator(
            array(
                array( 'raw' => 0.5, 'calibrated' => 0.4 ),
                array( 'raw' => 0.9, 'calibrated' => 0.8 ),
            )
        );

        $calibrated = $calibrator->calibrate(
            new ResponseConfidence(0.2, ResponseConfidence::SOURCE_LOGPROB, ResponseConfidence::METHOD_MIN, 1)
        );

        $this->assertSame(0.4, $calibrated->value());
        $this->assertFalse($calibrated->inBounds());
        $this->assertStringStartsWith('iso-', $calibrated->calibrationId());
    }

    public function test_isotonic_calibrator_leaves_unavailable_signals_untouched(): void
    {
        $calibrator = new IsotonicConfidenceCalibrator(
            array(
                array( 'raw' => 0.0, 'calibrated' => 0.0 ),
                array( 'raw' => 1.0, 'calibrated' => 1.0 ),
            )
        );

        $unavailable = ResponseConfidence::unavailable('openai', 'm', 'logprobs_missing');

        $this->assertSame($unavailable->toArray(), $calibrator->calibrate($unavailable)->toArray());
    }

    public function test_isotonic_calibrator_rejects_non_monotonic_points(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new IsotonicConfidenceCalibrator(
            array(
                array( 'raw' => 0.9, 'calibrated' => 0.8 ),
                array( 'raw' => 0.5, 'calibrated' => 0.9 ),
            )
        );
    }
}
