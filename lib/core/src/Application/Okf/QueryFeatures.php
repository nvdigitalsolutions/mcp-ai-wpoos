<?php

/**
 * Query features — the cheap, deterministic description a routing plan reads.
 *
 * The router used to decide with a keyword table alone. That is enough to name
 * a *first* source but not enough to say how much each source should contribute
 * when results are fused: a query full of identifiers and digits is asking for
 * an exact record, while a "similar to" question is asking for an embedding
 * search. These features make that difference explicit without a model call.
 *
 * Every feature is computed from the string with fixed rules. No locale, no
 * tokenizer, no network. That matters for two reasons: routing runs on every
 * knowledge turn, and a measured weight change is only meaningful if the inputs
 * to the measurement are reproducible.
 *
 * `language` is a **script** hint, not language detection. It distinguishes
 * Latin from CJK from other scripts because that is what can be read reliably
 * from the characters; claiming to identify a natural language from a short
 * query would be a guess dressed as a feature.
 *
 * @package Nvoos\Core
 * @since   3.7.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Okf;

final class QueryFeatures
{
    public const QUESTION_NONE       = 'none';
    public const QUESTION_DEFINITION = 'definition';
    public const QUESTION_PROCEDURAL = 'procedural';
    public const QUESTION_OTHER      = 'question';

    public const LANGUAGE_LATIN   = 'latin';
    public const LANGUAGE_CJK     = 'cjk';
    public const LANGUAGE_OTHER   = 'other';
    public const LANGUAGE_UNKNOWN = 'unknown';

    /** @var list<string> */
    public const SEMANTIC_MARKERS = array(
        'similar to',
        'semantic',
        'recommend',
        'related to',
        'something like',
        'unstructured',
        'resembles',
    );

    /**
     * @param int          $length           Trimmed query length in bytes.
     * @param int          $token_count      Word-ish tokens.
     * @param float        $identifier_ratio Fraction of tokens that look like identifiers.
     * @param float        $digit_ratio      Digits over non-space characters.
     * @param string       $question_form    One of the QUESTION_* values.
     * @param string       $language         One of the LANGUAGE_* values.
     * @param bool         $has_exact_terms  Quoted phrase, identifier, or acronym present.
     * @param list<string> $semantic_markers Matched SEMANTIC_MARKERS entries.
     */
    public function __construct(
        public readonly int $length,
        public readonly int $token_count,
        public readonly float $identifier_ratio,
        public readonly float $digit_ratio,
        public readonly string $question_form,
        public readonly string $language,
        public readonly bool $has_exact_terms,
        public readonly array $semantic_markers,
    ) {
    }

    public static function fromQuery(string $query): self
    {
        $normalised = trim($query);
        $lower      = strtolower($normalised);
        $tokens     = self::tokens($normalised);

        $identifier_count = 0;
        $acronym          = false;

        foreach ($tokens as $token) {
            if (self::isIdentifier($token)) {
                ++$identifier_count;
            }

            if (strlen($token) >= 2 && $token === strtoupper($token) && preg_match('/^[A-Z]+$/', $token) === 1) {
                $acronym = true;
            }
        }

        $token_count = count($tokens);

        return new self(
            strlen($normalised),
            $token_count,
            $token_count > 0 ? $identifier_count / $token_count : 0.0,
            self::digitRatio($normalised),
            self::questionForm($lower),
            self::script($normalised),
            self::hasQuotedPhrase($normalised) || $identifier_count > 0 || $acronym,
            self::semanticMarkers($lower)
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'length'           => $this->length,
            'token_count'      => $this->token_count,
            'identifier_ratio' => $this->identifier_ratio,
            'digit_ratio'      => $this->digit_ratio,
            'question_form'    => $this->question_form,
            'language'         => $this->language,
            'has_exact_terms'  => $this->has_exact_terms,
            'semantic_markers' => $this->semantic_markers,
        );
    }

    /**
     * Word-ish tokens, keeping `_`, `-`, and `.` inside them.
     *
     * @return list<string>
     */
    private static function tokens(string $query): array
    {
        $parts = preg_split('/[^\p{L}\p{N}_.\-]+/u', $query);

        if (! is_array($parts)) {
            return array();
        }

        $tokens = array();

        foreach ($parts as $part) {
            $part = trim((string) $part, '.-_');

            if ('' !== $part) {
                $tokens[] = $part;
            }
        }

        return $tokens;
    }

    private static function isIdentifier(string $token): bool
    {
        if (strpbrk($token, '_.-') !== false) {
            return strlen($token) >= 3;
        }

        // A letter/digit mix: SKU12, 2FA, gpt4.
        if (preg_match('/^[\p{L}\p{N}]+$/u', $token) === 1 && preg_match('/\p{L}/u', $token) === 1 && preg_match('/\p{N}/u', $token) === 1) {
            return true;
        }

        // camelCase or PascalCase with an internal capital.
        return preg_match('/^[\p{L}]+$/u', $token) === 1
            && preg_match('/[a-z][A-Z]/', $token) === 1;
    }

    private static function digitRatio(string $query): float
    {
        $non_space = preg_replace('/\s+/u', '', $query);

        if (! is_string($non_space) || '' === $non_space) {
            return 0.0;
        }

        $digits = preg_match_all('/\p{N}/u', $non_space);
        $chars  = preg_match_all('/./su', $non_space);

        if (false === $digits || false === $chars || 0 === $chars) {
            return 0.0;
        }

        return min(1.0, $digits / $chars);
    }

    private static function questionForm(string $lower): string
    {
        if (preg_match('/^(what\s+is|what\s+are|what\'s|define|definition\s+of)\b/', $lower) === 1) {
            return self::QUESTION_DEFINITION;
        }

        if (
            preg_match('/^(how\s+(do|to|can|should)|steps\s+to|guide\s+to|procedure\s+for|process\s+for)\b/', $lower) === 1
            || str_contains($lower, 'how to')
            || str_contains($lower, 'how do')
        ) {
            return self::QUESTION_PROCEDURAL;
        }

        if (
            str_ends_with($lower, '?')
            || preg_match('/^(who|when|where|why|which|can|does|is|are|should)\b/', $lower) === 1
        ) {
            return self::QUESTION_OTHER;
        }

        return self::QUESTION_NONE;
    }

    private static function script(string $query): string
    {
        $letters = preg_match_all('/\p{L}/u', $query);

        if (false === $letters || 0 === $letters) {
            return self::LANGUAGE_UNKNOWN;
        }

        if (preg_match('/[\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}\x{AC00}-\x{D7AF}]/u', $query) === 1) {
            return self::LANGUAGE_CJK;
        }

        $latin = preg_match_all('/\p{Latin}/u', $query);

        return false !== $latin && $latin === $letters ? self::LANGUAGE_LATIN : self::LANGUAGE_OTHER;
    }

    private static function hasQuotedPhrase(string $query): bool
    {
        return preg_match('/"[^"]+"|\'[^\']+\'/u', $query) === 1;
    }

    /**
     * @return list<string>
     */
    private static function semanticMarkers(string $lower): array
    {
        $matched = array();

        foreach (self::SEMANTIC_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                $matched[] = $marker;
            }
        }

        return $matched;
    }
}
