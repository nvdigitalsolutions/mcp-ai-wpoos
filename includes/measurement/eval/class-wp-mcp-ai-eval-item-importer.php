<?php
/**
 * Eval Item Importer
 *
 * Turns LangSmith examples and JSONL records into stored eval items. One
 * ingest path handles mapping, PII scrubbing, contract validation, and
 * content-addressed deduplication, so a LangSmith import and a file import
 * cannot disagree about what an item is.
 *
 * Mapping rules:
 *
 * - LangSmith `inputs`/`outputs` map to `input`/`expected_output`; an example
 *   without a non-empty output is refused, because an eval case without a
 *   correct answer cannot be scored.
 * - LangSmith provenance records the example id, the source trace/run id, the
 *   example creation time, and the `as_of` timestamp the page was read at.
 * - A JSONL record may use the canonical field names (`input`,
 *   `expected_output`) or the LangSmith names (`inputs`, `outputs`).
 * - Item ids are stable: LangSmith derives from the example id, JSONL from a
 *   supplied valid id or from the payload hash.
 *
 * PII handling: every string in the input, expected output, metadata, and
 * provenance is scrubbed. An item whose scrub status is `refused` is not
 * stored. In strict mode, any redaction refuses the item rather than storing a
 * redacted case that no longer matches the source.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Domain\Service\Eval\EvalItemValidator;
use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;

/**
 * Imports LangSmith examples and JSONL records into a dataset.
 */
class WP_MCP_AI_Eval_Item_Importer {

	const DEFAULT_SPLIT   = 'train';
	const DEFAULT_FLOW    = 'unassigned';
	const MAX_LINE_LENGTH = 1048576;

	/**
	 * Allowed provenance sources, kept in step with `EvalItemValidator`.
	 *
	 * @var list<string>
	 */
	private static $sources = array(
		'langsmith',
		'otel',
		'chat',
		'annotation',
		'failure_replay',
		'synthetic',
	);

	/**
	 * PII scrubber.
	 *
	 * @var WP_MCP_AI_Eval_PII_Scrubber
	 */
	private $scrubber;

	/**
	 * Build an importer.
	 *
	 * @param WP_MCP_AI_Eval_PII_Scrubber|null $scrubber Optional scrubber.
	 */
	public function __construct( $scrubber = null ) {
		$this->scrubber = $scrubber instanceof WP_MCP_AI_Eval_PII_Scrubber
			? $scrubber
			: new WP_MCP_AI_Eval_PII_Scrubber();
	}

	/**
	 * Import a page of LangSmith examples.
	 *
	 * @param array<int,array<string,mixed>> $examples   Examples from the API.
	 * @param int                            $dataset_id Target dataset id.
	 * @param array<string,mixed>            $options    `split`, `flow`, `strict`, `as_of`, `now`.
	 * @return array<string,mixed> Import report.
	 */
	public function import_langsmith( array $examples, $dataset_id, array $options = array() ) {
		$report = $this->new_report();

		foreach ( $examples as $example ) {
			$source_id = is_array( $example ) && isset( $example['id'] ) ? (string) $example['id'] : '';
			$record    = $this->langsmith_record( $example, $options );

			if ( isset( $record['error'] ) ) {
				$this->add_error( $report, $source_id, $record['error'] );
				continue;
			}

			$result = $this->ingest_record( $record, $dataset_id, $source_id, $options );
			$this->apply_result( $report, $result );
		}

		return $report;
	}

