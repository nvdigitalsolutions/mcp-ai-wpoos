<?php

/**
 * Post an update to a Gameplan project.
 *
 * An update is a GP Discussion in the project: a titled opening post that the
 * team can reply to. The insert is reversible and never closes or archives
 * anything; `closed_at` stays empty.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

final class FrappeGameplanPostUpdateTool extends FrappeCreateTool
{
    private const DOCTYPE = 'GP Discussion';

    public function getSlug(): string
    {
        return 'frappe_gameplan_post_update';
    }

    public function getName(): string
    {
        return 'Frappe Gameplan Post Update';
    }

    public function getDescription(): string
    {
        return 'Post an update to a Gameplan project as a new discussion (GP Discussion). '
            . '`project`, `title` and `content` are required; `project` is the GP Project '
            . 'name, so resolve a title with frappe_gameplan_project_digest first. Optionally '
            . 'set `team`. The discussion is created open and notifies project members the way '
            . 'a normal Gameplan post does. Set `dry_run` to preview the exact payload without '
            . 'writing. Requires the manage_options capability and a Frappe user with create '
            . 'permission on GP Discussion.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'project' => array(
                    'type'        => 'string',
                    'description' => 'The GP Project name (an autoincrement id).',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'title'   => array(
                    'type'        => 'string',
                    'description' => 'The update title.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'content' => array(
                    'type'        => 'string',
                    'description' => 'The update body as rich text. Newlines and tabs are allowed.',
                    'minLength'   => 1,
                    'maxLength'   => 50000,
                ),
                'team'    => array(
                    'type'        => 'string',
                    'description' => 'Optional GP Team name; defaults to the project team.',
                    'maxLength'   => 140,
                ),
                'dry_run' => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the discussion.',
                ),
            ),
            'required'             => array( 'project', 'title', 'content' ),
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

        $project = $this->documentName($arguments['project'] ?? null);

        if ('' === $project) {
            return $this->errors->validationFailed(
                'A Gameplan project is required.',
                array( 'project' => array( 'Use the GP Project name from the project digest.' ) )
            );
        }

        $title = $this->textArg($arguments, 'title', 140);

        if (! is_string($title)) {
            return $this->errors->validationFailed(
                'An update title is required.',
                array( 'title' => array( 'Use 1 to 140 characters without control bytes.' ) )
            );
        }

        $content = $this->textArg($arguments, 'content', 50000);

        if (! is_string($content)) {
            return $this->errors->validationFailed(
                'An update body is required.',
                array( 'content' => array( 'Use 1 to 50,000 characters without control bytes.' ) )
            );
        }

        $team = $this->documentName($arguments['team'] ?? null);

        if (array_key_exists('team', $arguments) && '' === $team) {
            return $this->errors->validationFailed(
                'The team name is invalid.',
                array( 'team' => array( 'Use a GP Team name without control characters.' ) )
            );
        }

        $values = array(
            'project' => $project,
            'title'   => $title,
            'content' => $content,
        );

        if ('' !== $team) {
            $values['team'] = $team;
        }

        return $this->createDraft(self::DOCTYPE, $arguments, $values);
    }
}
