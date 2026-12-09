<?php

/**
 * Create a Frappe CRM lead.
 *
 * Requires the Frappe CRM app (v1). The DocType is `CRM Lead`; `first_name` and
 * `status` are required on the site, and this tool always sets `status` to New
 * — a lead is new by definition, and qualification belongs in the CRM. Source
 * and owner are validated as site records, not against a hard-coded list,
 * because both are configurable per site.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

class FrappeCreateLeadTool extends FrappeCreateTool
{
    private const DOCTYPE = 'CRM Lead';

    public function getSlug(): string
    {
        return 'frappe_create_lead';
    }

    public function getName(): string
    {
        return 'Frappe Create Lead';
    }

    public function getDescription(): string
    {
        return 'Create a new lead in Frappe CRM. `first_name` is required. Optionally set '
            . '`last_name`, `email`, `mobile_no`, `organization`, `job_title`, `website` and '
            . '`source` (an existing CRM Lead Source). The lead is always created with status '
            . 'New; qualify it and assign an owner in the CRM. Set `dry_run` to preview the exact '
            . 'payload. Requires the Frappe CRM app and a Frappe user with create permission on '
            . 'CRM Lead.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'first_name'   => array(
                    'type'        => 'string',
                    'description' => 'The lead first name.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'last_name'    => array(
                    'type'        => 'string',
                    'description' => 'The lead last name.',
                    'maxLength'   => 140,
                ),
                'email'        => array(
                    'type'        => 'string',
                    'description' => 'The lead email address.',
                    'maxLength'   => 140,
                ),
                'mobile_no'    => array(
                    'type'        => 'string',
                    'description' => 'The lead mobile number.',
                    'maxLength'   => 40,
                ),
                'organization' => array(
                    'type'        => 'string',
                    'description' => 'The company the lead belongs to.',
                    'maxLength'   => 140,
                ),
                'job_title'    => array(
                    'type'        => 'string',
                    'description' => 'The lead job title.',
                    'maxLength'   => 140,
                ),
                'website'      => array(
                    'type'        => 'string',
                    'description' => 'The lead company website.',
                    'maxLength'   => 200,
                ),
                'source'       => array(
                    'type'        => 'string',
                    'description' => 'An existing CRM Lead Source, e.g. "Cold Calling".',
                    'maxLength'   => 140,
                ),
                'dry_run'      => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the lead.',
                ),
            ),
            'required'             => array( 'first_name' ),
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

        $firstName = $this->textArg($arguments, 'first_name', 140);

        if (! is_string($firstName)) {
            return $this->errors->validationFailed(
                'A lead first name is required.',
                array( 'first_name' => array( 'Use 1 to 140 characters without control bytes.' ) )
            );
        }

        $firstName = $this->documentName($firstName);

        if ('' === $firstName) {
            return $this->errors->validationFailed(
                'A lead first name is required.',
                array( 'first_name' => array( 'Use 1 to 140 characters without control characters.' ) )
            );
        }

        $lastName    = $this->textArg($arguments, 'last_name', 140);
        $organization = $this->textArg($arguments, 'organization', 140);
        $jobTitle    = $this->textArg($arguments, 'job_title', 140);
        $website     = $this->textArg($arguments, 'website', 200);
        $email        = $this->emailArg($arguments, 'email');
        $mobile       = $this->phoneArg($arguments, 'mobile_no');
        $source       = $this->textArg($arguments, 'source', 140);

        if (false === $lastName || false === $organization || false === $jobTitle || false === $website) {
            return $this->errors->validationFailed(
                'A lead field is invalid.',
                array(
                    'last_name'    => array( 'Use at most 140 characters without control bytes.' ),
                    'organization' => array( 'Use at most 140 characters without control bytes.' ),
                    'job_title'    => array( 'Use at most 140 characters without control bytes.' ),
                    'website'      => array( 'Use at most 200 characters without control bytes.' ),
                )
            );
        }

        if (false === $email) {
            return $this->errors->validationFailed(
                'The lead email is invalid.',
                array( 'email' => array( 'Use a valid email address.' ) )
            );
        }

        if (false === $mobile) {
            return $this->errors->validationFailed(
                'The lead mobile number is invalid.',
                array( 'mobile_no' => array( 'Use digits, spaces, dashes, parentheses and an optional leading +.' ) )
            );
        }

        if (false === $source) {
            return $this->errors->validationFailed(
                'The lead source is invalid.',
                array( 'source' => array( 'Use an existing CRM Lead Source without control bytes.' ) )
            );
        }

        $values = array(
            'first_name' => $firstName,
            'status'     => 'New',
        );

        if (is_string($lastName)) {
            $values['last_name'] = $lastName;
        }

        if (is_string($email)) {
            $values['email'] = $email;
        }

        if (is_string($mobile)) {
            $values['mobile_no'] = $mobile;
        }

        if (is_string($organization)) {
            $values['organization'] = $organization;
        }

        if (is_string($jobTitle)) {
            $values['job_title'] = $jobTitle;
        }

        if (is_string($website)) {
            $values['website'] = $website;
        }

        if (is_string($source)) {
            $values['source'] = $source;
        }

        return $this->createDraft(self::DOCTYPE, $arguments, $values);
    }
}
