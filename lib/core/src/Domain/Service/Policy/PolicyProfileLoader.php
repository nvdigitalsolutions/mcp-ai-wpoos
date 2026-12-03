<?php

/**
 * Loads and validates a policy profile document.
 *
 * Validation is intentionally strict: an unknown effect, a duplicate rule id,
 * an unknown operator, or a condition path outside `subject.*`, `resource.*`,
 * or `action` is an error. A typo that silently becomes "no condition" is how
 * a deny rule stops denying.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Service\Policy;

use Nvoos\Core\Domain\Error\ValidationException;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyProfile;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyRule;

final class PolicyProfileLoader
{
    /** @var list<string> */
    private const TOP_LEVEL = array('version', 'profile', 'default', 'rules', 'metadata');

    /** @var list<string> */
    private const RULE_KEYS = array('id', 'priority', 'effect', 'when', 'reason', 'obligations');

    /** @var list<string> */
    private const OPERATORS = array('any', 'none', 'contains', 'in', 'exists');

    /** @var list<string> */
    private const DEFAULT_EFFECTS = array(PolicyProfile::DEFAULT_ALLOW, PolicyProfile::DEFAULT_DENY);

    /** @var list<string> */
    private const EFFECTS = array(
        PolicyRule::EFFECT_ALLOW,
        PolicyRule::EFFECT_DENY,
        PolicyRule::EFFECT_REQUIRE_APPROVAL,
    );

    /**
     * Load a profile from a JSON file.
     *
     * @throws ValidationException When the file is unreadable or invalid.
     */
    public static function fromFile(string $path): PolicyProfile
    {
        if (! \is_file($path) || ! \is_readable($path)) {
            throw new ValidationException(
                'Policy profile file is not readable.',
                array('path' => array('File not found or not readable.'))
            );
        }

        $json = \file_get_contents($path);

        if (false === $json) {
            throw new ValidationException(
                'Policy profile file could not be read.',
                array('path' => array('Read failed.'))
            );
        }

        return self::fromJson($json);
    }

    /**
     * Load a profile from a JSON string.
     *
     * @throws ValidationException When the JSON or the document is invalid.
     */
    public static function fromJson(string $json): PolicyProfile
    {
        try {
            $document = \json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new ValidationException(
                'Policy profile is not valid JSON.',
                array('$' => array($exception->getMessage())),
                $exception
            );
        }

        if (! \is_array($document)) {
            throw new ValidationException(
                'Policy profile must be a JSON object.',
                array('$' => array('Expected an object.'))
            );
        }

        $errors  = array();
        $profile = self::parse($document, $errors);

        if (array() !== $errors || null === $profile) {
            throw new ValidationException(
                'Policy profile failed validation.',
                array() !== $errors ? $errors : array('$' => array('Unknown validation failure.'))
            );
        }

        return $profile;
    }

    /**
     * Validate the document and build the profile.
     *
     * @param array<mixed>                 $document Decoded document.
     * @param array<string, list<string>>  $errors   Accumulated field errors.
     */
    private static function parse(array $document, array &$errors): ?PolicyProfile
    {
        foreach (\array_keys($document) as $key) {
            if (! \is_string($key) || ! \in_array($key, self::TOP_LEVEL, true)) {
                $errors['$'][] = \sprintf('Unknown top-level key "%s".', (string) $key);
            }
        }

        $version = $document['version'] ?? null;
        if (! \is_int($version) || $version < 1) {
            $errors['version'][] = 'Version must be an integer of at least 1.';
        }

        $profile = $document['profile'] ?? null;
        if (! \is_string($profile) || '' === \trim($profile)) {
            $errors['profile'][] = 'Profile must be a non-empty string.';
        }

        $default = $document['default'] ?? null;
        if (! \is_string($default) || ! \in_array($default, self::DEFAULT_EFFECTS, true)) {
            $errors['default'][] = 'Default must be "allow" or "deny".';
        }

        $rules = $document['rules'] ?? null;
        if (! \is_array($rules) || ! \array_is_list($rules)) {
            $errors['rules'][] = 'Rules must be a list.';

            return null;
        }

        $parsed = array();
        $seen   = array();

        foreach ($rules as $index => $rule) {
            $path = 'rules.' . (string) $index;

            if (! \is_array($rule)) {
                $errors[$path][] = 'Rule must be an object.';
                continue;
            }

            $ruleErrors = array();

            foreach (\array_keys($rule) as $key) {
                if (! \is_string($key) || ! \in_array($key, self::RULE_KEYS, true)) {
                    $ruleErrors['$'][] = \sprintf('Unknown rule key "%s".', (string) $key);
                }
            }

            $id = $rule['id'] ?? null;
            if (! \is_string($id) || 1 !== \preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/', $id)) {
                $ruleErrors['id'][] = 'Id must be 2–64 lowercase characters (a-z, 0-9, dot, underscore, dash).';
            } elseif (isset($seen[$id])) {
                $ruleErrors['id'][] = 'Rule id is duplicated.';
            } else {
                $seen[$id] = true;
            }

            $priority = $rule['priority'] ?? null;
            if (! \is_int($priority) || $priority < 0) {
                $ruleErrors['priority'][] = 'Priority must be a non-negative integer.';
            }

            $effect = $rule['effect'] ?? null;
            if (! \is_string($effect) || ! \in_array($effect, self::EFFECTS, true)) {
                $ruleErrors['effect'][] = 'Effect must be allow, deny, or require_approval.';
            }

            $when = $rule['when'] ?? null;
            if (! \is_array($when) || array() === $when) {
                $ruleErrors['when'][] = 'When must be a non-empty object.';
            } else {
                self::validateConditions($when, 'when', $ruleErrors);
            }

            $reason = $rule['reason'] ?? null;
            if (null !== $reason && ! \is_string($reason)) {
                $ruleErrors['reason'][] = 'Reason must be a string.';
            }

            $obligations = $rule['obligations'] ?? array();
            if (! \is_array($obligations)) {
                $ruleErrors['obligations'][] = 'Obligations must be an object.';
            }

            if (array() !== $ruleErrors) {
                foreach ($ruleErrors as $field => $messages) {
                    $key = '$' === $field ? $path : $path . '.' . $field;
                    $errors[$key] = $messages;
                }

                continue;
            }

            if (! \is_string($id) || ! \is_int($priority) || ! \is_string($effect) || ! \is_array($when)) {
                $errors[$path][] = 'Rule could not be parsed.';
                continue;
            }

            $parsed[] = new PolicyRule(
                $id,
                $priority,
                $effect,
                $when,
                \is_string($reason) ? $reason : null,
                \is_array($obligations) ? $obligations : array()
            );
        }

        if (array() !== $errors || ! \is_int($version) || ! \is_string($profile) || ! \is_string($default)) {
            return null;
        }

        return new PolicyProfile($version, $profile, $default, $parsed);
    }

    /**
     * Validate a rule's condition map.
     *
     * @param array<mixed>                $when   Condition map.
     * @param string                      $path   Error path prefix.
     * @param array<string, list<string>> $errors Accumulated errors.
     */
    private static function validateConditions(array $when, string $path, array &$errors): void
    {
        foreach ($when as $field => $condition) {
            $fieldPath = $path . '.' . (string) $field;

            if (! \is_string($field) || '' === \trim($field)) {
                $errors[$fieldPath][] = 'Condition field must be a non-empty string.';
                continue;
            }

            if (
                'action' !== $field
                && ! \str_starts_with($field, 'subject.')
                && ! \str_starts_with($field, 'resource.')
            ) {
                $errors[$fieldPath][] = 'Condition field must be "action", or start with "subject." or "resource.".';
                continue;
            }

            if (! \is_array($condition)) {
                $errors[$fieldPath][] = 'Condition must be an object with one operator.';
                continue;
            }

            $operators = \array_keys($condition);

            if (1 !== \count($operators)) {
                $errors[$fieldPath][] = 'Condition must have exactly one operator.';
                continue;
            }

            $operator = $operators[0];

            if (! \is_string($operator) || ! \in_array($operator, self::OPERATORS, true)) {
                $errors[$fieldPath][] = \sprintf('Unknown operator "%s".', (string) $operator);
                continue;
            }

            $operand = $condition[$operator];

            if (\in_array($operator, array('any', 'none', 'in'), true)) {
                if (! \is_array($operand) || array() === $operand) {
                    $errors[$fieldPath][] = \sprintf('Operator "%s" needs a non-empty list.', $operator);
                    continue;
                }

                foreach ($operand as $value) {
                    if (! \is_scalar($value)) {
                        $errors[$fieldPath][] = \sprintf('Operator "%s" values must be scalars.', $operator);
                        break;
                    }
                }

                continue;
            }

            if ('contains' === $operator && ! \is_scalar($operand)) {
                $errors[$fieldPath][] = 'Operator "contains" needs a scalar value.';
                continue;
            }

            if ('exists' === $operator && ! \is_bool($operand)) {
                $errors[$fieldPath][] = 'Operator "exists" needs a boolean.';
            }
        }
    }
}
