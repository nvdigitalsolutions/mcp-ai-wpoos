<?php

/**
 * Capture a project decision, status update or ADR into agent memory.
 *
 * Port of `WP_MCP_AI_Tool_PM_Capture_Decision` (Proposal 164 §164.190). Like
 * the WordPress tool it is a thin envelope over the shared capture service: the
 * only things it decides are the wing, the room vocabulary and the
 * decision-grade defaults.
 *
 * ## Why `tier=core` and `importance=0.85`
 *
 * A decision is the record a later session most needs and is least likely to
 * rediscover. `core` keeps it in hierarchical recall and `0.85` places it above
 * ordinary notes but below an explicit critical flag, which is the same policy
 * the reference encodes.
 *
 * ## Where the provenance lives
 *
 * `sensitivity`, `consent_basis`, `verbatim`, `source` and the temporal bounds
 * are not memory columns; they are exactly what `MemoryStoreInterface::metadata`
 * is for ("the capture policy a tool applied"), so the port writes them there
 * rather than dropping them.
 *
 * **Redaction.** The reference passes captured text through a PII redactor
 * before storage. This tool has no redactor in its dependency set and does not
 * invent one; the deviation is recorded in Proposal 164 §164.190.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\ProjectManagement;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\MemoryStoreInterface;
use Nvoos\Core\Tool\AbstractTool;

final class PmCaptureDecisionTool extends AbstractTool
{
    private const ROOMS = array('decisions', 'status', 'adr');

    private const TIERS = array('core', 'recall', 'archival');

    /** Five years, the reference's decision-grade TTL. */
    private const TTL = 157680000;

    private const DEFAULT_IMPORTANCE = 0.85;

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly MemoryStoreInterface $memory,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'pm_capture_decision';
    }

    public function getName(): string
    {
        return 'Project Management — Capture Decision';
    }

    public function getDescription(): string
    {
        return 'Captures a project decision, status update or Architecture Decision Record into the project memory wing. Decision-grade records are born tier=core so they are always part of "what this project knows".';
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
                'project_id'   => array(
                    'type'        => 'string',
                    'description' => 'Project identifier (project ID, slug or external system id). Forms the wing slug "project/{project_id}".',
                ),
                'room'         => array(
                    'type'        => 'string',
                    'description' => 'Memory room within the project wing.',
                    'enum'        => self::ROOMS,
                ),
                'content'      => array(
                    'type'        => 'string',
                    'description' => 'The decision, update or ADR text, stored verbatim.',
                ),
                'title'        => array(
                    'type'        => 'string',
                    'description' => 'Optional short label for the record.',
                ),
                'importance'   => array(
                    'type'        => 'number',
                    'description' => 'Importance 0.0–1.0 (default: 0.85).',
                    'minimum'     => 0,
                    'maximum'     => 1,
                ),
                'tier'         => array(
                    'type'        => 'string',
                    'description' => 'Memory tier (default: core).',
                    'enum'        => self::TIERS,
                ),
                'tags'         => array(
                    'type'        => 'array',
                    'description' => 'Extra tags. "pm" and "decision" are always added.',
                    'items'       => array('type' => 'string'),
                ),
                'subject_refs' => array(
                    'type'        => 'array',
                    'description' => 'External references (URLs, document ids) for provenance.',
                    'items'       => array('type' => 'string'),
                ),
                'attachments'  => array(
                    'type'        => 'array',
                    'description' => 'Optional attachment descriptors (sha256 / url / mime / attachment_id).',
                    'items'       => array('type' => 'object'),
                ),
                'recorded_at'  => array(
                    'type'        => 'string',
                    'description' => 'When the event occurred, ISO 8601. Defaults to the store\'s own clock.',
                ),
                'valid_from'   => array(
                    'type'        => 'string',
                    'description' => 'Bi-temporal validity start. Defaults to recorded_at.',
                ),
                'valid_until'  => array(
                    'type'        => 'string',
                    'description' => 'Bi-temporal validity end. Set this on a superseded record instead of overwriting it.',
                ),
                'agent_id'     => array(
                    'type'        => 'string',
                    'description' => 'Agent or assistant that owns the memory. Defaults to the execution context.',
                ),
                'dry_run'      => array(
                    'type'        => 'boolean',
                    'description' => 'Describe the record that would be stored without storing it.',
                    'default'     => false,
                ),
            ),
            'required'             => array('project_id', 'room', 'content'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $projectKey = (string) preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($this->stringParam($arguments, 'project_id'))));

        if ('' === $projectKey) {
            return $this->errors->validationFailed(
                'project_id is required.',
                array('project_id' => array('Provide the project identifier.'))
            );
        }

        $room = strtolower(trim($this->stringParam($arguments, 'room')));

        if (! in_array($room, self::ROOMS, true)) {
            return $this->errors->validationFailed(
                sprintf('room "%s" is not allowed. Allowed: %s.', $room, implode(', ', self::ROOMS)),
                array('room' => array('Choose one of: ' . implode(', ', self::ROOMS) . '.'))
            );
        }

        $content = trim($this->stringParam($arguments, 'content'));

        if ('' === $content) {
            return $this->errors->validationFailed(
                'content is required.',
                array('content' => array('Provide the text to capture.'))
            );
        }

        $tier = strtolower(trim($this->stringParam($arguments, 'tier', 'core')));

        if (! in_array($tier, self::TIERS, true)) {
            return $this->errors->validationFailed(
                sprintf('tier "%s" is not allowed. Allowed: %s.', $tier, implode(', ', self::TIERS)),
                array('tier' => array('Choose one of: ' . implode(', ', self::TIERS) . '.'))
            );
        }

        $importance = $this->floatParam($arguments, 'importance', self::DEFAULT_IMPORTANCE);
        $importance = max(0.0, min(1.0, $importance));

        $wing = 'project/' . $projectKey;

        $tags = array_values(array_unique(array_merge(
            array('pm', 'decision'),
            $this->stringListParam($arguments, 'tags')
        )));

        $metadata = array(
            'source'        => 'pm_capture_decision',
            'context_type'  => 'pm_capture_decision',
            'sensitivity'   => 'internal',
            'consent_basis' => 'legitimate_interest',
            'verbatim'      => true,
        );

        foreach (array('recorded_at', 'valid_from', 'valid_until') as $key) {
            $value = trim($this->stringParam($arguments, $key));

            if ('' !== $value) {
                $metadata[ $key ] = $value;
            }
        }

        $subjectRefs = $this->stringListParam($arguments, 'subject_refs');

        if (array() !== $subjectRefs) {
            $metadata['subject_refs'] = $subjectRefs;
        }

        $attachments = array();

        foreach ($this->arrayParam($arguments, 'attachments') as $attachment) {
            if (is_array($attachment) && array() !== $attachment) {
                $attachments[] = $attachment;
            }
        }

        if (array() !== $attachments) {
            $metadata['attachments'] = $attachments;
        }

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'create',
                null,
                array(
                    'wing'        => $wing,
                    'room'        => $room,
                    'tier'        => $tier,
                    'importance'  => $importance,
                    'tags'        => $tags,
                    'metadata'    => array_keys($metadata),
                ),
                'Dry run: the decision would be stored in the project wing.'
            );
        }

        $record = array(
            'agent_id'   => $this->agentId($arguments, $context),
            'content'    => $content,
            'title'      => trim($this->stringParam($arguments, 'title')),
            'tags'       => $tags,
            'tier'       => $tier,
            'importance' => $importance,
            'wing'       => $wing,
            'room'       => $room,
            'ttl'        => self::TTL,
            'metadata'   => $metadata,
        );

        try {
            $result = $this->memory->store($record);
        } catch (\Throwable $e) {
            return $this->errors->create('store_failed', $e->getMessage());
        }

        if (empty($result['success'])) {
            return $this->errors->create('store_failed', (string) ( $result['error'] ?? 'The memory store refused the record.' ));
        }

        return $this->success(
            'Decision captured.',
            array(
                'memory_id'  => $result['memory_id'] ?? null,
                'wing'       => $wing,
                'room'       => $room,
                'tier'       => $tier,
                'importance' => $importance,
            )
        );
    }

    /**
     * The owning agent: context first, then the argument, then a stable
     * fallback so a capture never fails for want of an assistant id.
     *
     * @param ToolArgs    $arguments Tool arguments.
     * @param ToolContext $context   Execution context.
     */
    private function agentId(array $arguments, array $context): string
    {
        foreach (array($context['assistant_id'] ?? null, $context['agent_id'] ?? null, $arguments['agent_id'] ?? null) as $candidate) {
            if (is_scalar($candidate) && '' !== trim((string) $candidate)) {
                return trim((string) $candidate);
            }
        }

        return 'capture:pm_capture_decision';
    }
}
