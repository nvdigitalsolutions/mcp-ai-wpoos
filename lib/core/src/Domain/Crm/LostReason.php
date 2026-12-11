<?php

/**
 * Why a deal was lost.
 *
 * The code pack is closed so reports can group without free-text drift; `other`
 * requires a note. The value object is shared by the deal tool and the console
 * picker so both accept exactly the same vocabulary.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use InvalidArgumentException;

final class LostReason
{
    public const PRICE        = 'price';
    public const TIMING       = 'timing';
    public const COMPETITOR   = 'competitor';
    public const NO_BUDGET    = 'no_budget';
    public const NO_RESPONSE  = 'no_response';
    public const NOT_A_FIT    = 'not_a_fit';
    public const DUPLICATE    = 'duplicate';
    public const OTHER        = 'other';

    public const CODES = array(
        self::PRICE,
        self::TIMING,
        self::COMPETITOR,
        self::NO_BUDGET,
        self::NO_RESPONSE,
        self::NOT_A_FIT,
        self::DUPLICATE,
        self::OTHER,
    );

    public const MAX_NOTE = 500;

    public function __construct(
        public readonly string $code,
        public readonly string $note = '',
    ) {
        if (! in_array($code, self::CODES, true)) {
            throw new InvalidArgumentException('Unknown lost reason.');
        }

        if (self::OTHER === $code && '' === trim($note)) {
            throw new InvalidArgumentException('The "other" reason needs a note.');
        }

        if (strlen($note) > self::MAX_NOTE) {
            throw new InvalidArgumentException(sprintf('A lost-reason note may be at most %d characters.', self::MAX_NOTE));
        }
    }

    /**
     * @param array<string, mixed> $row Stored fields.
     */
    public static function fromArray(array $row): self
    {
        return new self(
            (string) ( $row['code'] ?? '' ),
            (string) ( $row['note'] ?? '' )
        );
    }

    /**
     * @return array{code: string, note: string}
     */
    public function toArray(): array
    {
        return array(
            'code' => $this->code,
            'note' => $this->note,
        );
    }
}
