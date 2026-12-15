<?php

/**
 * Tests for confidence-gated acceptance in the CascadeRouter.
 *
 * Covers the opt-in `cascade_confidence_mode` switch, threshold resolution,
 * the unavailable-signal fallback, and the `_nvoos_confidence` annotation.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Provider;

use Nvoos\Core\Application\Provider\CascadeRouter;
use Nvoos\Core\Application\Provider\Confidence\ConfidenceCalibratorInterface;
use Nvoos\Core\Application\Provider\Confidence\ConfidenceExtractorInterface;
use Nvoos\Core\Domain\Contract\ComplexityClassifierInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\ResponseValidatorInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Domain\ValueObject\ResponseConfidence;
use Nvoos\Core\Infrastructure\Provider\AbstractProviderClient;
use PHPUnit\Framework\TestCase;

final class CascadeRouterConfidenceTest extends TestCase
{
    private AbstractProviderClient $primary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->primary = $this->createClient('openai');
    }

    private function createSettings(array $values = array()): SettingsStoreInterface
    {
        return new class ($values) implements SettingsStoreInterface {
            /**
             * @param array<string, mixed> $values Option values.
             */
            public function __construct(private readonly array $values)
            {
            }

            public function get(string $key, mixed $default = null): mixed
            {
                return \array_key_exists($key, $this->values) ? $this->values[ $key ] : $default;
            }

            public function all(): array
            {
                return array();
            }

            public function set(string $key, mixed $value): void
            {
            }

            public function delete(string $key): void
            {
            }

            public function getDefaultProvider(): string
            {
                return 'openai';
            }

            public function getDefaultModel(): string
            {
                return 'openai-default';
            }

            public function getApiKey(string $provider): ?string
            {
                return 'test-key';
            }

            public function getApiBaseUrl(string $provider): ?string
            {
                return null;
            }

            public function getRequestTimeout(): int
            {
                return 30;
            }

            public function isEnabled(string $feature): bool
            {
                return true;
            }
        };
    }

    private function createErrors(): ErrorFactoryInterface
    {
        return new class () implements ErrorFactoryInterface {
            public function create(string $code, string $message, array $data = array()): mixed
            {
                return array( 'error' => array( 'code' => $code, 'message' => $message, 'data' => $data ) );
            }

            public function isError(mixed $value): bool
            {
                return \is_array($value) && isset($value['error']);
            }

            public function normalize(mixed $error): array
            {
                return \is_array($error) && isset($error['error'])
                    ? $error['error']
                    : array( 'code' => 'unknown', 'message' => '', 'data' => array() );
            }

            public function notFound(string $message = 'Resource not found.', array $data = array()): mixed
            {
                return $this->create('not_found', $message, $data);
            }

            public function forbidden(string $message = 'Access denied.', array $data = array()): mixed
            {
                return $this->create('forbidden', $message, $data);
            }

            public function validationFailed(string $message, array $errors = array()): mixed
            {
                return $this->create('validation_failed', $message, array( 'errors' => $errors ));
            }

            public function rateLimited(string $message, int $retryAfterSeconds = 60): mixed
            {
                return $this->create('rate_limited', $message, array( 'retry_after' => $retryAfterSeconds ));
            }
        };
    }

    private function createClient(string $slug): AbstractProviderClient
    {
        $settings = $this->createSettings();
        $errors   = $this->createErrors();

        return new class ($slug, $settings, $errors) extends AbstractProviderClient {
            /**
             * Recorded chat calls.
             *
             * @var array<int, array<string, mixed>>
             */
            public array $calls = array();

            /**
             * Queue of responses; each chat() call shifts one.
             *
             * @var array<int, mixed>
             */
            public array $responses = array();

            public function __construct(string $slug, SettingsStoreInterface $settings, ErrorFactoryInterface $errors)
            {
                parent::__construct($settings, $this->fakeHttp(), $errors);
                $this->providerSlug = $slug;
            }

            private function fakeHttp(): HttpClientInterface
            {
                return new class () implements HttpClientInterface {
                    public function send(string $method, string $url, array $headers = array(), ?string $body = null): HttpResponse
                    {
                        return new HttpResponse(200, '{}');
                    }
                };
            }

            public function chat(array $messages, array $options = array()): mixed
            {
                $this->calls[] = array( 'slug' => $this->providerSlug, 'options' => $options );

                return ! empty($this->responses)
                    ? \array_shift($this->responses)
                    : array( 'content' => $this->providerSlug . '-result' );
            }

            public function stream(array $messages, array $options = array(), ?callable $onChunk = null): mixed
            {
                return array( 'content' => $this->providerSlug . '-stream' );
            }

            public function listModels(): mixed
            {
                return array( $this->providerSlug . '-model' );
            }

            protected function getDefaultBaseUrl(): string
            {
                return 'https://example.invalid/';
            }
        };
    }

    private function messages(): array
    {
        return array(
            array( 'role' => 'user', 'content' => 'Say hello.' ),
        );
    }

    private function classifier(string $tier = 'simple'): ComplexityClassifierInterface
    {
        return new class ($tier) implements ComplexityClassifierInterface {
            public function __construct(private readonly string $tier)
            {
            }

            public function classify(array $messages, array $options = array()): array
            {
                return array( 'tier' => $this->tier, 'confidence' => 0.9, 'reason' => 'fixture' );
            }
        };
    }

    private function validator(bool $acceptable, float $confidence): ResponseValidatorInterface
    {
        return new class ($acceptable, $confidence) implements ResponseValidatorInterface {
            public function __construct(
                private readonly bool $acceptable,
                private readonly float $confidence,
            ) {
            }

            public function validate(mixed $response, array $messages, array $options = array()): array
            {
                return array(
                    'acceptable' => $this->acceptable,
                    'confidence' => $this->confidence,
                    'reason'     => 'fixture',
                );
            }
        };
    }

    /**
     * Recording extractor fake.
     *
     * @param ResponseConfidence|null $next Value returned by extract().
     * @param int                     $calls Receives the call count by reference.
     */
    private function extractor(?ResponseConfidence $next, int &$calls): ConfidenceExtractorInterface
    {
        return new class ($next, $calls) implements ConfidenceExtractorInterface {
            private ?ResponseConfidence $next;

            private int $calls;

            public function __construct(?ResponseConfidence $next, int &$calls)
            {
                $this->next  = $next;
                $this->calls = &$calls;
            }

            public function supports(string $provider): bool
            {
                return true;
            }

            public function extract(array $response, string $provider = '', string $model = ''): ResponseConfidence
            {
                $this->calls++;

                return $this->next ?? ResponseConfidence::unavailable($provider, $model);
            }
        };
    }

    private function cascade(
        ?ResponseValidatorInterface $validator,
        ?ConfidenceExtractorInterface $extractor = null,
        array $settings = array(),
        ?ConfidenceCalibratorInterface $calibrator = null
    ): CascadeRouter {
        $cascade = new CascadeRouter(
            $this->createSettings($settings),
            $this->createErrors(),
            $this->classifier(),
            $validator,
            $extractor,
            $calibrator
        );

        $cascade->register($this->primary);

        return $cascade;
    }

    /**
     * @return array<string, mixed>
     */
    private function config(array $overrides = array()): array
    {
        return \array_merge(
            array( 'provider' => 'openai', 'cascade_tier_1_model' => 'openai-mini' ),
            $overrides
        );
    }

    private function confidence(float $value): ResponseConfidence
    {
        return new ResponseConfidence(
            $value,
            ResponseConfidence::SOURCE_LOGPROB,
            ResponseConfidence::METHOD_MIN,
            5,
            '',
            'openai-mini',
            'openai'
        );
    }

    public function test_null_extractor_never_measures_or_annotates(): void
    {
        $cascade = $this->cascade($this->validator(true, 0.9));

        $result = $cascade->chat($this->messages(), array(), $this->config());

        $this->assertSame(1, $cascade->getStats()['accepted']);
        $this->assertArrayNotHasKey('_nvoos_confidence', $result);
        $this->assertArrayNotHasKey('logprobs', $this->primary->calls[0]['options']);
        $this->assertSame(1, $cascade->getStats()['accepted_validator']);
        $this->assertSame(0, $cascade->getStats()['accepted_response']);
        $this->assertSame(0, $cascade->getStats()['shadow']);
    }

    public function test_validator_mode_with_extractor_is_shadow_measurement(): void
    {
        $calls     = 0;
        $extractor = $this->extractor($this->confidence(0.3), $calls);
        $cascade   = $this->cascade($this->validator(true, 0.9), $extractor);

        $result = $cascade->chat($this->messages(), array(), $this->config());

        $stats = $cascade->getStats();
        // The validator still decides: a low confidence must not escalate.
        $this->assertSame(1, $stats['accepted']);
        $this->assertSame(0, $stats['escalated']);
        $this->assertSame(1, $calls);
        $this->assertSame(1, $stats['shadow']);
        $this->assertSame(0, $stats['shadow_would_accept']);
        $this->assertSame(1, $stats['shadow_would_escalate']);
        // The counterfactual is recorded for calibration.
        $this->assertTrue($result['_nvoos_confidence']['shadow']);
        $this->assertFalse($result['_nvoos_confidence']['would_accept']);
        $this->assertSame('validator', $result['_nvoos_confidence']['mode']);
    }

    public function test_calibrator_is_applied_before_the_response_gate(): void
    {
        $calls     = 0;
        $extractor = $this->extractor($this->confidence(0.6), $calls);

        $calibrator = new class () implements ConfidenceCalibratorInterface {
            public function calibrate(ResponseConfidence $confidence): ResponseConfidence
            {
                return $confidence->withCalibration(0.95, 'iso-boost', true);
            }
        };

        $cascade = $this->cascade($this->validator(true, 0.9), $extractor, array(), $calibrator);

        $result = $cascade->chat(
            $this->messages(),
            array(),
            $this->config(
                array(
                    'cascade_confidence_mode'               => 'response',
                    'cascade_response_confidence_threshold' => 0.9,
                )
            )
        );

        // Raw 0.6 would fail a 0.9 threshold; the calibrated 0.95 passes, so
        // the map is applied before the comparison.
        $this->assertSame(1, $cascade->getStats()['accepted']);
        $this->assertEqualsWithDelta(0.95, $result['_nvoos_confidence']['value'], 1.0e-9);
        $this->assertSame('iso-boost', $result['_nvoos_confidence']['calibration_id']);
    }

    public function test_mode_from_settings_enables_gated_path_and_requests_logprobs(): void
    {
        $calls     = 0;
        $extractor = $this->extractor($this->confidence(0.95), $calls);
        $cascade   = $this->cascade(
            $this->validator(true, 0.5),
            $extractor,
            array( 'cascade_confidence_mode' => 'response' )
        );

        $result = $cascade->chat($this->messages(), array(), $this->config());

        $this->assertSame(1, $cascade->getStats()['accepted']);
        $this->assertSame(1, $calls);
        $this->assertTrue($this->primary->calls[0]['options']['logprobs']);
        $this->assertSame('response', $result['_nvoos_confidence']['mode']);
    }

    public function test_response_mode_accepts_on_high_response_confidence(): void
    {
        $calls     = 0;
        $extractor = $this->extractor($this->confidence(0.95), $calls);
        $cascade   = $this->cascade($this->validator(true, 0.5), $extractor);

        $result = $cascade->chat(
            $this->messages(),
            array(),
            $this->config(array( 'cascade_confidence_mode' => 'response' ))
        );

        $stats = $cascade->getStats();
        $this->assertSame(1, $calls);
        $this->assertSame(1, $stats['accepted']);
        $this->assertSame(1, $stats['accepted_response']);
        $this->assertSame(0, $stats['accepted_both']);
        $this->assertSame('openai-result', $result['content']);
        $this->assertArrayHasKey('_nvoos_confidence', $result);
        $this->assertEqualsWithDelta(0.95, $result['_nvoos_confidence']['value'], 1.0e-9);
        $this->assertSame(0.85, $result['_nvoos_confidence']['threshold']);
        $this->assertSame('response', $result['_nvoos_confidence']['mode']);
        $this->assertSame(ResponseConfidence::SOURCE_LOGPROB, $result['_nvoos_confidence']['source']);
    }

    public function test_response_mode_escalates_on_low_response_confidence(): void
    {
        $calls     = 0;
        $extractor = $this->extractor($this->confidence(0.3), $calls);
        $cascade   = $this->cascade($this->validator(true, 0.9), $extractor);

        $this->primary->responses = array(
            array( 'content' => 'tier1-result' ),
            array( 'content' => 'primary-result' ),
        );

        $result = $cascade->chat(
            $this->messages(),
            array(),
            $this->config(
                array(
                    'cascade_confidence_mode'               => 'response',
                    'cascade_response_confidence_threshold' => 0.5,
                )
            )
        );

        $stats = $cascade->getStats();
        $this->assertSame('primary-result', $result['content']);
        $this->assertCount(2, $this->primary->calls);
        $this->assertSame(1, $stats['escalated']);
        $this->assertSame(1, $stats['escalated_confidence']);
        $this->assertSame(0, $stats['accepted']);
    }

    public function test_response_mode_falls_back_to_validator_when_signal_is_unavailable(): void
    {
        $calls     = 0;
        $extractor = $this->extractor(null, $calls);
        $cascade   = $this->cascade($this->validator(true, 0.9), $extractor);

        $result = $cascade->chat(
            $this->messages(),
            array(),
            $this->config(array( 'cascade_confidence_mode' => 'response' ))
        );

        $stats = $cascade->getStats();
        $this->assertSame(1, $calls);
        $this->assertSame(1, $stats['accepted']);
        $this->assertSame(1, $stats['confidence_unavailable']);
        $this->assertSame(0, $stats['accepted_response']);
        $this->assertSame(0, $stats['escalated']);
        // No signal means no measurement to annotate — never `value: 0.0`.
        $this->assertArrayNotHasKey('_nvoos_confidence', $result);
    }

    public function test_response_threshold_inherits_validator_threshold_when_unset(): void
    {
        $calls     = 0;
        $extractor = $this->extractor($this->confidence(0.8), $calls);
        $cascade   = $this->cascade($this->validator(true, 0.9), $extractor);

        $this->primary->responses = array(
            array( 'content' => 'tier1-result' ),
            array( 'content' => 'primary-result' ),
        );

        $result = $cascade->chat(
            $this->messages(),
            array(),
            $this->config(
                array(
                    'cascade_confidence_mode'       => 'response',
                    'cascade_confidence_threshold'  => 0.9,
                )
            )
        );

        $this->assertSame('primary-result', $result['content']);
        $this->assertSame(1, $cascade->getStats()['escalated_confidence']);
    }

    public function test_both_mode_requires_both_signals(): void
    {
        $calls     = 0;
        $extractor = $this->extractor($this->confidence(0.2), $calls);
        $cascade   = $this->cascade($this->validator(true, 0.9), $extractor);

        $this->primary->responses = array(
            array( 'content' => 'tier1-result' ),
            array( 'content' => 'primary-result' ),
        );

        $result = $cascade->chat(
            $this->messages(),
            array(),
            $this->config(
                array(
                    'cascade_confidence_mode'               => 'both',
                    'cascade_response_confidence_threshold' => 0.5,
                )
            )
        );

        $this->assertSame('primary-result', $result['content']);
        $this->assertSame(1, $cascade->getStats()['escalated_confidence']);
    }

    public function test_both_mode_accepts_and_annotates_when_both_pass(): void
    {
        $calls     = 0;
        $extractor = $this->extractor($this->confidence(0.9), $calls);
        $cascade   = $this->cascade($this->validator(true, 0.9), $extractor);

        $result = $cascade->chat(
            $this->messages(),
            array(),
            $this->config(
                array(
                    'cascade_confidence_mode'               => 'both',
                    'cascade_response_confidence_threshold' => 0.5,
                )
            )
        );

        $stats = $cascade->getStats();
        $this->assertSame(1, $stats['accepted']);
        $this->assertSame(1, $stats['accepted_validator']);
        $this->assertSame(1, $stats['accepted_response']);
        $this->assertSame(1, $stats['accepted_both']);
        $this->assertSame('both', $result['_nvoos_confidence']['mode']);
        $this->assertSame(0.5, $result['_nvoos_confidence']['threshold']);
    }

    public function test_invalid_mode_falls_back_to_validator_gate(): void
    {
        $calls     = 0;
        $extractor = $this->extractor($this->confidence(0.99), $calls);
        $cascade   = $this->cascade($this->validator(true, 0.5), $extractor);

        $this->primary->responses = array(
            array( 'content' => 'tier1-result' ),
            array( 'content' => 'primary-result' ),
        );

        $result = $cascade->chat(
            $this->messages(),
            array(),
            $this->config(array( 'cascade_confidence_mode' => 'bogus' ))
        );

        // A typo must not loosen the gate: the validator threshold applies.
        // The extractor still measures (shadow), but its signal cannot accept.
        $this->assertSame('primary-result', $result['content']);
        $this->assertSame(1, $calls);
        $this->assertSame(1, $cascade->getStats()['escalated']);
        $this->assertSame(0, $cascade->getStats()['escalated_confidence']);
        $this->assertSame(1, $cascade->getStats()['shadow']);
        $this->assertSame(1, $cascade->getStats()['shadow_would_accept']);
    }
}
