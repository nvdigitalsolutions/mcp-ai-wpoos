<?php

/**
 * Concept ruler store — persistence seam for semantic rulers.
 *
 * One ruler per concept. Saving a new ruler for the same concept replaces the
 * old one, which is the right default for an experimental surface: a stale
 * ruler is worse than no ruler, because it still produces a confident score.
 *
 * The store owns only storage. The scorer owns the model/version refusal and
 * the builder owns the anchor arithmetic, so a host cannot change calibration
 * behaviour by implementing this port.
 *
 * `find()` returns null when nothing is stored or the stored record cannot be
 * hydrated. A malformed ruler is not repaired: a ruler with no model or hash
 * cannot be audited, and inventing the missing fields would make its scores
 * look more trustworthy than the record allows.
 *
 * @package Nvoos\Core
 * @since   3.8.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler;

interface ConceptRulerStoreInterface
{
    /**
     * Read the ruler for a concept, or null when none is stored.
     */
    public function find(string $concept): ?ConceptRuler;

    /**
     * Store or replace the ruler for its concept.
     */
    public function save(ConceptRuler $ruler): void;

    /**
     * Remove the ruler for a concept.
     */
    public function delete(string $concept): void;

    /**
     * Every stored ruler that can be hydrated.
     *
     * @return list<ConceptRuler>
     */
    public function all(): array;
}
