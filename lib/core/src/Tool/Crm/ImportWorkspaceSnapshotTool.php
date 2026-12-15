<?php

/**
 * Imports a workspace bundle: preview by default.
 *
 * The service owns the conflict policy and the newer-local guard; this tool owns
 * the wire shape and turns a refused bundle into a typed validation error.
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
use Nvoos\Core\Application\Crm\WorkspaceImportPlanner;
use Nvoos\Core\Application\Crm\WorkspaceImportService;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\WorkspaceSnapshotStoreInterface;
use Nvoos\Core\Domain\Crm\WorkspaceSnapshot;
use Nvoos\Core\Tool\AbstractTool;

final class ImportWorkspaceSnapshotTool extends AbstractTool
{
    public function __construct(
        ErrorFactoryInterface $e,
        private readonly WorkspaceSnapshotStoreInterface $store,
    ) {
        parent::__construct($e);
    }

    public function getSlug(): string
    {
        return 'import_workspace_snapshot';
    }

    public function getName(): string
    {
        return 'Import Workspace Snapshot';
    }

    public function getDescription(): string
    {
        return 'Previews or applies a CRM workspace bundle. Dry run is the default; merge keeps a local record newer than the bundle and reports it as a conflict, and only an explicit overwrite may replace it. Unknown sections are preserved.';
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
                    'type'      => 'string',
                    'description' => 'Workspace id to import into.',
                    'maxLength' => 100,
                ),
                'bundle'       => array(
                    'type'        => 'object',
                    'description' => 'A snapshot bundle (kind, schema_version, sections).',
                ),
                'policy'       => array(
                    'type'        => 'string',
                    'description' => 'Conflict policy. Default: skip.',
                    'enum'        => WorkspaceImportPlanner::POLICIES,
                    'default'     => WorkspaceImportPlanner::POLICY_SKIP,
                ),
                'dry_run'      => array(
                    'type'        => 'boolean',
                    'description' => 'Preview without writing. Default: true.',
                    'default'     => true,
                ),
            ),
            'required'             => array('workspace_id', 'bundle'),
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

        $bundle = $this->objectParam($arguments, 'bundle');
        $policy = strtolower(trim($this->stringParam($arguments, 'policy', WorkspaceImportPlanner::POLICY_SKIP)));
        $dryRun = $this->boolParam($arguments, 'dry_run', true);

        try {
            $snapshot = WorkspaceSnapshot::fromArray($bundle);
            $result   = ( new WorkspaceImportService($this->store) )->import($workspaceId, $snapshot, $policy, $dryRun);
        } catch (InvalidArgumentException $exception) {
            return $this->errors->validationFailed(
                $exception->getMessage(),
                array('bundle' => array($exception->getMessage()))
            );
        }

        return $this->success(
            $dryRun ? 'Import previewed; nothing was written.' : 'Workspace imported.',
            array_merge(array('workspace_id' => $workspaceId), $result)
        );
    }
}
