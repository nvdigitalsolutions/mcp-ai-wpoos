<?php
/**
 * NV oOS Docs Hub — Rebuild Job
 *
 * Handles cron scheduling, on-demand rebuilds, and cache invalidation
 * when plugins are activated, deactivated, or updated.
 *
 * @package NV_oOS_Docs_Hub
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rebuild job coordinator for the Docs Hub addon.
 *
 * @since 1.0.0
 */
class NV_oOS_Docs_Hub_Rebuild_Job {

	/**
	 * Cron hook name.
	 *
	 * @var string
	 */
	const CRON_HOOK = 'nvoos_docs_hub_rebuild_cron';

	/**
	 * Schedule the daily rebuild cron event if not already scheduled.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Unschedule the rebuild cron event and any pending chunked-rebuild
	 * ticks.
	 *
	 * Called from the plugin's deactivation hook and from uninstall.php.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( NV_oOS_Docs_Hub_Rebuild_Pipeline::TICK_HOOK );
	}

	/**
	 * Run a full documentation rebuild SYNCHRONOUSLY: scan, index, and cache.
	 *
	 * Preserves the original single-request contract for tests and
	 * `wp nvoos-docs sync`. The async / chunked path used by the
	 * REST API and the admin UI lives in
	 * NV_oOS_Docs_Hub_Rebuild_Pipeline. This sync path now also does
	 * an atomic swap (build into staging, swap into live) so a partial
	 * failure no longer leaves the site with a blank index.
	 *
	 * @since 1.0.0
	 *
	 * @return array { success: bool, pages: int, broken_links: int, duration_ms: int }
	 * @throws \Exception When the staging cache cannot be promoted to the live cache.
	 */
	public static function run() {
		$start = microtime( true );

		try {
			$scanner = new NV_oOS_Docs_Hub_Scanner();
			$entries = $scanner->scan();

			// Honour the same aggregate file cap as the chunked pipeline so
			// the sync path cannot OOM on very large repos — and so suites
			// and hosts can bound the workload deterministically via the
			// nvoos_docs_hub_max_files_total filter.
			$max_files = (int) apply_filters(
				'nvoos_docs_hub_max_files_total',
				NV_oOS_Docs_Hub_Rebuild_State::DEFAULT_MAX_FILES_TOTAL
			);
			if ( count( $entries ) > $max_files ) {
				$entries = array_slice( $entries, 0, $max_files );
			}

			$indexer  = new NV_oOS_Docs_Hub_Indexer();
			$manifest = $indexer->build_manifest( $entries );

			$cache = new NV_oOS_Docs_Hub_Cache();

			// Capture the previous live manifest so slug renames can be recorded
			// into the redirect history after the swap succeeds.
			$previous_manifest = ( new NV_oOS_Docs_Hub_Cache() )->get_manifest();

			// Build into staging first so a fault leaves the live cache intact.
			$cache->use_staging( true );
			$cache->clear_staging();
			$cache->set_manifest( $manifest );

			$slug_map = $indexer->get_slug_map();
			foreach ( array_keys( $slug_map ) as $slug ) {
				$payload = $indexer->build_page_payload( $slug );
				if ( is_array( $payload ) ) {
					$payload = self::maybe_attach_content_html( $payload, $slug_map );
					$cache->set_page( $slug, $payload );
				}
			}

			$search_index = self::build_search_index( $slug_map, $indexer );
			$cache->set_search_index( $search_index );

			// Build the schema v2 search bundle (chunks + doc_freq) from the
			// same rows and finalize it after the lint summary is attached.
			self::ensure_search_indexer();
			if ( class_exists( 'NV_oOS_Docs_Hub_Search_Indexer' ) ) {
				$cache->set_search_bundle(
					NV_oOS_Docs_Hub_Search_Indexer::build_bundle(
						$search_index,
						array(
							'cache_version' => isset( $manifest['cache_version'] ) ? (string) $manifest['cache_version'] : '',
						)
					)
				);
			}

			// Attach the lint summary to the staged manifest before promotion.
			self::attach_lint_summary( $cache, $slug_map );

			// Finalize the bundle (doc_freq, size budget, truncation warning)
			// while still in staging so promotion carries the finished artifact.
			if ( class_exists( 'NV_oOS_Docs_Hub_Search_Indexer' ) ) {
				NV_oOS_Docs_Hub_Search_Indexer::finalize_staged( $cache );
			}

			$cache->use_staging( false );

			// Atomic swap into the live cache. Fail loudly when the swap
			// cannot be performed (e.g. uploads directory is unwritable) —
			// previously the in-memory counts were reported as success even
			// though nothing was persisted, leaving the site with an empty
			// index and a misleading "Rebuilt N pages" message.
			if ( ! $cache->promote_staging() ) {
				throw new \Exception(
					__( 'Atomic swap failed: staging cache empty or unwritable.', 'nvoos-docs-hub' )
				);
			}

			// Record renamed slugs so old URLs keep resolving (301).
			if ( class_exists( 'NV_oOS_Docs_Hub_Redirects' ) ) {
				NV_oOS_Docs_Hub_Redirects::record_history( $previous_manifest, $manifest );
			}

			$duration_ms  = (int) round( ( microtime( true ) - $start ) * 1000 );
			$broken_count = count( $indexer->get_broken_links() );

			// Mirror result onto rebuild state so the admin status panel
			// can display a "last run" summary even when sync mode was used.
			NV_oOS_Docs_Hub_Rebuild_State::set(
				array(
					'job_id'        => NV_oOS_Docs_Hub_Rebuild_State::generate_job_id(),
					'phase'         => NV_oOS_Docs_Hub_Rebuild_State::PHASE_DONE,
					'cursor'        => count( $slug_map ),
					'total'         => count( $slug_map ),
					'processed'     => count( $slug_map ),
					'errors'        => array(),
					'warnings'      => array(),
					'started_at'    => (int) $start,
					'updated_at'    => time(),
					'finished_at'   => time(),
					'phase_timings' => array( 'sync_ms' => $duration_ms ),
					'sync'          => true,
					'cap_hit'       => false,
					'last_error'    => '',
					'duration_ms'   => $duration_ms,
					'pages'         => count( $slug_map ),
					'broken_links'  => $broken_count,
				)
			);

			return array(
				'success'      => true,
				'pages'        => count( $slug_map ),
				'broken_links' => $broken_count,
				'duration_ms'  => $duration_ms,
			);
		} catch ( \Throwable $e ) {
			NV_oOS_Docs_Hub_Rebuild_State::update(
				array(
					'phase'      => NV_oOS_Docs_Hub_Rebuild_State::PHASE_FAILED,
					'last_error' => $e->getMessage(),
				)
			);
			return array(
				'success'      => false, // phpcs:ignore WPMCPAI.Tools.CanonicalReturnEnvelope.SuccessFalseArray -- Job result DTO; WP-CLI and the admin notice read success/pages/broken_links, and the failure is recorded in rebuild state.
				'pages'        => 0,
				'broken_links' => 0,
				'duration_ms'  => (int) round( ( microtime( true ) - $start ) * 1000 ),
				'error'        => $e->getMessage(),
			);
		}
	}

