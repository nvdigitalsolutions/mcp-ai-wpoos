<?php

/**
 * Brevo transactional email client.
 *
 * A distinct interface so the container can bind three providers without
 * ambiguity: all three implement `TransactionalEmailClientInterface`.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface BrevoClientInterface extends TransactionalEmailClientInterface
{
}
