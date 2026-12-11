<?php

/**
 * CascadeRouter — cheap-model-first routing with judge-verified escalation.
 *
 * Extends {@see ProviderRouter} and implements the FrugalGPT / RouteLLM /
 * AutoMix cascade pattern: a complexity classifier routes the easy majority
 * of requests to a cheap tier-1 model, and a response validator acts as the
 * "stop judge" — a tier-1 answer is only returned when it validates, and the
 * request escalates to the primary (frontier) provider otherwise.
 *
 * Because it IS a ProviderRouter, it can be injected anywhere a
 * ProviderRouter is consumed (e.g. ChatOrchestrator on the WordPress OOS
 * engine path) without touching the consuming code.
 *
 * The router is deliberately inert by default:
 *   - No classifier or validator → every request passes through to
 *     {@see ProviderRouter::chat()} unchanged.
 *   - No tier-1 configuration → passthrough.
 *   - Tier-1 errors → fail-open escalation to the primary provider.
 *
 * Configuration is read from `options` / `assistantConfig` keys so the
 * WordPress bridge can expose it as assistant meta without a core change:
 *   - `cascade_tier_1_model`    — model override on the same provider.
 *   - `cascade_tier_1_provider` — different provider slug for tier 1.
 *   - `cascade_confidence_threshold` — minimum validator confidence (0..1).
 *   - `cascade_confidence_mode` — which signal gates acceptance:
 *     `validator` (default, pre-3.5 behaviour), `response`, or `both`.
 *     `response` keeps the validator's content verdict and replaces only its
 *     confidence threshold with the measured signal. With an extractor
 *     installed, `validator` is the shadow state: the confidence is measured
 *     and recorded, but the validator decides.
 *   - `cascade_response_confidence_threshold` — minimum response
 *     confidence (0..1); defaults to the validator threshold.
 *
 * Response confidence is a separate, optional signal extracted from the
 * tier-1 completion (logprobs) by a {@see ConfidenceExtractorInterface} and
 * optionally mapped through a {@see ConfidenceCalibratorInterface}. It is
 * inert unless an extractor is injected AND the mode is not `validator`.
 * When a gated mode is active the router asks verified providers for token
 * logprobs; providers it cannot verify are left untouched.
 *
 * Absence of a confidence signal is never treated as a failure: it degrades
 * to the validator gate and increments `confidence_unavailable`. The
 * alternative — escalating every request from a provider that does not
 * emit logprobs — would double spend silently, which is worse than falling
 * back to the gate the caller already configured. `both` therefore means
 * "require both signals when both are present".
 *
 * @link    https://arxiv.org/abs/2305.05176 FrugalGPT (Stanford/TMLR 2024)
 * @credit  Cascade-routing concept inspired by affaan-m/ECC cost-aware LLM
 *          pipeline skill (MIT) and the FrugalGPT/RouteLLM literature.
 * @package Nvoos\Core
 * @since   1.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Provider;

use Nvoos\Core\Application\Provider\Confidence\ConfidenceCalibratorInterface;
use Nvoos\Core\Application\Provider\Confidence\ConfidenceExtractorInterface;
use Nvoos\Core\Domain\Contract\ComplexityClassifierInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\ResponseValidatorInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\ValueObject\ResponseConfidence;
use Nvoos\Core\Infrastructure\Provider\AbstractProviderClient;

class CascadeRouter extends ProviderRouter
{
    /**
     * Default validator-confidence threshold for accepting a tier-1 answer.
     */
    private const DEFAULT_CONFIDENCE_THRESHOLD = 0.85;

    public const MODE_VALIDATOR = 'validator';

    public const MODE_RESPONSE = 'response';

    public const MODE_BOTH = 'both';

    /** @var list<string> */
    private const CONFIDENCE_MODES = array(
        self::MODE_VALIDATOR,
        self::MODE_RESPONSE,
        self::MODE_BOTH,
    );

    /**
     * Provider families verified to return chosen-token logprobs on request.
     *
     * Deliberately narrow: asking a provider that rejects `logprobs` costs a
     * rejected request plus a correction retry on every call. Extend this
     * list only after verifying the provider returns the expected shape.
     *
     * @var list<string>
     */
    private const LOGPROB_PROVIDERS = array(
        'openai',
        'azure',
        'azure_openai',
        'gemini',
        'google',
        'google_gemini',
        'vertex',
        'vertex_ai',
        'huggingface',
        'hf',
    );

    /** Provider families that use the Gemini logprob dialect. @var list<string> */
    private const GEMINI_PROVIDERS = array(
        'gemini',
        'google',
        'google_gemini',
        'vertex',
        'vertex_ai',
    );

    /**
     * Routing statistics, keyed by counter name.
     *
     * @var array<string, int>
     */
    private array $stats = array(
        'requests'             => 0,
        'routed_simple'        => 0,
        'accepted'             => 0,
        'accepted_validator'   => 0,
        'accepted_response'    => 0,
        'accepted_both'        => 0,
        'escalated'            => 0,
        'escalated_confidence' => 0,
        'confidence_unavailable' => 0,
        'shadow'               => 0,
        'shadow_would_accept'  => 0,
        'shadow_would_escalate' => 0,
        'tier1_errors'         => 0,
        'passthrough'          => 0,
    );

    public function __construct(
        SettingsStoreInterface $settings,
        private readonly ErrorFactoryInterface $errors,
        private readonly ?ComplexityClassifierInterface $classifier = null,
        private readonly ?ResponseValidatorInterface $validator = null,
        private readonly ?ConfidenceExtractorInterface $confidenceExtractor = null,
        private readonly ?ConfidenceCalibratorInterface $confidenceCalibrator = null,
    ) {
        parent::__construct($settings, $errors);
    }

    /**
     * Send a chat completion through the cascade.
     *
     * @param array<int, array<string, mixed>> $messages        Chat messages.
     * @param array<string, mixed>             $options         Request options.
     * @param array<string, mixed>             $assistantConfig Assistant
     *                                                          configuration.
     * @return mixed Provider response or error, identical to
     *               {@see ProviderRouter::chat()}.
     */
    public function chat(array $messages, array $options = array(), array $assistantConfig = array()): mixed
    {
        $this->stats['requests']++;

        // Inert without both judge components and a tier-1 target.
        if (null === $this->classifier || null === $this->validator || ! $this->hasTier1Target($options, $assistantConfig)) {
            $this->stats['passthrough']++;
            return parent::chat($messages, $options, $assistantConfig);
        }

        $threshold = $this->resolveThreshold($options, $assistantConfig);

        $classification = $this->classifier->classify($messages, $options);
        $tier = \is_array($classification) ? ( $classification['tier'] ?? '' ) : '';

        if ('simple' !== $tier) {
            // Hard requests skip the cheap tier entirely.
            return parent::chat($messages, $options, $assistantConfig);
        }

        $this->stats['routed_simple']++;

        $mode = $this->resolveConfidenceMode($options, $assistantConfig);

        $tier1Client  = $this->resolveTier1Client($options, $assistantConfig);
        $tier1Options = $this->buildTier1Options($options, $assistantConfig);

        if (null === $tier1Client) {
            $this->stats['passthrough']++;
            return parent::chat($messages, $options, $assistantConfig);
        }

        // The extractor needs token probabilities in the response; ask only
        // from providers verified to return them, and only when an extractor
        // is installed (that is the feature flag).
        if (null !== $this->confidenceExtractor) {
            $tier1Options = $this->buildConfidenceRequestOptions(
                $tier1Options,
                $tier1Client->getProviderSlug()
            );
        }

        $tier1Result = $tier1Client->chat($messages, $tier1Options);

        if ($this->isError($tier1Result)) {
            $this->stats['tier1_errors']++;
            $this->stats['escalated']++;
            return parent::chat($messages, $options, $assistantConfig);
        }

        $verdict    = $this->validator->validate($tier1Result, $messages, $options);
        $acceptable = \is_array($verdict) && ! empty($verdict['acceptable']);
        $confidence = \is_array($verdict) && isset($verdict['confidence'])
            ? (float) $verdict['confidence']
            : 0.0;

        $responseRequested  = self::MODE_RESPONSE === $mode || self::MODE_BOTH === $mode;
        $responseConfidence = null;
        $responseThreshold  = $threshold;

        if ($responseRequested || null !== $this->confidenceExtractor) {
            $responseThreshold = $this->resolveResponseThreshold($options, $assistantConfig, $threshold);
        }

        // Measure whenever an extractor is installed. The mode only decides
        // whether the measurement gates acceptance, so `validator` mode with
        // an extractor is the shadow state: measure, record, do not gate.
        if (
            null !== $this->confidenceExtractor
            && \is_array($tier1Result)
            && $this->confidenceExtractor->supports($tier1Client->getProviderSlug())
        ) {
            $responseConfidence = $this->confidenceExtractor->extract(
                $tier1Result,
                $tier1Client->getProviderSlug(),
                (string) ( $tier1Options['model'] ?? '' )
            );

            if ($responseConfidence->isAvailable() && null !== $this->confidenceCalibrator) {
                $responseConfidence = $this->confidenceCalibrator->calibrate($responseConfidence);
            }
        }

        $responseAvailable = null !== $responseConfidence && $responseConfidence->isAvailable();

        // A missing extractor and a missing logprob are the same thing to the
        // gate: no signal. Count both so misconfiguration is visible.
        if (! $responseAvailable) {
            $this->stats['confidence_unavailable']++;
        }

        $validatorGated = self::MODE_VALIDATOR === $mode || self::MODE_BOTH === $mode;
        $responseGated  = $responseRequested && $responseAvailable;

        $validatorPass = $acceptable;
        if ($validatorGated) {
            $validatorPass = $acceptable && $confidence >= $threshold;
        }

        $responsePass      = true;
        $shadowWouldAccept = null;

        if ($responseAvailable && null !== $responseConfidence) {
            $wouldPass = $responseConfidence->value() >= $responseThreshold;

            // The response signal only vetoes when it actually exists and the
            // mode asks it to; absence falls back to the validator gate.
            if ($responseGated) {
                $responsePass = $wouldPass;
            } else {
                // Shadow: a measured signal that must not decide. Record the
                // counterfactual so calibration can compare it with the
                // validator's decision and, later, with correctness.
                $shadowWouldAccept = $wouldPass;
                $this->stats['shadow']++;

                if ($wouldPass) {
                    $this->stats['shadow_would_accept']++;
                } else {
                    $this->stats['shadow_would_escalate']++;
                }
            }
        }

        if (! $validatorPass || ! $responsePass) {
            $this->stats['escalated']++;

            if (! $responsePass) {
                $this->stats['escalated_confidence']++;
            }

            return parent::chat($messages, $options, $assistantConfig);
        }

        $this->stats['accepted']++;

        // Conditional counters: which gate(s) actually produced a decision.
        // Unavailable signals are reported via `confidence_unavailable`
        // instead, so a fallback accept is never counted as response-gated.
        if ($validatorGated) {
            $this->stats['accepted_validator']++;
        }

        if ($responseGated) {
            $this->stats['accepted_response']++;
        }

        if ($validatorGated && $responseGated) {
            $this->stats['accepted_both']++;
        }

        // The answer came from tier 1, so billing and diagnostics must name
        // that provider and model, not the primary the caller asked for.
        $result = $this->annotateRouting(
            $tier1Result,
            $tier1Client->getProviderSlug(),
            (string) ( $tier1Options['model'] ?? '' ),
            $options,
            'cascade_tier_1',
            2
        );

        // Annotate only a real measurement: `value: 0.0` from an unavailable
        // signal must never look like a genuine low-confidence reading.
        // Absence of the key (plus the `confidence_unavailable` stat) is the
        // honest signal that nothing was measured.
        if ($responseAvailable && null !== $responseConfidence) {
            $extra = array();

            if (null !== $shadowWouldAccept) {
                $extra['shadow']       = true;
                $extra['would_accept'] = $shadowWouldAccept;
            }

            $result = $this->annotateConfidence(
                $result,
                $responseConfidence,
                $responseThreshold,
                $mode,
                $extra
            );
        }

        return $result;
    }

    /**
     * Routing statistics.
     *
     * `accepted_validator` / `accepted_response` / `accepted_both` count only
     * accepts where that gate actually produced a decision, so they sum
     * coherently with `confidence_unavailable`. The `shadow_*` counters
     * record measured-but-not-gating signals for calibration.
     *
     * @return array<string, int>
     */
    public function getStats(): array
    {
        return $this->stats;
    }

    /**
     * Whether any tier-1 target is configured.
     *
     * @param array<string, mixed> $options         Request options.
     * @param array<string, mixed> $assistantConfig Assistant configuration.
     * @return bool
     */
    private function hasTier1Target(array $options, array $assistantConfig): bool
    {
        return '' !== (string) ( $options['cascade_tier_1_model'] ?? $assistantConfig['cascade_tier_1_model'] ?? '' )
            || '' !== (string) ( $options['cascade_tier_1_provider'] ?? $assistantConfig['cascade_tier_1_provider'] ?? '' );
    }

    /**
     * Resolve the validator confidence threshold (0..1).
     *
     * @param array<string, mixed> $options         Request options.
     * @param array<string, mixed> $assistantConfig Assistant configuration.
     * @return float
     */
    private function resolveThreshold(array $options, array $assistantConfig): float
    {
        $raw = $options['cascade_confidence_threshold'] ?? $assistantConfig['cascade_confidence_threshold'] ?? self::DEFAULT_CONFIDENCE_THRESHOLD;
        $threshold = (float) $raw;

        return \max(0.0, \min(1.0, $threshold));
    }

    /**
     * Resolve the tier-1 acceptance mode.
     *
     * Unknown values fall back to `validator`, never to a looser mode: a
     * typo in assistant meta must not quietly widen the gate.
     *
     * @param array<string, mixed> $options         Request options.
     * @param array<string, mixed> $assistantConfig Assistant configuration.
     * @return string One of the self::MODE_* constants.
     */
    private function resolveConfidenceMode(array $options, array $assistantConfig): string
    {
        $raw = $options['cascade_confidence_mode']
            ?? $assistantConfig['cascade_confidence_mode']
            ?? $this->settings->get('cascade_confidence_mode', self::MODE_VALIDATOR);

        $mode = \is_string($raw) ? \strtolower(\trim($raw)) : '';

        return \in_array($mode, self::CONFIDENCE_MODES, true) ? $mode : self::MODE_VALIDATOR;
    }

    /**
     * Resolve the response-confidence threshold (0..1).
     *
     * Response confidence is measured on a different scale from the
     * validator verdict, so it gets its own knob; when unset it inherits the
     * validator threshold so a single configured number keeps working.
     *
     * @param array<string, mixed> $options         Request options.
     * @param array<string, mixed> $assistantConfig Assistant configuration.
     * @param float                $fallback        Validator threshold to inherit.
     * @return float
     */
    private function resolveResponseThreshold(array $options, array $assistantConfig, float $fallback): float
    {
        $raw = $options['cascade_response_confidence_threshold']
            ?? $assistantConfig['cascade_response_confidence_threshold']
            ?? $this->settings->get('cascade_response_confidence_threshold', null);

        if (! \is_numeric($raw)) {
            return $fallback;
        }

        return \max(0.0, \min(1.0, (float) $raw));
    }

    /**
     * Attach the response-confidence record to an accepted tier-1 result.
     *
     * Kept beside `_nvoos_routing` rather than inside it: routing answers
     * "who replied", confidence answers "how sure, against what threshold".
     * Both keys are additive, so existing consumers are unaffected.
     *
     * @param mixed              $result     Provider response.
     * @param ResponseConfidence $confidence Extracted (and calibrated)
     *                                       confidence.
     * @param float              $threshold  Response threshold in force.
     * @param string             $mode       Acceptance mode in force.
     * @param array<string, mixed> $extra    Extra annotation keys (shadow
     *                                       counterfactual).
     * @return mixed The annotated response, or the input when it is an error.
     */
    private function annotateConfidence(
        mixed $result,
        ResponseConfidence $confidence,
        float $threshold,
        string $mode,
        array $extra = array()
    ): mixed {
        if (! \is_array($result) || $this->isError($result)) {
            return $result;
        }

        $record              = $confidence->toArray();
        $record['threshold'] = $threshold;
        $record['mode']      = $mode;

        foreach ($extra as $key => $value) {
            $record[ $key ] = $value;
        }

        $result['_nvoos_confidence'] = $record;

        return $result;
    }

    /**
     * Resolve the tier-1 client.
     *
     * `cascade_tier_1_provider` wins when set; otherwise the primary client
     * carries the tier-1 model override.
     *
     * @param array<string, mixed> $options         Request options.
     * @param array<string, mixed> $assistantConfig Assistant configuration.
     * @return AbstractProviderClient|null
     */
    private function resolveTier1Client(array $options, array $assistantConfig): ?AbstractProviderClient
    {
        $tier1Provider = (string) ( $options['cascade_tier_1_provider'] ?? $assistantConfig['cascade_tier_1_provider'] ?? '' );

        if ('' !== $tier1Provider) {
            return $this->get($tier1Provider);
        }

        return $this->resolveForChat($options, $assistantConfig);
    }

    /**
     * Build the tier-1 request options.
     *
     * A tier-1 model override is applied when present. When routing to a
     * different provider without an explicit tier-1 model, the primary model
     * override is dropped so the tier-1 provider's own default model is used
     * (the primary model may not exist on that provider).
     *
     * @param array<string, mixed> $options         Request options.
     * @param array<string, mixed> $assistantConfig Assistant configuration.
     * @return array<string, mixed>
     */
    private function buildTier1Options(array $options, array $assistantConfig): array
    {
        $tier1Model    = (string) ( $options['cascade_tier_1_model'] ?? $assistantConfig['cascade_tier_1_model'] ?? '' );
        $tier1Provider = (string) ( $options['cascade_tier_1_provider'] ?? $assistantConfig['cascade_tier_1_provider'] ?? '' );
        $tier1Options  = $options;

        if ('' !== $tier1Model) {
            $tier1Options['model'] = $tier1Model;
        } elseif ('' !== $tier1Provider) {
            unset($tier1Options['model']);
        }

        return $tier1Options;
    }

    /**
     * Ask the tier-1 provider for token logprobs.
     *
     * Only providers verified to return chosen-token logprobs are asked;
     * asking a provider that rejects the parameter costs a rejected request
     * plus a correction retry on every call. An explicit caller value always
     * wins, including an explicit `false`.
     *
     * @param array<string, mixed> $options  Tier-1 request options.
     * @param string               $provider Serving provider slug.
     * @return array<string, mixed>
     */
    private function buildConfidenceRequestOptions(array $options, string $provider): array
    {
        $provider = \strtolower(\trim($provider));

        if (! \in_array($provider, self::LOGPROB_PROVIDERS, true)) {
            return $options;
        }

        if (\in_array($provider, self::GEMINI_PROVIDERS, true)) {
            if (! isset($options['response_logprobs'])) {
                $options['response_logprobs'] = true;
            }

            return $options;
        }

        if (! isset($options['logprobs'])) {
            $options['logprobs'] = true;
        }

        return $options;
    }

    /**
     * Whether a provider result represents an error.
     *
     * Delegates to the injected {@see ErrorFactoryInterface} (no framework
     * coupling) and additionally treats array envelopes carrying an `error`
     * key as errors, mirroring {@see ProviderRouter}'s detection.
     *
     * @param mixed $result Provider response.
     * @return bool
     */
    private function isError(mixed $result): bool
    {
        if ($this->errors->isError($result)) {
            return true;
        }

        return \is_array($result) && isset($result['error']);
    }
}
