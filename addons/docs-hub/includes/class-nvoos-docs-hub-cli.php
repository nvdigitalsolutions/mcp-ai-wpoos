<?php
/**
 * NV oOS Docs Hub — WP-CLI Command
 *
 * Provides WP-CLI commands for managing the Docs Hub index.
 *
 * @package NV_oOS_Docs_Hub
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP-CLI commands for the Docs Hub addon.
 *
 * @since 1.0.0
 */
class NV_oOS_Docs_Hub_CLI extends WP_CLI_Command {

	/**
	 * Run a full documentation rebuild.
	 *
	 * ## OPTIONS
	 *
	 * [--strict]
	 * : Exit with a non-zero code if any broken links are found.
	 *
	 * ## EXAMPLES
	 *
	 *   # Basic rebuild
	 *   wp nvoos-docs sync
	 *
	 *   # Fail on broken links
	 *   wp nvoos-docs sync --strict
	 *
	 * @since 1.0.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function sync( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		WP_CLI::log( 'Starting documentation rebuild...' );

		$result = NV_oOS_Docs_Hub_Rebuild_Job::run();

		if ( ! $result['success'] ) {
			WP_CLI::error( 'Rebuild failed: ' . ( $result['error'] ?? 'Unknown error' ) );
			return;
		}

		WP_CLI::success(
			sprintf(
				'Rebuilt in %dms. Pages: %d. Broken links: %d.',
				$result['duration_ms'],
				$result['pages'],
				$result['broken_links']
			)
		);

		$strict = ! empty( $assoc_args['strict'] );
		if ( $strict && $result['broken_links'] > 0 ) {
			WP_CLI::error(
				sprintf( '%d broken link(s) found and --strict is set.', $result['broken_links'] )
			);
		}
	}

	/**
	 * Run a chunked rebuild that may span multiple WP-Cron ticks.
	 *
	 * ## OPTIONS
	 *
	 * [--async]
	 * : Enqueue the chunked rebuild and return immediately. Default for this command.
	 *
	 * [--sync]
	 * : Run inline (equivalent to `wp nvoos-docs sync`). Useful for tests / cron hosts.
	 *
	 * [--resume]
	 * : Resume a previously failed or canceled rebuild from its last cursor.
	 *
	 * [--cancel]
	 * : Cancel the currently in-flight rebuild.
	 *
	 * [--reset]
	 * : Force-reset the rebuild state before enqueueing. Useful when a
	 * previous rebuild is stuck and the auto-stale detection hasn't
	 * triggered yet.
	 *
	 * [--strict]
	 * : With --sync, exit non-zero if any broken links are found.
	 *
	 * ## EXAMPLES
	 *
	 *   wp nvoos-docs rebuild --async
	 *   wp nvoos-docs rebuild --sync
	 *   wp nvoos-docs rebuild --resume
	 *   wp nvoos-docs rebuild --reset      # force-reset stuck state then rebuild
	 *
	 * @subcommand rebuild
	 * @since 1.2.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function rebuild( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		if ( ! empty( $assoc_args['cancel'] ) ) {
			$state = NV_oOS_Docs_Hub_Rebuild_Job::cancel_async();
			WP_CLI::success( sprintf( 'Rebuild canceled at phase %s (cursor %d).', $state['phase'], (int) $state['cursor'] ) );
			return;
		}

		if ( ! empty( $assoc_args['reset'] ) ) {
			$this->reset( $args, $assoc_args );
		}

		if ( ! empty( $assoc_args['resume'] ) ) {
			$summary = NV_oOS_Docs_Hub_Rebuild_Job::resume_async();
			WP_CLI::success( sprintf( 'Rebuild resumed at phase %s.', $summary['phase'] ) );
			return;
		}

		if ( ! empty( $assoc_args['sync'] ) ) {
			$this->sync( $args, $assoc_args );
			return;
		}

		// Default: async.
		$summary = NV_oOS_Docs_Hub_Rebuild_Job::enqueue_async();
		WP_CLI::success(
			sprintf(
				'Rebuild queued (job_id=%s, phase=%s, total=%d).',
				$summary['job_id'],
				$summary['phase'],
				(int) $summary['total']
			)
		);
		WP_CLI::log( 'Run `wp nvoos-docs status` to monitor progress.' );
	}

	/**
	 * Force-reset a stuck rebuild state, optionally clearing caches.
	 *
	 * When a chunked rebuild stalls (cron down, server restart, etc.)
	 * the state is left in a non-terminal phase and every subsequent
	 * `enqueue()` call returns immediately without starting work.  This
	 * command resets the state back to idle so the next rebuild can
	 * proceed.
	 *
	 * ## OPTIONS
	 *
	 * [--hard]
	 * : Also clear the live documentation cache (manifest + page files).
	 *
	 * [--staging]
	 * : Also clear any partial staging artefacts left by a mid-rebuild
	 * crash. On by default when the state phase is not `idle` or `done`.
	 * Pass `--no-staging` to keep them.
	 *
	 * ## EXAMPLES
	 *
	 *   # Reset a stuck state, keep the existing cache
	 *   wp nvoos-docs reset
	 *
	 *   # Full nuclear reset — state + staging + live cache
	 *   wp nvoos-docs reset --hard
	 *
	 * @since 1.2.1
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function reset( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$state  = NV_oOS_Docs_Hub_Rebuild_State::get();
		$phase  = $state['phase'];
		$job_id = $state['job_id'];

		WP_CLI::log(
			sprintf(
				'Current rebuild state: phase=%s, cursor=%d/%d, job_id=%s, last_error=%s',
				$phase,
				(int) $state['cursor'],
				(int) $state['total'],
				$job_id ? $job_id : '—',
				$state['last_error'] ? $state['last_error'] : '—'
			)
		);

		$hard          = \WP_CLI\Utils\get_flag_value( $assoc_args, 'hard', false );
		$clear_staging = \WP_CLI\Utils\get_flag_value( $assoc_args, 'staging', true );
		$keep_staging  = \WP_CLI\Utils\get_flag_value( $assoc_args, 'no-staging', false );

		if ( $keep_staging ) {
			$clear_staging = false;
		}

		// Cancel any in-flight cron ticks.
		wp_clear_scheduled_hook( NV_oOS_Docs_Hub_Rebuild_Pipeline::TICK_HOOK );
		NV_oOS_Docs_Hub_Rebuild_State::reset();
		WP_CLI::log( 'Rebuild state reset to idle.' );

		if ( $clear_staging || $hard ) {
			$cache = new NV_oOS_Docs_Hub_Cache();
			$cache->clear_staging();
			WP_CLI::log( 'Staging cache cleared.' );
		}

		if ( $hard ) {
			$cache = new NV_oOS_Docs_Hub_Cache();
			$cache->clear();
			WP_CLI::log( 'Live documentation cache cleared.' );
		}

		WP_CLI::success( 'Reset complete. Run `wp nvoos-docs rebuild` to start a fresh rebuild.' );
	}

	/**
	 * Scan for and fix broken internal Markdown links.
	 *
	 * Reads the current manifest for broken-link entries and (by default)
	 * asks you to accept or reject each suggestion interactively.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Show what would be changed without writing anything.
	 *
	 * [--auto]
	 * : Apply all suggestions automatically (non-interactive).
	 *
	 * [--confidence=<float>]
	 * : Only apply suggestions with confidence ≥ this value (0.0–1.0).
	 *   Default: 0.5.
	 *
	 * [--yes]
	 * : Skip the confirmation prompt before applying (used with --auto).
	 *
	 * ## EXAMPLES
	 *
	 *   # Dry-run: see what would be fixed
	 *   wp nvoos-docs fix-links --dry-run
	 *
	 *   # Apply all suggestions at 0.7+ confidence automatically
	 *   wp nvoos-docs fix-links --auto --confidence=0.7 --yes
	 *
	 *   # Interactive mode (default)
	 *   wp nvoos-docs fix-links
	 *
	 * @since 1.3.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function fix_links( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();

		if ( ! is_array( $manifest ) || empty( $manifest['broken_links'] ) ) {
			WP_CLI::success( 'No broken links found in the current manifest.' );
			return;
		}

		$broken_links = (array) $manifest['broken_links'];
		$slug_map     = isset( $manifest['slug_map'] ) ? (array) $manifest['slug_map'] : array();

		$dry_run    = \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$auto       = \WP_CLI\Utils\get_flag_value( $assoc_args, 'auto', false );
		$yes        = \WP_CLI\Utils\get_flag_value( $assoc_args, 'yes', false );
		$confidence = (float) \WP_CLI\Utils\get_flag_value( $assoc_args, 'confidence', 0.5 );

		// Filter to only entries that have suggestions.
		$fixable = array();
		foreach ( $broken_links as $entry ) {
			if ( empty( $entry['suggestions'] ) ) {
				continue;
			}

			// Filter suggestions by confidence threshold.
			$filtered = array();
			foreach ( $entry['suggestions'] as $s ) {
				if ( $s['confidence'] >= $confidence ) {
					$filtered[] = $s;
				}
			}

			if ( ! empty( $filtered ) ) {
				$entry['suggestions'] = $filtered;
				$fixable[]            = $entry;
			}
		}

		if ( empty( $fixable ) ) {
			WP_CLI::success( 'No broken links with suggestions meeting the confidence threshold.' );
			return;
		}

		WP_CLI::log(
			sprintf(
				'%d broken link(s) with suggestions found (confidence ≥ %.2f).',
				count( $fixable ),
				$confidence
			)
		);
		WP_CLI::log( '' );

		$fixes_to_apply = array();

		foreach ( $fixable as $entry ) {
			$source = isset( $entry['source'] ) ? (string) $entry['source'] : '?';
			$target = isset( $entry['target'] ) ? (string) $entry['target'] : '?';

			WP_CLI::log( sprintf( 'In %s → %s', $source, $target ) );

			foreach ( $entry['suggestions'] as $idx => $s ) {
				$method     = isset( $s['method'] ) ? (string) $s['method'] : '?';
				$conf       = isset( $s['confidence'] ) ? (float) $s['confidence'] : 0;
				$sug_target = isset( $s['target'] ) ? (string) $s['target'] : '?';

				WP_CLI::log(
					sprintf(
						'  [%d] %s → %s  (confidence: %.0f%%, method: %s)',
						$idx + 1,
						$target,
						$sug_target,
						$conf * 100,
						$method
					)
				);
			}

			WP_CLI::log( '' );

			if ( $auto ) {
				// Auto mode: pick the highest-confidence suggestion.
				$best             = $entry['suggestions'][0];
				$fixes_to_apply[] = array(
					'source'     => $source,
					'slug'       => isset( $entry['slug'] ) ? (string) $entry['slug'] : '',
					'old_target' => $target,
					'new_target' => $best['target'],
				);
				WP_CLI::log(
					sprintf(
						'  → Auto-selected: %s → %s',
						$target,
						$best['target']
					)
				);
			} elseif ( $dry_run ) {
				WP_CLI::log( '  (dry-run — no changes will be written)' );
			} else {
				// Interactive mode.
				$response = \cli\prompt(
					'Accept suggestion? [y/N/a(ll)/s(kip)]',
					false,
					':' // phpcs:ignore Generic.Files.LineLength.TooLong
				);

				$response = strtolower( trim( (string) $response ) );

				if ( 'a' === $response ) {
					// Accept all remaining suggestions automatically.
					$auto             = true;
					$best             = $entry['suggestions'][0];
					$fixes_to_apply[] = array(
						'source'     => $source,
						'slug'       => isset( $entry['slug'] ) ? (string) $entry['slug'] : '',
						'old_target' => $target,
						'new_target' => $best['target'],
					);
					WP_CLI::log( '  → Accepted. Accepting all remaining suggestions automatically.' );
				} elseif ( 'y' === $response || 'yes' === $response ) {
					$best             = $entry['suggestions'][0];
					$fixes_to_apply[] = array(
						'source'     => $source,
						'slug'       => isset( $entry['slug'] ) ? (string) $entry['slug'] : '',
						'old_target' => $target,
						'new_target' => $best['target'],
					);
					WP_CLI::log( '  → Accepted.' );
				} else {
					WP_CLI::log( '  → Skipped.' );
				}
			}

			WP_CLI::log( str_repeat( '-', 40 ) );
		}

		if ( empty( $fixes_to_apply ) ) {
			WP_CLI::success( 'No fixes selected.' );
			return;
		}

		if ( $dry_run ) {
			WP_CLI::success(
				sprintf(
					'Dry-run complete. %d fix(es) would be applied. Run without --dry-run to apply.',
					count( $fixes_to_apply )
				)
			);
			return;
		}

		// Confirm unless --yes was passed.
		if ( ! $yes && ! $auto ) {
			WP_CLI::log(
				sprintf(
					'About to apply %d fix(es).',
					count( $fixes_to_apply )
				)
			);
			$confirm = \cli\prompt(
				'Proceed? [y/N]',
				false,
				':' // phpcs:ignore Generic.Files.LineLength.TooLong
			);

			if ( 'y' !== strtolower( trim( (string) $confirm ) ) ) {
				WP_CLI::warning( 'Aborted.' );
				return;
			}
		}

		// Apply the fixes.
		$link_fixer = new NV_oOS_Docs_Hub_Link_Fixer();
		$results    = $link_fixer->apply_fixes( $fixes_to_apply, $slug_map, 'apply' );

		WP_CLI::success(
			sprintf(
				'Fixed %d link(s). Skipped: %d. Errors: %d.',
				$results['fixed'],
				$results['skipped'],
				count( $results['errors'] )
			)
		);

		if ( ! empty( $results['errors'] ) ) {
			foreach ( $results['errors'] as $error ) {
				WP_CLI::warning(
					sprintf(
						'%s: %s',
						$error['source'],
						$error['message']
					)
				);
			}
		}

		// Clear the cache so the next read picks up the fixed content.
		$cache->clear();
		WP_CLI::log( 'Documentation cache cleared. Run `wp nvoos-docs sync` to rebuild.' );
	}

	/**
	 * Lint documentation content and metadata.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format: table (default) or json.
	 *
	 * [--strict]
	 * : Exit non-zero on warnings as well as errors.
	 *
	 * ## EXAMPLES
	 *
	 *   wp nvoos-docs lint
	 *
	 *   wp nvoos-docs lint --format=json
	 *
	 *   wp nvoos-docs lint --strict
	 *
	 * @subcommand lint
	 * @since 0.6.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function lint( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Lint' ) ) {
			require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-lint.php';
		}

		$result = NV_oOS_Docs_Hub_Lint::run();
		$format = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';

		if ( 'json' === $format ) {
			WP_CLI::line( wp_json_encode( $result ) );
		} else {
			WP_CLI::log(
				sprintf(
					'Lint complete: %d error(s), %d warning(s).',
					(int) $result['counts']['errors'],
					(int) $result['counts']['warnings']
				)
			);

			if ( ! empty( $result['items'] ) ) {
				WP_CLI\Utils\format_items(
					'table',
					$result['items'],
					array( 'level', 'code', 'slug', 'message' )
				);
			}
		}

		$strict = ! empty( $assoc_args['strict'] );
		if ( 0 !== NV_oOS_Docs_Hub_Lint::exit_code( $result, $strict ) ) {
			WP_CLI::error(
				sprintf(
					'Lint failed: %d error(s), %d warning(s)%s.',
					(int) $result['counts']['errors'],
					(int) $result['counts']['warnings'],
					$strict ? ' (strict)' : ''
				)
			);
			return;
		}

		if ( 'json' !== $format ) {
			WP_CLI::success( 'Lint passed.' );
		}
	}

	/**
	 * Clear the documentation cache.
	 *
	 * ## EXAMPLES
	 *
	 *   wp nvoos-docs clear
	 *
	 * @since 1.0.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function clear( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();
		WP_CLI::success( 'Documentation cache cleared.' );
	}

	/**
	 * Show the current documentation index status.
	 *
	 * ## EXAMPLES
	 *
	 *   wp nvoos-docs status
	 *
	 * @since 1.0.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function status( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$cache      = new NV_oOS_Docs_Hub_Cache();
		$last_built = $cache->get_last_built();
		$manifest   = $cache->get_manifest();

		$total_pages  = is_array( $manifest ) ? ( $manifest['total_pages'] ?? 0 ) : 0;
		$broken_links = is_array( $manifest ) ? count( $manifest['broken_links'] ?? array() ) : 0;
		$rebuild      = NV_oOS_Docs_Hub_Rebuild_State::to_summary();

		WP_CLI\Utils\format_items(
			'table',
			array(
				array(
					'Key'   => 'Last Built',
					'Value' => $last_built > 0 ? gmdate( 'Y-m-d H:i:s', $last_built ) . ' UTC' : 'Never',
				),
				array(
					'Key'   => 'Total Pages',
					'Value' => $total_pages,
				),
				array(
					'Key'   => 'Broken Links',
					'Value' => $broken_links,
				),
				array(
					'Key'   => 'Version',
					'Value' => NVOOS_DOCS_HUB_VERSION,
				),
				array(
					'Key'   => 'Rebuild Phase',
					'Value' => $rebuild['phase'],
				),
				array(
					'Key'   => 'Rebuild Progress',
					'Value' => sprintf( '%d / %d (%d%%)', $rebuild['processed'], $rebuild['total'], $rebuild['percentage'] ),
				),
				array(
					'Key'   => 'Last Error',
					'Value' => $rebuild['last_error'] ? $rebuild['last_error'] : '—',
				),
			),
			array( 'Key', 'Value' )
		);
	}

	/**
	 * Audit documentation content health.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format: table or json. Default: table.
	 *
	 * [--strict]
	 * : Exit non-zero when content-health issues are found.
	 *
	 * ## EXAMPLES
	 *
	 *   wp nvoos-docs audit
	 *   wp nvoos-docs audit --format=json
	 *
	 * @subcommand audit
	 * @since 0.8.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function audit( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		$summary = NV_oOS_Docs_Hub_Audit::refresh();
		$format  = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';

		if ( 'json' === $format ) {
			WP_CLI::line( wp_json_encode( $summary ) );
		} else {
			WP_CLI::log(
				sprintf(
					'Audit complete: %d page(s), %d expired, %d stale, %d unowned, %d broken link(s), %d lint error(s), %d lint warning(s).',
					(int) $summary['total_pages'],
					(int) $summary['expired'],
					(int) $summary['stale'],
					(int) $summary['unowned'],
					(int) $summary['broken_links'],
					(int) $summary['lint']['errors'],
					(int) $summary['lint']['warnings']
				)
			);
			if ( ! empty( $summary['expired_pages'] ) ) {
				WP_CLI::log( 'Expired pages:' );
				WP_CLI\Utils\format_items( 'table', $summary['expired_pages'], array( 'slug', 'title', 'expiresAt' ) );
			}
			if ( ! empty( $summary['stale_pages'] ) ) {
				WP_CLI::log( 'Stale pages:' );
				WP_CLI\Utils\format_items( 'table', $summary['stale_pages'], array( 'slug', 'title', 'age_days' ) );
			}
		}

		$has_issues = (int) $summary['expired'] > 0 || (int) $summary['stale'] > 0 || (int) $summary['broken_links'] > 0 || (int) $summary['lint']['errors'] > 0;
		if ( ! empty( $assoc_args['strict'] ) && $has_issues ) {
			WP_CLI::error( 'Audit failed: content-health issues were found (strict).' );
			return;
		}

		if ( 'json' !== $format ) {
			WP_CLI::success( 'Audit complete.' );
		}
	}

	/**
	 * Update a page's verification frontmatter.
	 *
	 * ## OPTIONS
	 *
	 * <slug>
	 * : Page slug to verify.
	 *
	 * [--days=<days>]
	 * : Days until verification expires. Default: 90.
	 *
	 * [--status=<status>]
	 * : Verification status: verified, outdated or not_verified.
	 *
	 * [--no-verify]
	 * : Mark the page as not_verified.
	 *
	 * ## EXAMPLES
	 *
	 *   wp nvoos-docs verify guide --days=180
	 *   wp nvoos-docs verify guide --status=outdated
	 *
	 * @subcommand verify
	 * @since 0.8.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function verify( $args, $assoc_args ) {
		$slug = isset( $args[0] ) ? (string) $args[0] : '';
		if ( '' === $slug ) {
			WP_CLI::error( 'Please provide a page slug.' );
			return;
		}
		$verify_args = array(
			'days'      => isset( $assoc_args['days'] ) ? (int) $assoc_args['days'] : 90,
			'status'    => isset( $assoc_args['status'] ) ? (string) $assoc_args['status'] : 'verified',
			'no_verify' => ! empty( $assoc_args['no-verify'] ),
		);
		$result      = NV_oOS_Docs_Hub_Audit::verify( $slug, $verify_args );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}
		if ( class_exists( 'NV_oOS_Docs_Hub_Rebuild_Job' ) ) {
			NV_oOS_Docs_Hub_Rebuild_Job::enqueue_async();
		}
		WP_CLI::success(
			sprintf(
				'Updated %s verification: %s%s.',
				$result['slug'],
				$result['status'],
				'' !== $result['expiresAt'] ? ' (expires ' . $result['expiresAt'] . ')' : ''
			)
		);
	}

	/**
	 * Show analytics stats for a date range.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : Number of days to include. Default: 30.
	 *
	 * [--format=<format>]
	 * : Output format: table or json. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *   wp nvoos-docs stats --days=7
	 *   wp nvoos-docs stats --days=30 --format=json
	 *
	 * @subcommand stats
	 * @since 0.8.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function stats( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$days    = isset( $assoc_args['days'] ) ? max( 1, min( 365, (int) $assoc_args['days'] ) ) : 30;
		$from    = gmdate( 'Y-m-d', time() - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
		$to      = gmdate( 'Y-m-d' );
		$summary = NV_oOS_Docs_Hub_Analytics::summary( $from, $to );
		$format  = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';

		if ( 'json' === $format ) {
			WP_CLI::line( wp_json_encode( $summary ) );
			return;
		}

		$rows = array(
			array(
				'Metric' => 'Views',
				'Value'  => $summary['views']['total'],
			),
			array(
				'Metric' => 'Views (human)',
				'Value'  => $summary['views']['human'],
			),
			array(
				'Metric' => 'Views (agent)',
				'Value'  => $summary['views']['agent'],
			),
			array(
				'Metric' => 'Views (crawler)',
				'Value'  => $summary['views']['crawler'],
			),
			array(
				'Metric' => 'Pages viewed',
				'Value'  => $summary['pages_viewed'],
			),
			array(
				'Metric' => 'Searches',
				'Value'  => $summary['search']['total'],
			),
			array(
				'Metric' => 'Search clicks',
				'Value'  => $summary['search']['clicks'],
			),
			array(
				'Metric' => 'Zero-result searches',
				'Value'  => $summary['search']['zero_results'],
			),
			array(
				'Metric' => 'Search CTR (%)',
				'Value'  => $summary['search']['ctr'],
			),
			array(
				'Metric' => 'Feedback up',
				'Value'  => $summary['feedback']['up'],
			),
			array(
				'Metric' => 'Feedback down',
				'Value'  => $summary['feedback']['down'],
			),
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'Metric', 'Value' ) );
	}

	/**
	 * List active redirects (frontmatter aliases + recorded slug renames).
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format: table or json. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *   wp nvoos-docs redirects
	 *   wp nvoos-docs redirects --format=json
	 *
	 * @subcommand redirects
	 * @since 0.10.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function redirects( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Redirects' ) ) {
			WP_CLI::error( 'Redirects class not loaded.' );
			return;
		}

		$map  = NV_oOS_Docs_Hub_Redirects::build_map();
		$base = NV_oOS_Docs_Hub_Llms::route_base();
		if ( empty( $map ) ) {
			WP_CLI::log( 'No redirects configured.' );
			return;
		}

		$format = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';
		$rows   = array();
		foreach ( $map as $from => $to ) {
			$rows[] = array(
				'from' => '/' . $base . '/' . $from,
				'to'   => '/' . $base . '/' . $to,
			);
		}

		if ( 'json' === $format ) {
			WP_CLI::line( wp_json_encode( $rows ) );
			return;
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'from', 'to' ) );
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'nvoos-docs', 'NV_oOS_Docs_Hub_CLI' );
}
