<?php

/**
 * Thrown when training input is unusable.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Exception;

use InvalidArgumentException;

final class InvalidTrainingDataException extends InvalidArgumentException
{
}