	/**
	 * Attach server-rendered HTML to a page payload when route mode is on.
	 *
	 * @since 0.10.0
	 *
	 * @param array $payload  Page payload.
	 * @param array $slug_map Manifest slug map.
	 * @return array
	 */
	public static function maybe_attach_content_html( $payload, $slug_map ) {
		if ( ! is_array( $payload ) || ! class_exists( 'NV_oOS_Docs_Hub_Renderer' ) ) {
			return $payload;
		}
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		if ( empty( $settings['route_mode_enabled'] ) ) {
			return $payload;
		}
		$base = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? NV_oOS_Docs_Hub_Llms::route_base() : 'docs';
		return NV_oOS_Docs_Hub_Renderer::attach_to_payload(
			$payload,
			array(
				'mode'               => 'route',
				'route_base_url'     => untrailingslashit( home_url( '/' . $base ) ),
				'route_base'         => $base,
				'page_relative_path' => isset( $payload['relative_path'] ) ? (string) $payload['relative_path'] : '',
				'slugs'              => is_array( $slug_map ) ? array_keys( $slug_map ) : array(),
				'asset_base_url'     => class_exists( 'NV_oOS_Docs_Hub_Media' ) ? NV_oOS_Docs_Hub_Media::asset_base_url() : '',
			)
		);
	}

