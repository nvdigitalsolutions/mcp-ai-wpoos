<?php

/**
 * Read a Frappe Suite Writer document.
 *
 * A Writer Document is named by a hash and linked to a Drive Node. Its body is
 * not stored as text: collaborative documents keep a base64-encoded Yjs state in
 * `content`, and `html` holds the readable copy the server renders from that
 * state. A document whose copy has not been rendered yet has an empty `html`,
 * so the tool reports `body_ready: false` rather than returning the state blob
 * as if it were prose.
 *
 * The read is projected through `list_documents` with an explicit field list so
 * the encoded state never crosses the wire.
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

final class FrappeSuiteReadWriterDocTool extends FrappeTool
{
    private const MAX_CHARS     = 100000;
    private const DEFAULT_CHARS = 20000;

    /**
     * The Writer Document projection (never the encoded state or the comments).
     *
     * @var list<string>
     */
    private const FIELDS = array(
        'name',
        'node',
        'collab',
        'settings',
        'html',
    );

    public function getSlug(): string
    {
        return 'frappe_suite_read_writer_doc';
    }

    public function getName(): string
    {
        return 'Frappe Suite Read Writer Document';
    }

    public function getDescription(): string
    {
        return 'Read a Frappe Suite Writer document as readable HTML. `document` is the '
            . 'Writer Document name (the content_docname from a Drive file search) or the '
            . 'Drive node name. A collaborative body is stored as a base64 Yjs state in '
            . '`content`; this tool never returns that blob and projects the rendered `html` '
            . 'copy instead. When a collaborative copy has not been rendered yet, the result '
            . 'carries `body_ready: false` with a reason rather than junk. The body is capped '
            . 'at `max_chars` (default 20,000) and `truncated_content` reports a cut. '
            . 'Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'document'  => array(
                    'type'        => 'string',
                    'description' => 'The Writer Document name, or the Drive node name.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'max_chars' => array(
                    'type'        => 'integer',
                    'description' => 'Maximum readable-HTML characters to return. Default 20000.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_CHARS,
                    'default'     => self::DEFAULT_CHARS,
                ),
            ),
            'required'             => array( 'document' ),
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

        $requested = $this->documentName($arguments['document'] ?? null);

        if ('' === $requested) {
            return $this->errors->validationFailed(
                'A Writer document name is required.',
                array(
                    'document' => array(
                        'Use the Writer Document name (content_docname) or the Drive node name.',
                    ),
                )
            );
        }

        $maxChars = $this->intArg($arguments, 'max_chars', self::DEFAULT_CHARS, 1, self::MAX_CHARS);

        try {
            $document = $this->resolve($requested);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        if (null === $document) {
            return $this->errors->create(
                'frappe_not_found',
                sprintf('Writer document "%s" was not found by name or Drive node.', $requested),
                array( 'document' => $requested )
            );
        }

        $name   = is_scalar($document['name'] ?? null) ? trim((string) $document['name']) : $requested;
        $node   = is_scalar($document['node'] ?? null) ? trim((string) $document['node']) : '';
        $html   = is_string($document['html'] ?? null) ? $document['html'] : '';
        $collab = $this->isFlagSet($document['collab'] ?? false);
        $ready  = '' !== $html || ! $collab;
        $empty  = $ready && '' === $html;

        $length    = function_exists('mb_strlen') ? mb_strlen($html, 'UTF-8') : strlen($html);
        $truncated = $length > $maxChars;
        $body      = $html;

        if ($truncated) {
            $body = function_exists('mb_substr')
                ? mb_substr($html, 0, $maxChars, 'UTF-8')
                : substr($html, 0, $maxChars);
        }

        $returned = 0;

        if ($ready) {
            $returned = function_exists('mb_strlen') ? mb_strlen($body, 'UTF-8') : strlen($body);
        }

        $payload = array(
            'doctype'           => 'Writer Document',
            'site'              => $this->site(),
            'document'          => array(
                'name'           => '' === $name ? $requested : $name,
                'node'           => '' === $node ? null : $node,
                'collab'         => $collab,
                'settings_bytes' => $this->settingsBytes($document['settings'] ?? null),
            ),
            'body_format'       => 'html',
            'body_ready'        => $ready,
            'empty'             => $empty,
            'body'              => $ready ? $body : null,
            'body_chars'        => $length,
            'returned_chars'    => $returned,
            'truncated_content' => $truncated,
        );

        if (! $ready) {
            $payload['reason'] = 'collab_body_not_rendered';
        }

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $label = '' === $node ? $name : sprintf('%s (Drive node %s)', $name, $node);

        if (! $ready) {
            $sentence = sprintf(
                'Writer document %s is a collaborative document whose readable HTML has not '
                . 'been rendered yet; the body is not returned.',
                $label
            );
        } elseif ($empty) {
            $sentence = sprintf('Writer document %s is empty.', $label);
        } else {
            $sentence = sprintf(
                'Writer document %s has %s character%s of readable HTML; returning %s%s.',
                $label,
                number_format($length),
                1 === $length ? '' : 's',
                $truncated ? 'the first ' . number_format($maxChars) : 'all of it',
                $truncated ? ' (truncated)' : ''
            );
        }

        return $this->success($sentence, $payload);
    }

    /**
     * Resolve a document by its own name, then by its Drive node.
     *
     * A Writer Document is named by a hash, so a caller usually reaches it
     * through the Drive node that the file search returns.
     *
     * @return array<string, mixed>|null
     */
    private function resolve(string $document): ?array
    {
        foreach (array( 'name', 'node' ) as $field) {
            $result = $this->client->listDocuments(
                'Writer Document',
                self::FIELDS,
                array( $field => $document ),
                '',
                1
            );

            $row = $result['documents'][0] ?? null;

            if (is_array($row)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The size of the settings JSON, without returning its contents.
     */
    private function settingsBytes(mixed $settings): int
    {
        if (is_string($settings)) {
            return strlen($settings);
        }

        if (is_array($settings)) {
            $encoded = json_encode($settings);

            return false === $encoded ? 0 : strlen($encoded);
        }

        return 0;
    }

    /**
     * Whether a Check field is set, whichever shape the transport returns.
     */
    private function isFlagSet(mixed $value): bool
    {
        return $this->boolArg(array( 'flag' => $value ), 'flag');
    }
}
