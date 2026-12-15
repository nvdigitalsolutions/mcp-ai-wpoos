<?php

/**
 * Shared ground for the contact-management tools.
 *
 * Both providers expose the same argument surface (`action`, `email`, a page
 * `limit`) and the same three local refusals (no action, unknown action, no
 * usable email), so that handling lives here once. A subclass supplies its
 * action vocabulary and the provider-specific calls.
 *
 * **Capability.** As with the send family, the WordPress tools declare
 * `edit_posts` but enforce `manage_options` through a filter; the port enforces
 * the enforced gate (Proposal 164 §164.186).
 *
 * **Argument errors.** The reference returns `wp_mcp_ai_brevo_*` /
 * `wp_mcp_ai_mailjet_*` string codes. The port reports the same refusals
 * through the canonical envelope's validation path, which names the offending
 * field instead of only a code; the condition and the message are the same.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\EmailMarketing;

use Nvoos\Core\Domain\Entity\EmailAddress;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;
use Nvoos\Core\Tool\AbstractTool;

abstract class EmailMarketingContactsTool extends AbstractTool
{
    /**
     * The actions this tool accepts.
     *
     * @return list<string>
     */
    abstract protected function supportedActions(): array;

    public function getRequiredCapability(): string
    {
        return 'manage_options';
    }

    /**
     * Normalise `action` the way the reference's `sanitize_key()` does.
     *
     * @param ToolArgs $arguments Tool arguments.
     */
    protected function normaliseAction(array $arguments): string
    {
        $raw = strtolower($this->stringParam($arguments, 'action'));

        return (string) preg_replace('/[^a-z0-9_]/', '', $raw);
    }

    protected function missingAction(): mixed
    {
        return $this->errors->validationFailed(
            'Action parameter is required.',
            array('action' => array('This field is required.'))
        );
    }

    protected function invalidAction(string $action): mixed
    {
        return $this->errors->validationFailed(
            sprintf(
                '"%s" is not a supported action. Use one of: %s.',
                $action,
                implode(', ', $this->supportedActions())
            ),
            array('action' => array('Choose one of the supported actions.'))
        );
    }

    /**
     * The canonical email of the `email` argument, or null when it is absent or
     * not an address.
     *
     * @param ToolArgs $arguments Tool arguments.
     */
    protected function emailArgument(array $arguments): ?string
    {
        $address = EmailAddress::fromValue($this->stringParam($arguments, 'email'));

        return null === $address ? null : $address->email;
    }

    protected function missingEmail(string $action): mixed
    {
        return $this->errors->validationFailed(
            sprintf('Email address is required for the %s action.', $action),
            array('email' => array('This field is required for this action.'))
        );
    }

    protected function invalidEmail(): mixed
    {
        return $this->errors->validationFailed(
            'The email address is not valid.',
            array('email' => array('Enter a valid email address.'))
        );
    }

    /**
     * The requested list ids, de-duplicated, with non-positive entries dropped.
     *
     * The reference runs `absint()` over the list, which turns a negative id
     * into a positive one and a non-numeric string into `0`. Neither is a list
     * the caller named, so both are dropped here rather than requested.
     *
     * @param ToolArgs $arguments Tool arguments.
     *
     * @return list<int>
     */
    protected function listIds(array $arguments): array
    {
        $ids = array();

        foreach ($this->arrayParam($arguments, 'list_ids') as $value) {
            if (! is_scalar($value)) {
                continue;
            }

            $id = (int) $value;

            if ($id > 0) {
                $ids[ $id ] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * A provider refusal as the canonical error envelope.
     */
    protected function providerFailure(EmailMarketingApiException $e): mixed
    {
        $data = $e->statusCode > 0 ? array('status' => $e->statusCode) : array();

        return $this->errors->create($e->errorCode, $e->getMessage(), $data);
    }
}
