<?php

/**
 * Thrown when a linear system cannot be solved.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Exception;

use RuntimeException;

final class SingularMatrixException extends RuntimeException
{
}
