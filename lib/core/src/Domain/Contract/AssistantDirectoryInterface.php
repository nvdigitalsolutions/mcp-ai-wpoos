<?php

/**
 * The assistant view an OpenAI-compatible facade needs.
 *
 * The facade exposes two model families: raw provider models and assistants.
 * An assistant selector (`nvoos/assistant/<id>`) is only valid when the host
 * can resolve that id **inside the caller's estate** and describe it well
 * enough for `GET /models`.
 *
 * This is deliberately narrower than `AssistantServiceInterface`. The facade
 * needs one lookup and one listing, not the identity contract's default and
 * per-user surfaces, and the WordPress host has no working implementation of
 * that broader contract today.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface AssistantDirectoryInterface
{
    /**
     * Configuration for one assistant in the caller's estate.
     *
     * Return `null` rather than an empty array for an unknown or
     * other-estate id: the facade turns "not found" into a 404 and must not
     * invent an assistant-less turn from an empty record.
     *
     * @param int $assistantId Host assistant id.
     *
     * @return array<string, mixed>|null Assistant configuration, or null when it is not in this estate.
     */
    public function assistantConfig(int $assistantId): ?array;

    /**
     * Assistants the estate exposes as model selectors.
     *
     * @return list<array{id: int, name?: string, created?: int}>
     */
    public function assistantModels(): array;
}
