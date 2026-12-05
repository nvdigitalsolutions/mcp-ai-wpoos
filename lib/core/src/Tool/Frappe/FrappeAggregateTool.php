<?php

/**
 * Compute one aggregate over a Frappe DocType.
 *
 * `count`, `sum`, `avg`, `min` and `max` run through
 * `GET /api/method/frappe.client.get_value` with an aggregate expression, which
 * works on both Frappe v15 and v16. Aggregating a configured sensitive field is
 * refused: a salary total is still payroll data even though it is a number.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

class FrappeAggregateTool extends FrappeTool
{
    private const FUNCTIONS = array( 'count', 'sum', 'avg', 'min', 'max' );

    public function getSlug(): string
    {
        return 'frappe_aggregate';
    }

    public function getName(): string
    {
        return 'Frappe Aggregate';
    }

    public function getDescription(): string
    {
        return 'Compute one aggregate over a Frappe DocType: `count`, `sum`, `avg`, `min` or `max`. '
            . '`field` is required for every function except count and must be a plain column name. '
            . '`filters` is a flat object of equality matches. The query runs as the configured '
            . 'user, and aggregating a sensitive payroll, bank or tax field is refused. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'doctype'  => array(
                    'type'        => 'string',
                    'description' => 'The DocType to aggregate.',
                    'minLength'   => 1,
                    'maxLength'   => 100,
                ),
                'function' => array(
                    'type'        => 'string',
                    'description' => 'The aggregate function.',
                    'enum'        => self::FUNCTIONS,
                ),
                'field'    => array(
                    'type'        => 'string',
                    'description' => 'The column to aggregate. Omit for count.',
                    'maxLength'   => 64,
                ),
                'filters'  => array(
                    'type'                 => 'object',
                    'description'          => 'Equality filters: field name to value.',
                    'additionalProperties' => array(
                        'type' => array( 'string', 'number', 'boolean', 'null' ),
                    ),
                ),
            ),
            'required'             => array( 'doctype', 'function' ),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $guard = $this->guard();

        if (null !== $guard) {
            return $guard;
        }

        $doctype = $this->doctypeArg($arguments);

        if ('' === $doctype) {
            return $this->errors->validationFailed(
                'A valid DocType is required.',
                array( 'doctype' => array( 'Use the exact DocType name.' ) )
            );
        }

        $function = isset($arguments['function']) && is_string($arguments['function'])
            ? strtolower(trim($arguments['function']))
            : '';

        if (! in_array($function, self::FUNCTIONS, true)) {
            return $this->errors->validationFailed(
                'A valid aggregate function is required.',
                array( 'function' => array( 'Use count, sum, avg, min or max.' ) )
            );
        }

        $field = '';

        if ('count' !== $function) {
            $field = isset($arguments['field']) && is_string($arguments['field'])
                ? trim($arguments['field'])
                : '';

            if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $field)) {
                return $this->errors->validationFailed(
                    'The aggregate field is invalid.',
                    array( 'field' => array( 'Use a plain column name for sum, avg, min or max.' ) )
                );
            }

            if ($this->isSensitiveField($field)) {
                return $this->errors->validationFailed(
                    'Aggregating a sensitive field is not allowed.',
                    array( 'field' => array( 'Payroll, bank and tax columns are removed from tool output.' ) )
                );
            }
        }

        $filters = $this->filtersArg($arguments);

        if (null === $filters) {
            return $this->errors->validationFailed(
                'The filters are invalid.',
                array( 'filters' => array( 'Use a flat object of up to 20 equality matches.' ) )
            );
        }

        try {
            $value = $this->client->aggregate($doctype, $function, $field, $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $payload = array(
            'doctype'  => $doctype,
            'site'     => $this->site(),
            'function' => $function,
            'field'    => '' === $field ? null : $field,
            'filters'  => $filters,
            'value'    => $value,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf(
                '%s of %s: %s.',
                strtoupper($function),
                '' === $field ? 'documents' : $field,
                $this->displayValue($value)
            ),
            $payload
        );
    }

    /**
     * A scalar for the human sentence.
     */
    private function displayValue(mixed $value): string
    {
        if (null === $value) {
            return 'no value';
        }

        return is_scalar($value) ? (string) $value : 'no value';
    }
}