	/**
	 * Import a JSONL file.
	 *
	 * @param string              $path       File path.
	 * @param int                 $dataset_id Target dataset id.
	 * @param array<string,mixed> $options    `split`, `flow`, `strict`, `source`, `now`.
	 * @return array<string,mixed> Import report, with a `lines` count.
	 *
	 * @throws \InvalidArgumentException When the file is not readable.
	 * @throws \RuntimeException         When the file cannot be opened.
	 */
	public function import_jsonl( $path, $dataset_id, array $options = array() ) {
		$path = (string) $path;

		if ( '' === $path || ! is_readable( $path ) ) {
			throw new \InvalidArgumentException( 'The JSONL file is not readable.' );
		}

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading a local import file; WP_Filesystem is not available in every CLI context.

		if ( false === $handle ) {
			throw new \RuntimeException( 'Could not open the JSONL file.' );
		}

		$report  = $this->new_report();
		$line_no = 0;
		$first   = true;

		while ( true ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found -- Explicit read loop.
			$line = fgets( $handle, self::MAX_LINE_LENGTH + 2 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fgets -- Streaming a local import file.

			if ( false === $line ) {
				break;
			}

			++$line_no;
			++$report['lines'];

			$has_newline = "\n" === substr( $line, -1 );

			if ( ! $has_newline && ! feof( $handle ) ) {
				// Drain the rest of an overlong line so the next read starts cleanly.
				while ( true ) {
					$chunk = fgets( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fgets -- Draining an overlong import line.

					if ( false === $chunk || "\n" === substr( $chunk, -1 ) ) {
						break;
					}
				}

				$this->add_error( $report, 'line-' . $line_no, 'Line exceeds the 1 MiB import limit.' );
				continue;
			}

			if ( $first ) {
				$line  = $this->strip_bom( $line );
				$first = false;
			}

			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$data = json_decode( $line, true );

			if ( ! is_array( $data ) ) {
				$this->add_error( $report, 'line-' . $line_no, 'Invalid JSON on line ' . $line_no . '.' );
				continue;
			}

			$record = $this->jsonl_record( $data, $options, $line_no );

			if ( isset( $record['error'] ) ) {
				$this->add_error( $report, 'line-' . $line_no, $record['error'] );
				continue;
			}

			$result = $this->ingest_record( $record, $dataset_id, 'line-' . $line_no, $options );
			$this->apply_result( $report, $result );
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the stream opened above.

		return $report;
	}

	/**
	 * Map a LangSmith example to the shared record shape.
	 *
	 * @param mixed               $example Example.
	 * @param array<string,mixed> $options Options.
	 * @return array<string,mixed> Record, or `array( 'error' => string )`.
	 */
	private function langsmith_record( $example, array $options ) {
		if ( ! is_array( $example ) ) {
			return array( 'error' => 'Example is not an object.' );
		}

		$source_id = isset( $example['id'] ) ? (string) $example['id'] : '';

		if ( '' === $source_id ) {
			return array( 'error' => 'Example has no id.' );
		}

		$input = $example['inputs'] ?? null;

		if ( ! is_array( $input ) || array() === $input ) {
			return array( 'error' => 'Example has no non-empty inputs.' );
		}

		$expected = $example['outputs'] ?? null;

		if ( ! is_array( $expected ) || array() === $expected ) {
			return array( 'error' => 'Example has no non-empty outputs.' );
		}

		$metadata = isset( $example['metadata'] ) && is_array( $example['metadata'] ) ? $example['metadata'] : array();
		$flow     = isset( $options['flow'] ) && '' !== (string) $options['flow']
			? (string) $options['flow']
			: ( isset( $metadata['flow'] ) && is_string( $metadata['flow'] ) ? $metadata['flow'] : self::DEFAULT_FLOW );

		$metadata['flow']      = $flow;
		$metadata['langsmith'] = array(
			'dataset_id' => isset( $example['dataset_id'] ) ? (string) $example['dataset_id'] : '',
			'example_id' => $source_id,
			'name'       => isset( $example['name'] ) ? (string) $example['name'] : '',
			'as_of'      => isset( $options['as_of'] ) ? (string) $options['as_of'] : '',
		);

		$provenance = array(
			'source'       => 'langsmith',
			'source_id'    => $source_id,
			'created_at'   => isset( $example['created_at'] ) ? (string) $example['created_at'] : $this->now( $options ),
			'pii_scrubbed' => false,
		);

		$trace_id = '';

		if ( isset( $example['source_trace_id'] ) && '' !== (string) $example['source_trace_id'] ) {
			$trace_id = (string) $example['source_trace_id'];
		} elseif ( isset( $example['source_run_id'] ) && '' !== (string) $example['source_run_id'] ) {
			$trace_id = (string) $example['source_run_id'];
		}

		if ( '' !== $trace_id ) {
			$provenance['source_trace_id'] = $trace_id;
		}

		return array(
			'id'             => $this->derive_id( 'ls-', $source_id ),
			'input'          => $input,
			'expected'       => $expected,
			'metadata'       => $metadata,
			'provenance'     => $provenance,
			'split'          => $this->split( $options, $metadata ),
			'rubric_version' => null,
		);
	}

	/**
	 * Map a JSONL record to the shared record shape.
	 *
	 * @param array<string,mixed> $data    Decoded record.
	 * @param array<string,mixed> $options Options.
	 * @param int                 $line_no Line number.
	 * @return array<string,mixed> Record, or `array( 'error' => string )`.
	 */
	private function jsonl_record( array $data, array $options, $line_no ) {
		$input    = $data['input'] ?? ( $data['inputs'] ?? null );
		$expected = $data['expected_output'] ?? ( $data['outputs'] ?? ( $data['expected'] ?? null ) );

		if ( ! is_array( $input ) || array() === $input ) {
			return array( 'error' => 'Record has no non-empty input.' );
		}

		if ( ! is_array( $expected ) || array() === $expected ) {
			return array( 'error' => 'Record has no non-empty expected output.' );
		}

		$metadata = isset( $data['metadata'] ) && is_array( $data['metadata'] ) ? $data['metadata'] : array();
		$flow     = isset( $options['flow'] ) && '' !== (string) $options['flow']
			? (string) $options['flow']
			: ( isset( $metadata['flow'] ) && is_string( $metadata['flow'] ) ? $metadata['flow'] : self::DEFAULT_FLOW );

		$metadata['flow'] = $flow;

		$source = isset( $data['provenance']['source'] )
			? (string) $data['provenance']['source']
			: ( isset( $options['source'] ) ? (string) $options['source'] : 'annotation' );

		if ( ! in_array( $source, self::$sources, true ) ) {
			return array( 'error' => 'Unknown provenance source "' . $source . '".' );
		}

		$provenance = array(
			'source'       => $source,
			'source_id'    => isset( $data['provenance']['source_id'] )
				? (string) $data['provenance']['source_id']
				: 'line-' . $line_no,
			'created_at'   => isset( $data['provenance']['created_at'] )
				? (string) $data['provenance']['created_at']
				: $this->now( $options ),
			'pii_scrubbed' => false,
		);

		if ( isset( $data['provenance']['source_trace_id'] ) && '' !== (string) $data['provenance']['source_trace_id'] ) {
			$provenance['source_trace_id'] = (string) $data['provenance']['source_trace_id'];
		}

		$id = isset( $data['id'] ) && is_string( $data['id'] ) && $this->is_valid_item_id( $data['id'] )
			? $data['id']
			: $this->derive_id( 'item-', $this->payload_hash( $input, $expected ) );

		return array(
			'id'             => $id,
			'input'          => $input,
			'expected'       => $expected,
			'metadata'       => $metadata,
			'provenance'     => $provenance,
			'split'          => $this->split( $options, $metadata ),
			'rubric_version' => isset( $data['rubric_version'] ) && is_string( $data['rubric_version'] )
				? $data['rubric_version']
				: null,
		);
	}

	/**
	 * Scrub, validate, deduplicate, and store one record.
	 *
	 * @param array<string,mixed> $record     Record.
	 * @param int                 $dataset_id Dataset id.
	 * @param string              $source_id  Source identifier for reports.
	 * @param array<string,mixed> $options    Options.
	 * @return array<string,mixed> Result.
	 */
	private function ingest_record( array $record, $dataset_id, $source_id, array $options ) {
		$scrubbed = array(
			'input'      => $this->scrubber->scrub( $record['input'] ),
			'expected'   => $this->scrubber->scrub( $record['expected'] ),
			'metadata'   => $this->scrubber->scrub( $record['metadata'] ),
			'provenance' => $this->scrubber->scrub( $record['provenance'] ),
		);

		$strict     = ! empty( $options['strict'] );
		$refused    = false;
		$statuses   = array();
		$categories = array();
		$redactions = 0;

		foreach ( $scrubbed as $part ) {
			$statuses[]  = $part['status'];
			$redactions += (int) $part['redactions'];

			foreach ( (array) $part['categories'] as $category => $count ) {
				$categories[ $category ] = isset( $categories[ $category ] )
					? $categories[ $category ] + (int) $count
					: (int) $count;
			}
		}

		if ( in_array( WP_MCP_AI_Eval_PII_Scrubber::STATUS_REFUSED, $statuses, true ) ) {
			$refused = true;
		}

		if ( $strict && in_array( WP_MCP_AI_Eval_PII_Scrubber::STATUS_SCRUBBED, $statuses, true ) ) {
			$refused = true;
		}

		if ( $refused ) {
			return array(
				'status'     => 'refused',
				'hash'       => null,
				'message'    => 'PII refused (categories: ' . $this->format_categories( $categories ) . ').',
				'redactions' => $redactions,
				'categories' => $categories,
				'source_id'  => $source_id,
			);
		}

		$provenance                 = $scrubbed['provenance']['value'];
		$provenance['pii_scrubbed'] = true;

		try {
			$item = EvalItemValidator::fromArray(
				array(
					'id'              => $record['id'],
					'input'           => $scrubbed['input']['value'],
					'expected_output' => $scrubbed['expected']['value'],
					'split'           => $record['split'],
					'provenance'      => $provenance,
					'metadata'        => $scrubbed['metadata']['value'],
					'rubric_version'  => $record['rubric_version'],
				)
			);
		} catch ( \Throwable $exception ) {
			return array(
				'status'     => 'error',
				'hash'       => null,
				'message'    => 'Item failed validation: ' . $exception->getMessage(),
				'redactions' => $redactions,
				'categories' => $categories,
				'source_id'  => $source_id,
			);
		}

		$hash = $item->contentHash();

		if ( null !== WP_MCP_AI_Eval_Dataset_Repository::get_item( $dataset_id, $hash ) ) {
			return array(
				'status'     => 'duplicate',
				'hash'       => $hash,
				'message'    => null,
				'redactions' => $redactions,
				'categories' => $categories,
				'source_id'  => $source_id,
			);
		}

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset_id, $item );

		return array(
			'status'     => 'imported',
			'hash'       => $hash,
			'message'    => null,
			'redactions' => $redactions,
			'categories' => $categories,
			'source_id'  => $source_id,
		);
	}

	/**
	 * Resolve the split for a record.
	 *
	 * @param array<string,mixed> $options  Options.
	 * @param array<string,mixed> $metadata Record metadata.
	 * @return string
	 */
	private function split( array $options, array $metadata ) {
		$split = isset( $options['split'] ) ? (string) $options['split'] : '';

		if ( '' === $split && isset( $metadata['split'] ) ) {
			$split = (string) $metadata['split'];
		}

		if ( ! in_array( $split, array( EvalItem::SPLIT_TRAIN, EvalItem::SPLIT_DEV, EvalItem::SPLIT_HOLDOUT ), true ) ) {
			return self::DEFAULT_SPLIT;
		}

		return $split;
	}

	/**
	 * Derive a stable item id.
	 *
	 * @param string $prefix Prefix (`ls-` or `item-`).
	 * @param string $seed   Stable seed.
	 * @return string
	 */
	private function derive_id( $prefix, $seed ) {
		return $prefix . substr( hash( 'sha256', (string) $seed ), 0, 16 );
	}

	/**
	 * Whether a string matches the eval item id contract.
	 *
	 * @param string $id Candidate.
	 * @return bool
	 */
	private function is_valid_item_id( $id ) {
		return 1 === preg_match( '/^[a-z0-9][a-z0-9-]{2,63}$/', $id );
	}

	/**
	 * Hash an input/output pair for id derivation.
	 *
	 * @param array<mixed> $input    Input.
	 * @param array<mixed> $expected Expected output.
	 * @return string
	 */
	private function payload_hash( array $input, array $expected ) {
		return (string) wp_json_encode( array( $input, $expected ) );
	}

	/**
	 * Current time for provenance defaults.
	 *
	 * @param array<string,mixed> $options Options.
	 * @return string
	 */
	private function now( array $options ) {
		return isset( $options['now'] ) && '' !== (string) $options['now']
			? (string) $options['now']
			: gmdate( 'c' );
	}

	/**
	 * Format category counts for a message.
	 *
	 * @param array<string,int> $categories Categories.
	 * @return string
	 */
	private function format_categories( array $categories ) {
		if ( array() === $categories ) {
			return 'none';
		}

		$parts = array();

		foreach ( $categories as $category => $count ) {
			$parts[] = $category . ':' . (int) $count;
		}

		return implode( ', ', $parts );
	}

	/**
	 * Empty report.
	 *
	 * @return array<string,mixed>
	 */
	private function new_report() {
		return array(
			'imported'    => 0,
			'duplicates'  => 0,
			'refused'     => 0,
			'errors'      => array(),
			'redactions'  => 0,
			'categories'  => array(),
			'item_hashes' => array(),
			'lines'       => 0,
		);
	}

	/**
	 * Fold one result into the report.
	 *
	 * @param array<string,mixed> $report Report.
	 * @param array<string,mixed> $result Result.
	 * @return void
	 */
	private function apply_result( array &$report, array $result ) {
		$report['redactions'] += (int) $result['redactions'];

		foreach ( (array) $result['categories'] as $category => $count ) {
			$report['categories'][ $category ] = isset( $report['categories'][ $category ] )
				? $report['categories'][ $category ] + (int) $count
				: (int) $count;
		}

		if ( 'imported' === $result['status'] ) {
			++$report['imported'];
		} elseif ( 'duplicate' === $result['status'] ) {
			++$report['duplicates'];
		} elseif ( 'refused' === $result['status'] ) {
			++$report['refused'];
		}

		if ( 'error' === $result['status'] || 'refused' === $result['status'] ) {
			$this->add_error( $report, (string) $result['source_id'], (string) $result['message'] );
		}

		if ( null !== $result['hash'] ) {
			$report['item_hashes'][] = $result['hash'];
		}
	}

	/**
	 * Append an error entry.
	 *
	 * @param array<string,mixed> $report    Report.
	 * @param string              $source_id Source id.
	 * @param string              $message   Message.
	 * @return void
	 */
	private function add_error( array &$report, $source_id, $message ) {
		$report['errors'][] = array(
			'source_id' => (string) $source_id,
			'message'   => (string) $message,
		);
	}

	/**
	 * Strip a UTF-8 BOM from the first line.
	 *
	 * @param string $line First line.
	 * @return string
	 */
	private function strip_bom( $line ) {
		$bom = "\xEF\xBB\xBF";

		return 0 === strncmp( $line, $bom, 3 ) ? substr( $line, 3 ) : $line;
	}
}