	/**
	 * Compute lint and attach its summary to the manifest in the active cache
	 * namespace (staging during a rebuild).
	 *
	 * @since 0.6.0
	 *
	 * @param NV_oOS_Docs_Hub_Cache $cache    Cache instance (staging or live).
	 * @param array                 $slug_map Slug map to lint.
	 * @return void
	 */
	public static function attach_lint_summary( $cache, $slug_map ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Lint' ) ) {
			$lint_file = dirname( __DIR__ ) . '/class-nvoos-docs-hub-lint.php';
			if ( is_readable( $lint_file ) ) {
				require_once $lint_file;
			}
		}
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Lint' ) ) {
			return;
		}

		$manifest = $cache->get_manifest();
		if ( ! is_array( $manifest ) ) {
			return;
		}

		$result                   = NV_oOS_Docs_Hub_Lint::run( $slug_map );
		$manifest['lint_summary'] = NV_oOS_Docs_Hub_Lint::summary( $result );
		$cache->set_manifest( $manifest );
	}

	/**
	 * Enqueue an asynchronous chunked rebuild.
	 *
	 * Returns immediately with the queued job summary; the work spans
	 * multiple WP-Cron ticks via NV_oOS_Docs_Hub_Rebuild_Pipeline.
	 *
	 * @since 1.2.0
	 *
	 * @return array
	 */
	public static function enqueue_async() {
		return NV_oOS_Docs_Hub_Rebuild_Pipeline::enqueue();
	}

	/**
	 * Cancel an in-flight async rebuild.
	 *
	 * @since 1.2.0
	 *
	 * @return array
	 */
	public static function cancel_async() {
		return NV_oOS_Docs_Hub_Rebuild_Pipeline::cancel();
	}

	/**
	 * Resume a stalled / failed async rebuild.
	 *
	 * @since 1.2.0
	 *
	 * @return array
	 */
	public static function resume_async() {
		return NV_oOS_Docs_Hub_Rebuild_Pipeline::resume();
	}

	/**
	 * Handle the upgrader_process_complete hook.
	 *
	 * Enqueues an async rebuild when an NV-oOS-related plugin was updated.
	 * The live cache is not cleared up front — the rebuild promotes over it
	 * on completion, so readers keep the previous index in the meantime.
	 *
	 * @since 1.0.0
	 *
	 * @param object $upgrader_object WP_Upgrader instance.
	 * @param array  $options         Upgrade options array.
	 * @return void
	 */
	public static function handle_upgrade( $upgrader_object, $options ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP hook signature; only $options is inspected.
		if ( ! isset( $options['type'] ) || 'plugin' !== $options['type'] ) {
			return;
		}

		// Only react to updates of NV-oOS-related plugins. When the hook
		// payload carries no plugin list (unknown updater shape), fall back
		// to the legacy behaviour of rebuilding for any plugin update.
		$plugins = isset( $options['plugins'] ) && is_array( $options['plugins'] ) ? $options['plugins'] : array();
		if ( ! empty( $plugins ) && ! self::is_docs_related_plugin( $plugins ) ) {
			return;
		}

		self::enqueue_async();
	}

	/**
	 * Handle activated_plugin / deactivated_plugin hooks.
	 *
	 * @since 1.0.0
	 *
	 * @param string $plugin Plugin file path.
	 * @return void
	 */
	public static function handle_plugin_change( $plugin ) {
		if ( ! self::is_docs_related_plugin( array( (string) $plugin ) ) ) {
			return;
		}

		self::enqueue_async();
	}

	/**
	 * Handle the base plugin's in-place updater notification.
	 *
	 * The base plugin replaces its own files without going through the
	 * WordPress Plugin_Upgrader flow, so upgrader_process_complete never
	 * fires for those updates. The updater emits wp_mcp_ai_plugin_updated
	 * instead, and this method applies the same rebuild treatment.
	 *
	 * @since 0.4.1
	 *
	 * @param string $plugin Updated plugin's file path relative to the plugins directory.
	 * @return void
	 */
	public static function handle_plugin_update_notice( $plugin ) {
		if ( ! self::is_docs_related_plugin( array( (string) $plugin ) ) ) {
			return;
		}

		self::enqueue_async();
	}

	/**
	 * Whether any of the given plugin basenames ships documentation that
	 * the Docs Hub indexes.
	 *
	 * @since 0.4.1
	 *
	 * @param array $plugins Plugin file paths relative to the plugins directory.
	 * @return bool
	 */
	public static function is_docs_related_plugin( $plugins ) {
		foreach ( $plugins as $plugin ) {
			$basename = (string) $plugin;
			if (
				false !== strpos( $basename, 'mcp-ai-wpoos' ) ||
				false !== strpos( $basename, 'nvoos-docs-hub' )
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Invalidate the cache and start an async rebuild.
	 *
	 * Enqueueing alone was historically insufficient: the next visitor
	 * request would only auto-enqueue a rebuild when an admin logged in, so
	 * updates could leave the index stale indefinitely. Enqueueing here
	 * starts the chunked pipeline immediately.
	 *
	 * The live cache is intentionally NOT cleared up front: the pipeline
	 * builds into a staging namespace and atomically promotes it over the
	 * live cache on completion, so readers keep serving the previous index
	 * until the new one is ready — a stalled rebuild can no longer wipe the
	 * index. The remote file cache is therefore also always preserved.
	 *
	 * @since 0.4.1
	 * @deprecated 0.5.3 Use {@see enqueue_async()} directly; the pipeline's
	 *             promote step replaces the live cache without a pre-clear.
	 *
	 * @return void
	 */
	public static function clear_and_enqueue() {
		self::enqueue_async();
	}

	/**
	 * Build a lightweight search index from indexed pages.
	 *
	 * @since 1.0.0
	 *
	 * @param array                   $slug_map Slug map from indexer.
	 * @param NV_oOS_Docs_Hub_Indexer $indexer  Indexer instance.
	 * @return array
	 */
	private static function build_search_index( $slug_map, $indexer ) {
		$index = array();

		foreach ( $slug_map as $slug => $data ) {
			$payload = $indexer->build_page_payload( $slug );
			if ( ! is_array( $payload ) ) {
				continue;
			}

			$entry = self::build_search_index_entry( $slug, $payload, $data );
			if ( null !== $entry ) {
				$index[] = $entry;
			}
		}

		return $index;
	}

	/**
	 * Ensure the search indexer class is loaded.
	 *
	 * Shared by the sync rebuild, the chunked pipeline and the entry builder
	 * so suites that load job classes directly still work.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public static function ensure_search_indexer() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Search_Indexer' ) ) {
			$file = dirname( __DIR__ ) . '/class-nvoos-docs-hub-search-indexer.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}

	/**
	 * Build one enriched search-index entry, or null when not searchable.
	 *
	 * Shared by the synchronous rebuild and the chunked pipeline so both
	 * produce identical index rows. Hidden pages and `searchable: false`
	 * pages are excluded; draft/audience pages remain in the index and are
	 * filtered per principal by NV_oOS_Docs_Hub_Visibility at query time.
	 *
	 * @since 0.6.0
	 *
	 * @param string $slug    Page slug.
	 * @param array  $payload Page payload (content, toc, metadata).
	 * @param array  $entry   Optional manifest slug_map entry (metadata wins).
	 * @return array|null
	 */
	public static function build_search_index_entry( $slug, $payload, $entry = array() ) {
		$slug    = (string) $slug;
		$payload = is_array( $payload ) ? $payload : array();
		$entry   = is_array( $entry ) ? $entry : array();

		$meta = $payload;
		$keys = array( 'title', 'description', 'tags', 'keywords', 'type', 'status', 'hidden', 'searchable', 'boost', 'audience', 'visibility_signature', 'source', 'plugin_name' );
		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $entry ) && null !== $entry[ $key ] ) {
				$meta[ $key ] = $entry[ $key ];
			}
		}

		if ( ! empty( $meta['hidden'] ) ) {
			return null;
		}
		if ( isset( $meta['searchable'] ) && empty( $meta['searchable'] ) ) {
			return null;
		}

		$content = isset( $payload['content'] ) ? (string) $payload['content'] : '';

		self::ensure_search_indexer();
		if ( class_exists( 'NV_oOS_Docs_Hub_Search_Indexer' ) ) {
			// Plain-text excerpt (keeps inline code tokens, drops HTML).
			$plain  = NV_oOS_Docs_Hub_Search_Indexer::plain_text( $content );
			$chunks = NV_oOS_Docs_Hub_Search_Indexer::build_chunks( $content );
		} else {
			// Fallback for loaders without the indexer class.
			$plain  = preg_replace( '/[#*`\[\]_~>]/', '', $content );
			$plain  = preg_replace( '/\s+/', ' ', (string) $plain );
			$plain  = trim( (string) $plain );
			$chunks = array();
		}

		$excerpt = function_exists( 'mb_substr' ) ? mb_substr( $plain, 0, 500, 'UTF-8' ) : substr( $plain, 0, 500 );

		$tags = array();
		if ( isset( $meta['tags'] ) && is_array( $meta['tags'] ) ) {
			foreach ( $meta['tags'] as $tag ) {
				if ( is_scalar( $tag ) && '' !== (string) $tag ) {
					$tags[] = (string) $tag;
				}
			}
		}

		$keywords = array();
		if ( isset( $meta['keywords'] ) && is_array( $meta['keywords'] ) ) {
			foreach ( $meta['keywords'] as $keyword ) {
				if ( is_scalar( $keyword ) && '' !== (string) $keyword ) {
					$keywords[] = (string) $keyword;
				}
			}
		}

		$headings = array();
		if ( isset( $payload['toc'] ) && is_array( $payload['toc'] ) ) {
			foreach ( $payload['toc'] as $item ) {
				if ( is_array( $item ) && isset( $item['text'] ) ) {
					$headings[] = array(
						'text'   => (string) $item['text'],
						'anchor' => isset( $item['anchor'] ) ? (string) $item['anchor'] : '',
					);
				}
			}
		}

		$audience = array();
		if ( isset( $meta['audience'] ) && is_array( $meta['audience'] ) ) {
			foreach ( $meta['audience'] as $group ) {
				if ( is_scalar( $group ) && '' !== (string) $group ) {
					$audience[] = (string) $group;
				}
			}
		}

		$signature = isset( $meta['visibility_signature'] ) ? (string) $meta['visibility_signature'] : '';
		if ( '' === $signature ) {
			if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
				$signature = NV_oOS_Docs_Hub_Visibility::signature_for_meta( array( 'audience' => $audience ) );
			} elseif ( empty( $audience ) ) {
				$signature = 'public';
			} else {
				$sorted = $audience;
				sort( $sorted );
				$signature = 'g:' . substr( md5( implode( ',', $sorted ) ), 0, 12 );
			}
		}

		return array(
			'slug'                 => $slug,
			'title'                => isset( $meta['title'] ) ? (string) $meta['title'] : '',
			'excerpt'              => $excerpt,
			'description'          => isset( $meta['description'] ) ? (string) $meta['description'] : '',
			'tags'                 => $tags,
			'keywords'             => $keywords,
			'headings'             => $headings,
			'chunks'               => $chunks,
			'type'                 => isset( $meta['type'] ) ? (string) $meta['type'] : '',
			'status'               => isset( $meta['status'] ) && '' !== (string) $meta['status'] ? (string) $meta['status'] : 'published',
			'audience'             => $audience,
			'source'               => isset( $meta['source'] ) ? (string) $meta['source'] : '',
			'plugin_name'          => isset( $meta['plugin_name'] ) ? (string) $meta['plugin_name'] : '',
			'visibility_signature' => $signature,
			'searchable'           => true,
			'boost'                => isset( $meta['boost'] ) ? (float) $meta['boost'] : 1.0,
		);
	}
}
