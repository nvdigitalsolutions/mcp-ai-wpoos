<?php

/**
 * Thrown when a model id or alias cannot be resolved.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Exception;

use RuntimeException;

final class ModelNotFoundException extends RuntimeException
{
    public function __construct(private readonly string $model_id)
    {
        parent::__construct('ML model not found: ' . $model_id);
    }

    public function modelId(): string
    {
        return $this->model_id;
    }
}
