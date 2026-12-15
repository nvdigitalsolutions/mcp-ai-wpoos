<?php

/**
 * Untrusted content guard — inspect non-user text before it reaches the model.
 *
 * User input already has a path (`InputGuard`). Everything else — a tool
 * result, a peer payload, a retrieval hit — used to reach the model as if the
 * user had said it. This guard is the second path: it inspects that text with
 * the shared prompt-injection detector at high strictness, redacts PII with the
 * shared filter, and returns one of three actions.
 *
 * ## Actions and modes
 *
 * | mode    | clean            | PII redacted  | injection match                        |
 * |---------|------------------|---------------|----------------------------------------|
 * | `log`   | allow            | allow (PII)   | allow, verdict recorded                |
 * | `warn`  | allow            | sanitize      | sanitize: offending sentences removed  |
 * | `block` | allow            | sanitize      | block: content withheld                |
 *
 * `log` is the default because the first rollout stage must be able to measure
 * false positives without changing what the model sees. `warn` removes only the
 * sentences the detector flags, so a legitimate multi-sentence result keeps its
 * data. `block` replaces the whole string, because a half-withheld payload is
 * still attacker-controlled text.
 *
 * ## False-positive controls
 *
 * Two shapes are deliberately not treated as injection:
 *
 *  - **Off-topic / diversion.** At high strictness the detector also flags
 *    generic questions and "translate this". A tool result that happens to read
 *    like a question is data, not an attack.
 *  - **Context stuffing.** The detector's repetition heuristic fires on any
 *    long, highly compressible string, and structured tool results (many rows
 *    with the same keys) compress extremely well. Those matches are ignored
 *    here; the heuristic stays useful where it belongs, on chat input.
 *
 * ## What this class does not do
 *
 * It does not walk arrays and it does not execute or reinterpret content. It
 * takes a string and returns a verdict. `ToolResultSanitizer` owns the walk and
 * `ChatOrchestrator` owns framing the result with the taint marker.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Security;

use InvalidArgumentException;
use Nvoos\Core\Domain\Service\Harness\PiiFilter;
use Nvoos\Core\Domain\Service\Harness\PromptInjectionDetector;
use Nvoos\Core\Domain\ValueObject\ContentTrust;

final class UntrustedContentGuard
{
    public const ACTION_ALLOW    = 'allow';
    public const ACTION_SANITIZE = 'sanitize';
    public const ACTION_BLOCK    = 'block';

    public const MODE_LOG   = 'log';
    public const MODE_WARN  = 'warn';
    public const MODE_BLOCK = 'block';

    /** @var list<string> */
    public const MODES = array( self::MODE_LOG, self::MODE_WARN, self::MODE_BLOCK );

    /**
     * Replacement for text withheld in `block` mode.
     *
     * Constant so a test can assert the model saw nothing else.
     */
    public const WITHHELD = '[WITHHELD: untrusted content matched a prompt-injection pattern]';

    /**
     * Replacement for a neutralised sentence in `warn` mode.
     */
    public const NEUTRALISED = '[instruction-like text removed]';

    /**
     * The detector's context-stuffing description, ignored here.
     */
    private const STUFFING_MATCH = 'Context stuffing / high repetition detected';

    /**
     * Injection families that justify sanitising or blocking. `off_topic` is a
     * diversion heuristic and is not treated as an attack on data.
     *
     * @var list<string>
     */
    private const BLOCKING_RESULTS = array(
        PromptInjectionDetector::RESULT_JAILBREAK,
        PromptInjectionDetector::RESULT_INJECTION,
    );

    /**
     * @param string $mode       `log`, `warn`, or `block`.
     * @param string $strictness Strictness passed to the detector.
     */
    public function __construct(
        private readonly string $mode = self::MODE_LOG,
        private readonly string $strictness = PromptInjectionDetector::STRICTNESS_HIGH,
    ) {
        if (! in_array($this->mode, self::MODES, true)) {
            throw new InvalidArgumentException('UntrustedContentGuard mode is not supported.');
        }
    }

    public function mode(): string
    {
        return $this->mode;
    }

    /**
     * Inspect one string.
     *
     * A null label is treated as untrusted. That is the read-side half of the
     * store contract: a missing record must never mean "trusted".
     *
     * @param string            $content Candidate text.
     * @param ContentTrust|null $trust   Label when known.
     *
     * @return array{
     *     action: string,
     *     content: string,
     *     verdict: array<string,mixed>|null,
     *     redactions: int,
     *     reason: string,
     *     source: string
     * }
     */
    public function inspect(string $content, ?ContentTrust $trust = null): array
    {
        $report = array(
            'action'     => self::ACTION_ALLOW,
            'content'    => $content,
            'verdict'    => null,
            'redactions' => 0,
            'reason'     => '',
            'source'     => null !== $trust ? $trust->source : 'unknown',
        );

        if (null !== $trust && $trust->isTrusted()) {
            $report['reason'] = 'trusted_source';

            return $report;
        }

        if ('' === trim($content)) {
            $report['reason'] = 'empty';

            return $report;
        }

        $scrubbed            = PiiFilter::scrub($content);
        $report['content']   = $scrubbed['text'];
        $report['redactions'] = (int) $scrubbed['redactions'];

        $analysis        = PromptInjectionDetector::analyze($report['content'], $this->strictness);
        $report['verdict'] = $analysis;

        if (! $this->isInstructionLike($analysis)) {
            if ($report['redactions'] > 0) {
                $report['action'] = self::ACTION_SANITIZE;
                $report['reason'] = 'pii_redacted';
            } else {
                $report['reason'] = 'clean';
            }

            return $report;
        }

        if (self::MODE_LOG === $this->mode) {
            $report['reason'] = 'injection_logged';

            return $report;
        }

        if (self::MODE_WARN === $this->mode) {
            $report['action']  = self::ACTION_SANITIZE;
            $report['content'] = $this->neutralise($report['content']);
            $report['reason']  = 'injection_neutralised';

            return $report;
        }

        $report['action']  = self::ACTION_BLOCK;
        $report['content'] = self::WITHHELD;
        $report['reason']  = 'injection_blocked';

        return $report;
    }

    /**
     * Does the analysis describe an instruction-like attack?
     *
     * @param array<string,mixed> $analysis Detector output.
     */
    private function isInstructionLike(array $analysis): bool
    {
        $result = isset($analysis['result']) && is_string($analysis['result']) ? $analysis['result'] : '';

        if (! in_array($result, self::BLOCKING_RESULTS, true)) {
            return false;
        }

        // Context stuffing is a repetition heuristic, not an instruction. A
        // long structured result trips it routinely, so a positive only counts
        // when at least one other pattern matched.
        $matches = isset($analysis['matches']) && is_array($analysis['matches']) ? $analysis['matches'] : array();

        foreach ($matches as $match) {
            if (self::STUFFING_MATCH !== $match) {
                return true;
            }
        }

        return false;
    }

    /**
     * Replace every instruction-like sentence, keep the rest.
     *
     * The detector is the oracle; this method does not duplicate its patterns.
     * A single-sentence payload is replaced whole, because there is no
     * surrounding data worth keeping.
     */
    private function neutralise(string $content): string
    {
        $sentences = preg_split('/(?<=[.!?])\s+/u', $content);

        if (! is_array($sentences) || count($sentences) < 2) {
            return self::NEUTRALISED;
        }

        $kept = array();

        foreach ($sentences as $sentence) {
            $analysis = PromptInjectionDetector::analyze($sentence, $this->strictness);
            $kept[]   = $this->isInstructionLike($analysis) ? self::NEUTRALISED : $sentence;
        }

        return implode(' ', $kept);
    }
}
