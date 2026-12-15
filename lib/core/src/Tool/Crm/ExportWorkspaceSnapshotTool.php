<?php

/**
 * Builds a portable workspace bundle from caller-supplied sections.
 *
 * The host assembles the live configuration; this tool applies the export
 * allowlist and secret redaction, so the bundle is safe by the time it leaves
 * the runtime. It does not read storage.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Crm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Crm\WorkspaceSnapshot;
use Nvoos\Core\Tool\AbstractTool;

final class ExportWorkspaceSnapshotTool extends AbstractTool
{
    public function __construct(ErrorFactoryInterface $e)
    {
        parent::__construct($e);
    }

    public function getSlug(): string
    {
        return 'export_workspace_snapshot';
    }

    public function getName(): string
    {
        return 'Export Workspace Snapshot';
    }

    public function getDescription(): string
    {
        return 'Formats a CRM workspace bundle (schema 1): keeps only exportable sections and redacts secret-looking keys. The caller supplies the sections; no credentials, messages, recipients or audit logs are ever exported.';
    }

    public function getRequiredCapability(): string
    {
        return 'edit_posts';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'workspace_id' => array(
                    'type'        => 'string',
                    'description' => 'Workspace id the bundle describes.',
                    'maxLength'   => 100,
                ),
                'sections'     => array(
                    'type'        => 'object',
                    'description' => 'Sections to export, keyed by section name.',
                ),
            ),
            'required'             => array('workspace_id', 'sections'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $workspaceId = trim($this->stringParam($arguments, 'workspace_id'));

        if ('' === $workspaceId) {
            return $this->errors->validationFailed(
                'A workspace id is required.',
                array('workspace_id' => array('Give the workspace id.'))
            );
        }

        $sections = $this->objectParam($arguments, 'sections');

        try {
            $snapshot = WorkspaceSnapshot::export($sections);
        } catch (InvalidArgumentException $exception) {
            return $this->errors->validationFailed(
                $exception->getMessage(),
                array('sections' => array($exception->getMessage()))
            );
        }

        return $this->success(
            'Workspace bundle created.',
            array_merge(array('workspace_id' => $workspaceId), $snapshot->toArray())
        );
    }
}
