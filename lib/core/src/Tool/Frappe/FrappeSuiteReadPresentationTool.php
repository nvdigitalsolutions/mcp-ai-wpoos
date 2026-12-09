<?php

/**
 * Read a Frappe Suite Slides presentation.
 *
 * A `Slide` is a child table without DocPerms, so it cannot be listed on its
 * own: Frappe resolves child-table permission through the parent and refuses a
 * bare list query. The deck document is therefore read once through
 * `get_document`, and the projection keeps only the slide metadata a reader
 * wants.
 *
 * Three fields are deliberately dropped before the payload is built:
 *
 *  - `content` is the deck's collaborative Yjs state, not text;
 *  - each slide's `elements` is the full layout JSON;
 *  - each slide's `thumbnail` is a (possibly data-URL) image blob.
 *
 * A converted deck hides its rows in `apply_fieldlevel_read_permissions`, so an
 * empty slide list is reported as `slides_available: false` rather than as an
 * error.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

final class FrappeSuiteReadPresentationTool extends FrappeTool
{
    private const MAX_SLIDES     = 200;
    private const DEFAULT_SLIDES = 50;

    /**
     * The Presentation fields kept in the header; name, node and the flags are added explicitly.
     *
     * @var list<string>
     */
    private const HEADER_FIELDS = array(
        'slug',
        'theme',
        'owner',
        'modified',
    );

    /**
     * The Slide fields kept per row; idx and the flag are normalised explicitly, and
     * `elements` and `thumbnail` are never kept.
     *
     * @var list<string>
     */
    private const SLIDE_FIELDS = array(
        'name',
        'background',
        'transition',
        'transition_duration',
        'advance_after',
    );

    /**
     * The Drive Node fields that carry a deck's title and lifecycle.
     *
     * @var list<string>
     */
    private const NODE_FIELDS = array(
        'name',
        'title',
        'state',
        'modified',
    );

    public function getSlug(): string
    {
        return 'frappe_suite_read_presentation';
    }

    public function getName(): string
    {
        return 'Frappe Suite Read Presentation';
    }

    public function getDescription(): string
    {
        return 'Read a Frappe Suite Slides presentation. `presentation` is the Presentation name '
            . '(a hash) or its Drive node name. Returns the deck header (title and lifecycle from '
            . 'the Drive node, theme, template/composite flags), the ordered slide metadata (index, '
            . 'background, transition, advance-after) and the exact slide total. The collaborative '
            . 'Yjs state (`content`), each slide\'s `elements` layout JSON and its `thumbnail` image '
            . 'are never returned. A converted deck hides its rows, so an empty list is reported as '
            . '`slides_available: false`, not an error. `slide_limit` caps the rows returned and '
            . '`truncated` reports a cut. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'presentation' => array(
                    'type'        => 'string',
                    'description' => 'The Presentation name, or the Drive node name.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'slide_limit'  => array(
                    'type'        => 'integer',
                    'description' => 'Maximum slide rows to return. Default 50.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_SLIDES,
                    'default'     => self::DEFAULT_SLIDES,
                ),
            ),
            'required'             => array( 'presentation' ),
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

        $requested = $this->documentName($arguments['presentation'] ?? null);

        if ('' === $requested) {
            return $this->errors->validationFailed(
                'A presentation name is required.',
                array(
                    'presentation' => array(
                        'Use the Presentation name or the Drive node name.',
                    ),
                )
            );
        }

        $limit = $this->intArg($arguments, 'slide_limit', self::DEFAULT_SLIDES, 1, self::MAX_SLIDES);

        try {
            $name = $this->resolve($requested);

            if (null === $name) {
                return $this->errors->create(
                    'frappe_not_found',
                    sprintf('Presentation "%s" was not found by name or Drive node.', $requested),
                    array( 'presentation' => $requested )
                );
            }

            $document = $this->client->getDocument('Presentation', $name);
            $node     = is_scalar($document['node'] ?? null) ? trim((string) $document['node']) : '';
            $nodeRow  = $this->driveNode($node);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        if (array() === $document) {
            return $this->errors->create(
                'frappe_not_found',
                sprintf('Presentation %s was not found.', $name),
                array( 'presentation' => $name )
            );
        }

        $header = $this->header($document, $name, $node);
        $rows   = is_array($document['slides'] ?? null) ? $document['slides'] : array();

        usort(
            $rows,
            static function (mixed $left, mixed $right): int {
                $a = is_array($left) && isset($left['idx']) && is_numeric($left['idx']) ? (int) $left['idx'] : 0;
                $b = is_array($right) && isset($right['idx']) && is_numeric($right['idx']) ? (int) $right['idx'] : 0;

                return $a <=> $b;
            }
        );

        $total = 0;
        $items = array();

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            ++$total;

            if (count($items) >= $limit) {
                continue;
            }

            $items[] = $this->slide($row);
        }

        $references = is_array($document['reference_presentations'] ?? null)
            ? count($document['reference_presentations'])
            : 0;

        $payload = array(
            'doctype'           => 'Presentation',
            'site'              => $this->site(),
            'presentation'      => $header,
            'drive_node'        => null === $nodeRow ? null : $this->redact($nodeRow),
            'slides'            => $items,
            'slide_total'       => $total,
            'count'             => count($items),
            'slides_available'  => $total > 0,
            'truncated'         => $total > count($items),
            'reference_count'   => $references,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $title = is_array($nodeRow) && is_scalar($nodeRow['title'] ?? null)
            ? trim((string) $nodeRow['title'])
            : '';

        if (0 === $total) {
            $sentence = sprintf(
                'Presentation %s has no readable Slide rows; the deck is empty or converted, in '
                . 'which case its rows are hidden.',
                '' === $title ? $name : $title . ' (' . $name . ')'
            );
        } else {
            $sentence = sprintf(
                'Presentation %s has %d slide%s; returning %d%s.',
                '' === $title ? $name : $title . ' (' . $name . ')',
                $total,
                1 === $total ? '' : 's',
                count($items),
                $total > count($items) ? ' (truncated)' : ''
            );
        }

        return $this->success($sentence, $payload);
    }

    /**
     * Resolve a Presentation by its own name, then by its Drive node.
     */
    private function resolve(string $presentation): ?string
    {
        foreach (array( 'name', 'node' ) as $field) {
            $result = $this->client->listDocuments(
                'Presentation',
                array( 'name' ),
                array( $field => $presentation ),
                '',
                1
            );

            $row = $result['documents'][0] ?? null;

            if (is_array($row) && is_scalar($row['name'] ?? null)) {
                $name = trim((string) $row['name']);

                if ('' !== $name) {
                    return $name;
                }
            }
        }

        return null;
    }

    /**
     * The Drive node header, or null when the deck has no node or it is unreadable.
     *
     * @return array<string, mixed>|null
     */
    private function driveNode(string $node): ?array
    {
        if ('' === $node) {
            return null;
        }

        $result = $this->client->listDocuments(
            'Drive Node',
            self::NODE_FIELDS,
            array( 'name' => $node ),
            '',
            1
        );

        $row = $result['documents'][0] ?? null;

        if (! is_array($row)) {
            return null;
        }

        $node = array();

        foreach (self::NODE_FIELDS as $field) {
            $node[ $field ] = is_scalar($row[ $field ] ?? null) ? (string) $row[ $field ] : null;
        }

        return $node;
    }

    /**
     * The allowlisted deck header.
     *
     * @param array<string, mixed> $document The Presentation document.
     * @return array<string, mixed>
     */
    private function header(array $document, string $name, string $node): array
    {
        $header = array(
            'name'         => $name,
            'node'         => '' === $node ? null : $node,
            'is_template'  => false,
            'is_composite' => false,
        );

        foreach (self::HEADER_FIELDS as $field) {
            $header[ $field ] = is_scalar($document[ $field ] ?? null)
                ? (string) $document[ $field ]
                : null;
        }

        $header['is_template']  = $this->isFlagSet($document['is_template'] ?? false);
        $header['is_composite'] = $this->isFlagSet($document['is_composite'] ?? false);

        return $header;
    }

    /**
     * One slide's allowlisted metadata.
     *
     * @param array<string, mixed> $row One Slide child row.
     * @return array<string, mixed>
     */
    private function slide(array $row): array
    {
        $slide = array(
            'idx'                     => isset($row['idx']) && is_numeric($row['idx']) ? (int) $row['idx'] : 0,
            'fade_unmatched_elements' => $this->isFlagSet($row['fade_unmatched_elements'] ?? false),
        );

        foreach (self::SLIDE_FIELDS as $field) {
            $slide[ $field ] = is_scalar($row[ $field ] ?? null) ? (string) $row[ $field ] : null;
        }

        return $slide;
    }

    /**
     * Whether a Check field is set, whichever shape the transport returns.
     */
    private function isFlagSet(mixed $value): bool
    {
        return $this->boolArg(array( 'flag' => $value ), 'flag');
    }
}
