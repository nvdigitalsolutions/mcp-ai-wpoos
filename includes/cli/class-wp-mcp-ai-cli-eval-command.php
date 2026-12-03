<?php
/**
 * WP-CLI eval dataset commands.
 *
 * Provides the E2-3 intake surface: import a LangSmith dataset or a JSONL file
 * into a dataset, then version the stored items.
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

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core eval value objects expose PSR-4 camelCase properties.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI output is plain text.

require_once __DIR__ . '/class-wp-mcp-ai-cli-base-command.php';

if ( ! class_exists( 'WP_MCP_AI_CLI_Eval_Command' ) ) {
	/**
	 * Eval dataset CLI.
	 */
	class WP_MCP_AI_CLI_Eval_Command extends WP_MCP_AI_CLI_Base_Command {

		/**
		 * Import a LangSmith dataset into an eval dataset.
		 *
		 * ## OPTIONS
		 *
		 * --target=<dataset_key>
		 * : Target eval dataset key.
		 *
		 * [--dataset=<name-or-id>]
		 * : LangSmith dataset name or UUID. Defaults to the target key.
		 *
		 * [--as-of=<iso8601>]
		 * : Read the dataset as it existed at this time.
		 *
		 * [--splits=<csv>]
		 * : Comma-separated LangSmith split filters.
		 *
		 * [--split=<split>]
		 * : Eval split to assign. Default: train.
		 *
		 * [--flow=<flow>]
		 * : Metadata flow used for stratification. Default: unassigned.
		 *
		 * [--strict]
		 * : Refuse any item that required a redaction.
		 *
		 * [--page-size=<n>]
		 * : Examples per request (1-100). Default: 100.
		 *
		 * [--max-pages=<n>]
		 * : Safety cap on pages. Default: 100.
		 *
		 * [--api-key=<key>]
		 * : LangSmith API key. Prefer LANGSMITH_API_KEY.
		 *
		 * [--base-url=<url>]
		 * : Override the LangSmith API base URL.
		 *
		 * ## EXAMPLES
		 *
		 *     wp mcp-ai eval import-langsmith --target=support-agent/golden --dataset=support-agent/golden
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @when after_wp_load
		 */
		public function import_langsmith( $args, $assoc_args ) {
			unset( $args );
			$this->require_capability( 'manage_options' );

			$target = isset( $assoc_args['target'] ) ? (string) $assoc_args['target'] : '';

			if ( '' === $target ) {
				WP_CLI::error( 'Provide --target=<dataset_key>.' );
			}

			$dataset_ref = isset( $assoc_args['dataset'] ) && '' !== (string) $assoc_args['dataset']
				? (string) $assoc_args['dataset']
				: $target;

			$client = new WP_MCP_AI_Eval_LangSmith_Client(
				$this->api_key( $assoc_args ),
				isset( $assoc_args['base-url'] ) ? (string) $assoc_args['base-url'] : ''
			);

			try {
				$dataset_uuid = $this->resolve_langsmith_dataset( $client, $dataset_ref );
				$target_id    = WP_MCP_AI_Eval_Dataset_Repository::ensure_dataset( $target );
			} catch ( \Throwable $exception ) {
				WP_CLI::error( $exception->getMessage() );
				return;
			}

			$page_size = isset( $assoc_args['page-size'] ) ? max( 1, min( 100, (int) $assoc_args['page-size'] ) ) : 100;
			$max_pages = isset( $assoc_args['max-pages'] ) ? max( 1, (int) $assoc_args['max-pages'] ) : 100;
			$splits    = isset( $assoc_args['splits'] ) && '' !== (string) $assoc_args['splits']
				? array_map( 'trim', explode( ',', (string) $assoc_args['splits'] ) )
				: array();

			$options = array(
				'split'  => isset( $assoc_args['split'] ) ? (string) $assoc_args['split'] : 'train',
				'flow'   => isset( $assoc_args['flow'] ) ? (string) $assoc_args['flow'] : '',
				'strict' => isset( $assoc_args['strict'] ),
				'as_of'  => isset( $assoc_args['as-of'] ) ? (string) $assoc_args['as-of'] : '',
			);

			$importer = new WP_MCP_AI_Eval_Item_Importer();
			$totals   = $this->empty_totals();
			$offset   = 0;
			$pages    = 0;

			do {
				try {
					$examples = $client->examples(
						$dataset_uuid,
						$options['as_of'],
						$splits,
						$page_size,
						$offset
					);
				} catch ( \Throwable $exception ) {
					WP_CLI::error( $exception->getMessage() );
					return;
				}

				if ( array() === $examples ) {
					break;
				}

				$report = $importer->import_langsmith( $examples, $target_id, $options );
				$this->merge_totals( $totals, $report );

				$fetched = count( $examples );
				$offset += $fetched;
				++$pages;
			} while ( $fetched === $page_size && $pages < $max_pages );

			WP_CLI::log( sprintf( 'LangSmith dataset: %s', $dataset_uuid ) );
			WP_CLI::log( sprintf( 'Target dataset: %s (id %d)', $target, $target_id ) );
			$this->print_totals( $totals );

			WP_CLI::success( 'LangSmith import finished.' );
		}

		/**
		 * Import a JSONL file into an eval dataset.
		 *
		 * Each line is one JSON object. The canonical fields are `input` and
		 * `expected_output`; `inputs` and `outputs` are accepted too.
		 *
		 * ## OPTIONS
		 *
		 * --file=<path>
		 * : JSONL file path.
		 *
		 * --target=<dataset_key>
		 * : Target eval dataset key.
		 *
		 * [--split=<split>]
		 * : Eval split to assign. Default: train.
		 *
		 * [--flow=<flow>]
		 * : Metadata flow. Default: unassigned.
		 *
		 * [--source=<source>]
		 * : Default provenance source. Default: annotation.
		 *
		 * [--strict]
		 * : Refuse any item that required a redaction.
		 *
		 * ## EXAMPLES
		 *
		 *     wp mcp-ai eval import-jsonl --target=support-agent/golden --file=./golden.jsonl
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @when after_wp_load
		 */
		public function import_jsonl( $args, $assoc_args ) {
			unset( $args );
			$this->require_capability( 'manage_options' );

			$file   = isset( $assoc_args['file'] ) ? (string) $assoc_args['file'] : '';
			$target = isset( $assoc_args['target'] ) ? (string) $assoc_args['target'] : '';

			if ( '' === $file || '' === $target ) {
				WP_CLI::error( 'Provide --file=<path> and --target=<dataset_key>.' );
			}

			try {
				$target_id = WP_MCP_AI_Eval_Dataset_Repository::ensure_dataset( $target );
				$report    = ( new WP_MCP_AI_Eval_Item_Importer() )->import_jsonl(
					$file,
					$target_id,
					array(
						'split'  => isset( $assoc_args['split'] ) ? (string) $assoc_args['split'] : 'train',
						'flow'   => isset( $assoc_args['flow'] ) ? (string) $assoc_args['flow'] : '',
						'source' => isset( $assoc_args['source'] ) ? (string) $assoc_args['source'] : 'annotation',
						'strict' => isset( $assoc_args['strict'] ),
					)
				);
			} catch ( \Throwable $exception ) {
				WP_CLI::error( $exception->getMessage() );
				return;
			}

			$totals = $this->empty_totals();
			$this->merge_totals( $totals, $report );

			WP_CLI::log( sprintf( 'Target dataset: %s (id %d)', $target, $target_id ) );
			WP_CLI::log( sprintf( 'Lines read: %d', (int) $report['lines'] ) );
			$this->print_totals( $totals );

			WP_CLI::success( 'JSONL import finished.' );
		}

		/**
		 * Create an immutable version from a dataset's active items.
		 *
		 * ## OPTIONS
		 *
		 * --dataset=<dataset_key>
		 * : Eval dataset key.
		 *
		 * --tag=<tag>
		 * : Version tag.
		 *
		 * [--schema-hash=<sha256:...>]
		 * : Dataset schema hash. Defaults to the bundled eval-item schema.
		 *
		 * ## EXAMPLES
		 *
		 *     wp mcp-ai eval version --dataset=support-agent/golden --tag=2026-12-03.1
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @when after_wp_load
		 */
		public function version( $args, $assoc_args ) {
			unset( $args );
			$this->require_capability( 'manage_options' );

			$key = isset( $assoc_args['dataset'] ) ? (string) $assoc_args['dataset'] : '';
			$tag = isset( $assoc_args['tag'] ) ? (string) $assoc_args['tag'] : '';

			if ( '' === $key || '' === $tag ) {
				WP_CLI::error( 'Provide --dataset=<dataset_key> and --tag=<tag>.' );
			}

			$dataset = WP_MCP_AI_Eval_Dataset_Repository::get_dataset( $key );

			if ( null === $dataset ) {
				WP_CLI::error( sprintf( 'Dataset "%s" does not exist.', $key ) );
				return;
			}

			$items = WP_MCP_AI_Eval_Dataset_Repository::active_items( (int) $dataset['id'], 5000 );

			if ( array() === $items ) {
				WP_CLI::error( 'The dataset has no active items to version.' );
				return;
			}

			$schema_hash = isset( $assoc_args['schema-hash'] ) ? (string) $assoc_args['schema-hash'] : $this->schema_hash();

			if ( 1 !== preg_match( '/^sha256:[a-f0-9]{64}$/', $schema_hash ) ) {
				WP_CLI::error( 'The schema hash must be "sha256:" followed by 64 hex characters.' );
				return;
			}

			try {
				$version = ( new Nvoos\Core\Domain\Service\Eval\DatasetVersioner() )->version(
					$items,
					$schema_hash,
					$tag,
					gmdate( 'c' )
				);
				$row_id  = WP_MCP_AI_Eval_Dataset_Repository::save_version( (int) $dataset['id'], $version );
			} catch ( \Throwable $exception ) {
				WP_CLI::error( $exception->getMessage() );
				return;
			}

			WP_CLI::log( sprintf( 'Tag: %s', $version->tag ) );
			WP_CLI::log( sprintf( 'Content hash: %s', $version->contentHash ) );
			WP_CLI::log( sprintf( 'Items: %d', count( $version->itemHashes ) ) );
			WP_CLI::log( sprintf( 'Version row: %d', $row_id ) );

			WP_CLI::success( 'Dataset version recorded.' );
		}

		/**
		 * Resolve a LangSmith dataset reference to a UUID.
		 *
		 * @param WP_MCP_AI_Eval_LangSmith_Client $client Client.
		 * @param string                          $reference Name or UUID.
		 * @return string
		 *
		 * @throws \RuntimeException When the dataset cannot be found.
		 */
		private function resolve_langsmith_dataset( $client, $reference ) {
			if ( 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $reference ) ) {
				return $reference;
			}

			$dataset = $client->find_dataset( $reference );

			if ( null === $dataset ) {
				throw new \RuntimeException( sprintf( 'LangSmith dataset "%s" was not found.', $reference ) );
			}

			return (string) $dataset['id'];
		}

		/**
		 * Resolve the API key, preferring the environment.
		 *
		 * @param array $assoc_args Associative arguments.
		 * @return string
		 */
		private function api_key( $assoc_args ) {
			if ( isset( $assoc_args['api-key'] ) && '' !== (string) $assoc_args['api-key'] ) {
				return (string) $assoc_args['api-key'];
			}

			$env = getenv( 'LANGSMITH_API_KEY' );

			if ( is_string( $env ) && '' !== $env ) {
				return $env;
			}

			if ( defined( 'WP_MCP_AI_LANGSMITH_API_KEY' ) ) {
				return (string) WP_MCP_AI_LANGSMITH_API_KEY;
			}

			WP_CLI::error( 'Provide --api-key, set LANGSMITH_API_KEY, or define WP_MCP_AI_LANGSMITH_API_KEY.' );

			return '';
		}

		/**
		 * Hash the bundled eval-item schema.
		 *
		 * @return string
		 */
		private function schema_hash() {
			$path = WP_MCP_AI_PATH . 'docs/project/proposals/177-pilot-readiness/eval-item.schema.json';

			if ( ! file_exists( $path ) ) {
				WP_CLI::error( 'Pass --schema-hash=<sha256:...>; the bundled schema is not present.' );
				return '';
			}

			return 'sha256:' . hash_file( 'sha256', $path );
		}

		/**
		 * Empty totals.
		 *
		 * @return array<string,mixed>
		 */
		private function empty_totals() {
			return array(
				'imported'   => 0,
				'duplicates' => 0,
				'refused'    => 0,
				'errors'     => 0,
				'redactions' => 0,
				'categories' => array(),
			);
		}

		/**
		 * Merge a report into totals.
		 *
		 * @param array<string,mixed> $totals Totals.
		 * @param array<string,mixed> $report Report.
		 * @return void
		 */
		private function merge_totals( array &$totals, array $report ) {
			$totals['imported']   += (int) $report['imported'];
			$totals['duplicates'] += (int) $report['duplicates'];
			$totals['refused']    += (int) $report['refused'];
			$totals['errors']     += count( (array) $report['errors'] );
			$totals['redactions'] += (int) $report['redactions'];

			foreach ( (array) $report['categories'] as $category => $count ) {
				$totals['categories'][ $category ] = isset( $totals['categories'][ $category ] )
					? $totals['categories'][ $category ] + (int) $count
					: (int) $count;
			}
		}

		/**
		 * Print totals.
		 *
		 * @param array<string,mixed> $totals Totals.
		 * @return void
		 */
		private function print_totals( array $totals ) {
			WP_CLI::log(
				sprintf(
					'Imported: %d | duplicates: %d | refused: %d | errors: %d | redactions: %d',
					(int) $totals['imported'],
					(int) $totals['duplicates'],
					(int) $totals['refused'],
					(int) $totals['errors'],
					(int) $totals['redactions']
				)
			);

			if ( array() !== (array) $totals['categories'] ) {
				$parts = array();

				foreach ( (array) $totals['categories'] as $category => $count ) {
					$parts[] = $category . '=' . (int) $count;
				}

				WP_CLI::log( 'Redaction categories: ' . implode( ', ', $parts ) );
			}
		}
	}
}
