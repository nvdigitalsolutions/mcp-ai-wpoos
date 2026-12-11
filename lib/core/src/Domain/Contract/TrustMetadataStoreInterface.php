<?php

/**
 * Trust metadata store — the read/write seam for content labels.
 *
 * Labels have to outlive a single turn: a Paper Store record written today is
 * read next week, and the reader still needs to know the record came from a
 * peer rather than the user. The port is intentionally tiny and keyed by an
 * opaque string so each host can choose its storage (an option, post meta, a
 * cache) without the runtime knowing.
 *
 * ## A missing record is not a trusted record
 *
 * `read()` returns null when nothing is stored. Callers must treat null as
 * untrusted for every non-user source; see `ContentTrust::defaultTainted()`.
 * A store that returned a default `user` label for a missing key would turn
 * "we have no idea where this came from" into "the user wrote it", which is the
 * exact confusion the label exists to prevent.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\ValueObject\ContentTrust;

interface TrustMetadataStoreInterface
{
    /**
     * Store or replace the label for a key.
     */
    public function write(string $key, ContentTrust $trust): void;

    /**
     * Read a label, or null when none is stored.
     */
    public function read(string $key): ?ContentTrust;

    /**
     * Remove a label.
     */
    public function forget(string $key): void;
}
