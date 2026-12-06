<?php

/**
 * Read a Frappe Suite spreadsheet.
 *
 * A Sheet keeps its tab metadata in one JSON blob (`sheets_data`) that is
 * encoded, and its data in one `Sheet Cell` row per populated cell. The tool
 * therefore projects cells rather than parsing the blob: it reads a bounded
 * window ordered by tab and cell id, and derives the tab list from the names
 * it saw. `cell_id` is spreadsheet notation (A1, B7), so the order is
 * lexicographic, not row-major.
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

final class FrappeSuiteReadSheetTool extends FrappeTool
{
    private const MAX_CELLS = 1000;
    private const MAX_CELL_CHARS = 2000;

    /**
     * The Sheet projection (never the encoded blob or the HTML).
     *
     * @var list<string>
     */
    private const SHEET_FIELDS = array(
        'name',
        'node',
        'head_seq',
        'creation',
        'modified',
    );

    /**
     * The Sheet Cell projection.
     *
     * @var list<string>
     */
    private const CELL_FIELDS = array(
        'cell_id',
        'sheet_name',
        'raw_value',
        'modified',
    );

    public function getSlug(): string
    {
        return 'frappe_suite_read_sheet';
    }

    public function getName(): string
    {
        return 'Frappe Suite Read Sheet';
    }

    public function getDescription(): string
    {
        return 'Read a Frappe Suite spreadsheet. `sheet` is the Sheet name from a Drive '
            . 'document node. Returns the sheet header, the bounded cell list (cell id in A1 '
            . 'notation, tab name, raw value), the tab names seen, and the exact total cell '
            . 'count. `tab` restricts the read to one tab. Values are capped at 2,000 '
            . 'characters each and counted when cut. Scans are bounded, so `truncated` and '
            . '`tabs_seen` describe the window, not the whole sheet. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'sheet'      => array(
                    'type'        => 'string',
                    'description' => 'The Sheet name.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'tab'        => array(
                    'type'        => 'string',
                    'description' => 'Restrict to one tab (the Sheet Cell sheet_name).',
                    'maxLength'   => 120,
                ),
                'cell_limit' => array(
                    'type'        => 'integer',
                    'description' => 'Maximum cells to return. Default 200.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_CELLS,
                    'default'     => 200,
                ),
            ),
            'required'             => array( 'sheet' ),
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

        $sheet = $this->documentName($arguments['sheet'] ?? null);

        if ('' === $sheet) {
            return $this->errors->validationFailed(
                'A sheet name is required.',
                array( 'sheet' => array( 'Use the Sheet name from the Drive file search.' ) )
            );
        }

        $tab = isset($arguments['tab']) && is_scalar($arguments['tab'])
            ? trim((string) $arguments['tab'])
            : '';

        if (strlen($tab) > 120) {
            return $this->errors->validationFailed(
                'The tab name is too long.',
                array( 'tab' => array( 'Use at most 120 characters.' ) )
            );
        }

        $limit = $this->intArg($arguments, 'cell_limit', 200, 1, self::MAX_CELLS);
        $scan  = min($limit + 1, self::MAX_CELLS + 1);

        $filters = array( 'parent_sheet' => $sheet );

        if ('' !== $tab) {
            $filters['sheet_name'] = $tab;
        }

        try {
            $document = $this->client->getDocument('Sheet', $sheet, self::SHEET_FIELDS);

            $cells = $this->client->listDocuments(
                'Sheet Cell',
                self::CELL_FIELDS,
                $filters,
                'sheet_name asc, cell_id asc',
                $scan
            );

            $total = $this->client->countDocuments('Sheet Cell', $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows            = is_array($cells['documents'] ?? null) ? $cells['documents'] : array();
        $items           = array();
        $tabs            = array();
        $valuesTruncated = 0;

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $tabName = is_scalar($row['sheet_name'] ?? null) ? trim((string) $row['sheet_name']) : '';

            if ('' !== $tabName) {
                $tabs[ $tabName ] = true;
            }

            $value    = is_scalar($row['raw_value'] ?? null) ? (string) $row['raw_value'] : '';
            $wasShort = strlen($value) > self::MAX_CELL_CHARS;

            if ($wasShort) {
                $value = substr($value, 0, self::MAX_CELL_CHARS);
                ++$valuesTruncated;
            }

            $row['raw_value'] = $value;
            $row['truncated'] = $wasShort;

            $items[] = $this->redact($row);
        }

        ksort($tabs);

        $payload = array(
            'doctype'           => 'Sheet',
            'site'              => $this->site(),
            'sheet'             => $this->redact($document),
            'tab'               => '' === $tab ? null : $tab,
            'tabs_seen'         => array_keys($tabs),
            'cells'             => $items,
            'count'             => count($items),
            'total_cells'       => $total,
            'values_truncated'  => $valuesTruncated,
            'truncated'         => count($rows) >= $scan || ! empty($cells['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'Sheet %s has %d cell%s%s; returning %d%s.',
            $sheet,
            $total,
            1 === $total ? '' : 's',
            '' === $tab ? '' : ' in tab "' . $tab . '"',
            count($items),
            count($rows) >= $scan ? ' (truncated)' : ''
        );

        return $this->success($sentence, $payload);
    }
}
