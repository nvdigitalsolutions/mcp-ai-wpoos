<?php

/**
 * One email address and its display name.
 *
 * A provider payload always has this pair, and the three send clients would
 * otherwise each parse the caller's `"a@b"` / `[ 'email' => …, 'name' => … ]`
 * shapes differently. Parsing once here also puts the header-injection guard in
 * one place: a display name is data, never a header line.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Entity;

final readonly class EmailAddress
{
    public function __construct(
        public string $email,
        public string $name = '',
    ) {
    }

    /**
     * Read one address from a tool argument.
     *
     * Accepts an email string or an array with `email` and optional `name`.
     * Returns null for anything that is not a valid address, so the caller can
     * report the field rather than send a request the provider will reject.
     */
    public static function fromValue(mixed $value): ?self
    {
        if (is_string($value)) {
            $email = trim($value);
            $name  = '';
        } elseif (is_array($value)) {
            $email = isset($value['email']) && is_scalar($value['email'])
                ? trim((string) $value['email'])
                : '';
            $name = isset($value['name']) && is_scalar($value['name'])
                ? trim((string) $value['name'])
                : '';
        } else {
            return null;
        }

        if ('' === $email || false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        // A newline in a display name is a header injection attempt.
        $name = trim((string) preg_replace('/[\r\n]+/', ' ', $name));

        return new self($email, $name);
    }

    /**
     * @return array{email: string, name?: string}
     */
    public function toArray(): array
    {
        $row = array('email' => $this->email);

        if ('' !== $this->name) {
            $row['name'] = $this->name;
        }

        return $row;
    }

    /**
     * The RFC 5322 mailbox form, for form-encoded providers.
     */
    public function toMailbox(): string
    {
        return '' !== $this->name
            ? sprintf('%s <%s>', $this->name, $this->email)
            : $this->email;
    }
}
