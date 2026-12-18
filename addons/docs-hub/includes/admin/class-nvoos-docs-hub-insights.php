<?php
/**
 * NV oOS Docs Hub — Admin Insights dashboard.
 *
 * Adds a "Docs Hub Insights" submenu under Settings with Traffic, Search,
 * Feedback and Content Health tabs, date filters, CSV export links and
 * feedback dismiss actions. Notices are rendered only on this plugin screen.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Insights admin page.
 *
 * @since 0.8.0
 */
class NV_oOS_Docs_Hub_Insights {

	/**
	 * Register hooks.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_nvoos_docs_hub_dismiss_feedback', array( __CLASS__, 'handle_dismiss_feedback' ) );
		add_action( 'admin_post_nvoos_docs_hub_dismiss_expired_notice', array( __CLASS__, 'handle_dismiss_expired_notice' ) );
	}

	/**
	 * Capability required to view insights.
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'nvoos_docs_hub_insights_capability', 'manage_options' );
	}

	/**
	 * Add the Insights submenu page.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_submenu_page(
			'options-general.php',
			__( 'Docs Hub Insights', 'nvoos-docs-hub' ),
			__( 'Docs Hub Insights', 'nvoos-docs-hub' ),
			self::capability(),
			'nvoos-docs-hub-insights',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Resolve the requested date range from query args.
	 *
	 * @since 0.8.0
	 *
	 * @return array{from:string,to:string,days:int,preset:string}
	 */
	public static function current_range() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only date filter on an admin screen.
		$preset = isset( $_GET['range'] ) ? sanitize_key( (string) $_GET['range'] ) : '30';
		$from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['from'] ) ) : '';
		$to     = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['to'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' === $from && '' === $to ) {
			$days = in_array( $preset, array( '7', '30', '90', '365' ), true ) ? (int) $preset : 30;
			$to   = gmdate( 'Y-m-d' );
			$from = gmdate( 'Y-m-d', time() - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
		}
		$range           = NV_oOS_Docs_Hub_Analytics::normalize_range( $from, $to );
		$range['preset'] = $preset;
		return $range;
	}

	/**
	 * Build an Insights URL.
	 *
	 * @since 0.8.0
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	private static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'nvoos-docs-hub-insights' ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Build a CSV export URL (REST route with nonce).
	 *
	 * @since 0.8.0
	 *
	 * @param string $dataset Dataset.
	 * @param array  $range   Date range.
	 * @return string
	 */
	private static function export_url( $dataset, $range ) {
		return add_query_arg(
			array(
				'dataset'  => $dataset,
				'from'     => $range['from'],
				'to'       => $range['to'],
				'_wpnonce' => wp_create_nonce( 'wp_rest' ),
			),
			rest_url( 'nvoos-docs/v1/insights/export' )
		);
	}

	/**
	 * Render the Insights page.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only tab selection.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( (string) $_GET['tab'] ) : 'traffic';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'traffic', 'search', 'assistant', 'feedback', 'health' ), true ) ) {
			$tab = 'traffic';
		}

		$settings  = NV_oOS_Docs_Hub_Plugin::get_settings();
		$analytics = ! empty( $settings['analytics_enabled'] );
		$range     = self::current_range();
		$summary   = NV_oOS_Docs_Hub_Analytics::summary( $range['from'], $range['to'] );
		$tabs      = array(
			'traffic'   => __( 'Traffic', 'nvoos-docs-hub' ),
			'search'    => __( 'Search', 'nvoos-docs-hub' ),
			'assistant' => __( 'Assistant', 'nvoos-docs-hub' ),
			'feedback'  => __( 'Feedback', 'nvoos-docs-hub' ),
			'health'    => __( 'Content health', 'nvoos-docs-hub' ),
		);
		?>
		<div class="wrap nvoos-docs-hub-insights">
			<h1><?php esc_html_e( 'Docs Hub Insights', 'nvoos-docs-hub' ); ?></h1>

			<?php if ( ! $analytics ) : ?>
				<div class="notice notice-info inline"><p>
					<?php esc_html_e( 'Documentation analytics are disabled. Enable analytics in NV oOS Docs Hub settings to collect privacy-friendly traffic and search metrics. Content health data is still shown below.', 'nvoos-docs-hub' ); ?>
				</p></div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Insights sections', 'nvoos-docs-hub' ); ?>">
				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<a class="nav-tab<?php echo $tab === $tab_key ? ' nav-tab-active' : ''; ?>"
						href="
						<?php
						echo esc_url(
							self::page_url(
								array(
									'tab'  => $tab_key,
									'from' => $range['from'],
									'to'   => $range['to'],
								)
							)
						);
						?>
								">
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" style="margin: 12px 0;">
				<input type="hidden" name="page" value="nvoos-docs-hub-insights" />
				<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>" />
				<label for="nvoos-dh-from"><?php esc_html_e( 'From', 'nvoos-docs-hub' ); ?></label>
				<input type="date" id="nvoos-dh-from" name="from" value="<?php echo esc_attr( $range['from'] ); ?>" />
				<label for="nvoos-dh-to"><?php esc_html_e( 'To', 'nvoos-docs-hub' ); ?></label>
				<input type="date" id="nvoos-dh-to" name="to" value="<?php echo esc_attr( $range['to'] ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'nvoos-docs-hub' ); ?></button>
				<a class="button" href="
				<?php
				echo esc_url(
					self::page_url(
						array(
							'tab'   => $tab,
							'range' => '7',
						)
					)
				);
				?>
										"><?php esc_html_e( 'Last 7 days', 'nvoos-docs-hub' ); ?></a>
				<a class="button" href="
				<?php
				echo esc_url(
					self::page_url(
						array(
							'tab'   => $tab,
							'range' => '30',
						)
					)
				);
				?>
										"><?php esc_html_e( 'Last 30 days', 'nvoos-docs-hub' ); ?></a>
				<a class="button" href="
				<?php
				echo esc_url(
					self::page_url(
						array(
							'tab'   => $tab,
							'range' => '90',
						)
					)
				);
				?>
										"><?php esc_html_e( 'Last 90 days', 'nvoos-docs-hub' ); ?></a>
			</form>

			<?php if ( 'traffic' === $tab ) : ?>
				<h2><?php esc_html_e( 'Traffic', 'nvoos-docs-hub' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: total views, 2: pages viewed, 3: human views, 4: agent views, 5: crawler views. */
							__( '%1$d views across %2$d pages (human %3$d, agent %4$d, crawler %5$d).', 'nvoos-docs-hub' ),
							(int) $summary['views']['total'],
							(int) $summary['pages_viewed'],
							(int) $summary['views']['human'],
							(int) $summary['views']['agent'],
							(int) $summary['views']['crawler']
						)
					);
					?>
				</p>
				<p><a class="button" href="<?php echo esc_url( self::export_url( 'events', $range ) ); ?>"><?php esc_html_e( 'Export events CSV', 'nvoos-docs-hub' ); ?></a></p>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Page', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Views', 'nvoos-docs-hub' ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( empty( $summary['top_pages'] ) ) : ?>
						<tr><td colspan="2"><?php esc_html_e( 'No page views recorded in this range.', 'nvoos-docs-hub' ); ?></td></tr>
					<?php else : ?>
						<?php $max = max( 1, (int) $summary['top_pages'][0]['views'] ); ?>
						<?php foreach ( $summary['top_pages'] as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row['slug'] ); ?></td>
								<td>
									<span aria-hidden="true" style="display:inline-block;height:8px;background:#2271b1;width:<?php echo esc_attr( (string) round( ( (int) $row['views'] / $max ) * 120 ) ); ?>px;"></span>
									<?php echo esc_html( (string) (int) $row['views'] ); ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			<?php elseif ( 'search' === $tab ) : ?>
				<h2><?php esc_html_e( 'Search', 'nvoos-docs-hub' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: searches, 2: clicks, 3: CTR %, 4: zero-result searches. */
							__( '%1$d searches, %2$d clicks (CTR %3$s%%), %4$d zero-result searches.', 'nvoos-docs-hub' ),
							(int) $summary['search']['total'],
							(int) $summary['search']['clicks'],
							(string) $summary['search']['ctr'],
							(int) $summary['search']['zero_results']
						)
					);
					?>
				</p>
				<p><a class="button" href="<?php echo esc_url( self::export_url( 'searches', $range ) ); ?>"><?php esc_html_e( 'Export searches CSV', 'nvoos-docs-hub' ); ?></a></p>
				<h3><?php esc_html_e( 'Top queries', 'nvoos-docs-hub' ); ?></h3>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Query', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Searches', 'nvoos-docs-hub' ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( empty( $summary['search']['top_queries'] ) ) : ?>
						<tr><td colspan="2"><?php esc_html_e( 'No searches recorded in this range.', 'nvoos-docs-hub' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $summary['search']['top_queries'] as $row ) : ?>
							<tr><td><?php echo esc_html( $row['query'] ); ?></td><td><?php echo esc_html( (string) (int) $row['count'] ); ?></td></tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
				<h3><?php esc_html_e( 'Zero-result queries', 'nvoos-docs-hub' ); ?></h3>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Query', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Searches', 'nvoos-docs-hub' ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( empty( $summary['search']['zero_queries'] ) ) : ?>
						<tr><td colspan="2"><?php esc_html_e( 'No zero-result searches in this range.', 'nvoos-docs-hub' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $summary['search']['zero_queries'] as $row ) : ?>
							<tr><td><?php echo esc_html( $row['query'] ); ?></td><td><?php echo esc_html( (string) (int) $row['count'] ); ?></td></tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			<?php elseif ( 'assistant' === $tab ) : ?>
				<?php $assistant_summary = isset( $summary['assistant'] ) && is_array( $summary['assistant'] ) ? $summary['assistant'] : array(); ?>
				<h2><?php esc_html_e( 'Assistant', 'nvoos-docs-hub' ); ?></h2>
				<p>
					<?php
					$ai_satisfaction = isset( $assistant_summary['satisfaction'] ) ? $assistant_summary['satisfaction'] : null;
					echo esc_html(
						sprintf(
							/* translators: 1: answers, 2: refusals, 3: tokens, 4: up votes, 5: down votes, 6: satisfaction percentage or dash. */
							__( '%1$d answers, %2$d refusals, %3$d answer tokens, feedback %4$d up / %5$d down (satisfaction %6$s%%).', 'nvoos-docs-hub' ),
							(int) ( $assistant_summary['answers'] ?? 0 ),
							(int) ( $assistant_summary['refusals'] ?? 0 ),
							(int) ( $assistant_summary['tokens'] ?? 0 ),
							(int) ( $assistant_summary['feedback_up'] ?? 0 ),
							(int) ( $assistant_summary['feedback_down'] ?? 0 ),
							null === $ai_satisfaction ? '—' : (string) $ai_satisfaction
						)
					);
					?>
				</p>
				<p><a class="button" href="<?php echo esc_url( self::export_url( 'assistant', $range ) ); ?>"><?php esc_html_e( 'Export assistant CSV', 'nvoos-docs-hub' ); ?></a></p>
				<h3><?php esc_html_e( 'Top cited pages', 'nvoos-docs-hub' ); ?></h3>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Page', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Citations', 'nvoos-docs-hub' ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( empty( $assistant_summary['top_cited'] ) ) : ?>
						<tr><td colspan="2"><?php esc_html_e( 'No citations recorded in this range.', 'nvoos-docs-hub' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $assistant_summary['top_cited'] as $row ) : ?>
							<tr><td><?php echo esc_html( $row['slug'] ); ?></td><td><?php echo esc_html( (string) (int) $row['count'] ); ?></td></tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
				<h3><?php esc_html_e( 'Recent assistant refusals', 'nvoos-docs-hub' ); ?></h3>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Date', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Page context', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Question', 'nvoos-docs-hub' ); ?></th>
					</tr></thead>
					<tbody>
					<?php
					global $wpdb;
					$refusal_rows = array();
					if ( class_exists( 'NV_oOS_Docs_Hub_Events_Installer' ) ) {
						$events_table = NV_oOS_Docs_Hub_Events_Installer::events_table();
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
						$refusal_rows = $wpdb->get_results( $wpdb->prepare( "SELECT created_at, slug, meta FROM {$events_table} WHERE type = %s AND day BETWEEN %s AND %s AND meta LIKE %s ORDER BY id DESC LIMIT 20", 'ai_answer', $range['from'], $range['to'], '%"refusal":true%' ), ARRAY_A );
					}
					$refusal_rows = is_array( $refusal_rows ) ? $refusal_rows : array();
					if ( empty( $refusal_rows ) ) :
						?>
						<tr><td colspan="3"><?php esc_html_e( 'No assistant refusals recorded in this range.', 'nvoos-docs-hub' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $refusal_rows as $row ) : ?>
							<?php
							$meta     = isset( $row['meta'] ) ? json_decode( (string) $row['meta'], true ) : array();
							$question = is_array( $meta ) && isset( $meta['question'] ) ? (string) $meta['question'] : '';
							?>
							<tr>
								<td><?php echo esc_html( (string) $row['created_at'] ); ?></td>
								<td><?php echo esc_html( '' !== (string) $row['slug'] ? (string) $row['slug'] : '—' ); ?></td>
								<td><?php echo esc_html( '' !== $question ? $question : '—' ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
				<h3><?php esc_html_e( 'Recent assistant feedback', 'nvoos-docs-hub' ); ?></h3>
				<?php
				$ai_feedback = NV_oOS_Docs_Hub_Feedback::query(
					array(
						'since'    => $range['from'],
						'until'    => $range['to'],
						'kind'     => 'ai',
						'per_page' => 20,
					)
				);
				?>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Date', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Page', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Rating', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Action', 'nvoos-docs-hub' ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( empty( $ai_feedback['items'] ) ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'No assistant feedback recorded in this range.', 'nvoos-docs-hub' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $ai_feedback['items'] as $item ) : ?>
							<tr>
								<td><?php echo esc_html( $item['created_at'] ); ?></td>
								<td><?php echo esc_html( $item['slug'] ); ?></td>
								<td><?php echo esc_html( (int) $item['rating'] > 0 ? 'up' : ( (int) $item['rating'] < 0 ? 'down' : '—' ) ); ?></td>
								<td>
									<?php if ( empty( $item['dismissed_at'] ) ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="nvoos_docs_hub_dismiss_feedback" />
											<input type="hidden" name="id" value="<?php echo esc_attr( (string) (int) $item['id'] ); ?>" />
											<?php wp_nonce_field( 'nvoos_docs_hub_dismiss_feedback', 'nvoos_docs_hub_nonce' ); ?>
											<button type="submit" class="button button-small"><?php esc_html_e( 'Dismiss', 'nvoos-docs-hub' ); ?></button>
										</form>
									<?php else : ?>
										<?php esc_html_e( 'Dismissed', 'nvoos-docs-hub' ); ?>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			<?php elseif ( 'feedback' === $tab ) : ?>
				<h2><?php esc_html_e( 'Feedback', 'nvoos-docs-hub' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: total feedback, 2: up votes, 3: down votes, 4: open items. */
							__( '%1$d feedback items (%2$d up, %3$d down, %4$d open).', 'nvoos-docs-hub' ),
							(int) $summary['feedback']['total'],
							(int) $summary['feedback']['up'],
							(int) $summary['feedback']['down'],
							(int) $summary['feedback']['open']
						)
					);
					?>
				</p>
				<p><a class="button" href="<?php echo esc_url( self::export_url( 'feedback', $range ) ); ?>"><?php esc_html_e( 'Export feedback CSV', 'nvoos-docs-hub' ); ?></a></p>
				<?php
				$feedback = NV_oOS_Docs_Hub_Feedback::query(
					array(
						'since'    => $range['from'],
						'until'    => $range['to'],
						'per_page' => 50,
					)
				);
				?>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Date', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Page', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Kind', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Rating', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Comment', 'nvoos-docs-hub' ); ?></th>
						<th><?php esc_html_e( 'Action', 'nvoos-docs-hub' ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( empty( $feedback['items'] ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No feedback recorded in this range.', 'nvoos-docs-hub' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $feedback['items'] as $item ) : ?>
							<tr>
								<td><?php echo esc_html( $item['created_at'] ); ?></td>
								<td><?php echo esc_html( $item['slug'] ); ?></td>
								<td><?php echo esc_html( $item['kind'] ); ?></td>
								<td><?php echo esc_html( (int) $item['rating'] > 0 ? 'up' : ( (int) $item['rating'] < 0 ? 'down' : '—' ) ); ?></td>
								<td><?php echo esc_html( $item['comment'] ); ?></td>
								<td>
									<?php if ( empty( $item['dismissed_at'] ) ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="nvoos_docs_hub_dismiss_feedback" />
											<input type="hidden" name="id" value="<?php echo esc_attr( (string) (int) $item['id'] ); ?>" />
											<?php wp_nonce_field( 'nvoos_docs_hub_dismiss_feedback', 'nvoos_docs_hub_nonce' ); ?>
											<button type="submit" class="button button-small"><?php esc_html_e( 'Dismiss', 'nvoos-docs-hub' ); ?></button>
										</form>
									<?php else : ?>
										<?php esc_html_e( 'Dismissed', 'nvoos-docs-hub' ); ?>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			<?php else : ?>
				<h2><?php esc_html_e( 'Content health', 'nvoos-docs-hub' ); ?></h2>
				<?php $health = is_array( $summary['content_health'] ) && ! empty( $summary['content_health'] ) ? $summary['content_health'] : NV_oOS_Docs_Hub_Audit::get_summary(); ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: total pages, 2: expired, 3: stale, 4: unowned, 5: broken links, 6: lint errors, 7: lint warnings. */
							__( '%1$d pages: %2$d expired verification, %3$d stale, %4$d unowned, %5$d broken links, %6$d lint errors, %7$d lint warnings.', 'nvoos-docs-hub' ),
							(int) ( $health['total_pages'] ?? 0 ),
							(int) ( $health['expired'] ?? 0 ),
							(int) ( $health['stale'] ?? 0 ),
							(int) ( $health['unowned'] ?? 0 ),
							(int) ( $health['broken_links'] ?? 0 ),
							(int) ( $health['lint']['errors'] ?? 0 ),
							(int) ( $health['lint']['warnings'] ?? 0 )
						)
					);
					?>
				</p>
				<h3><?php esc_html_e( 'Expired verification', 'nvoos-docs-hub' ); ?></h3>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Page', 'nvoos-docs-hub' ); ?></th><th><?php esc_html_e( 'Expires', 'nvoos-docs-hub' ); ?></th></tr></thead>
					<tbody>
					<?php if ( empty( $health['expired_pages'] ) ) : ?>
						<tr><td colspan="2"><?php esc_html_e( 'No expired pages.', 'nvoos-docs-hub' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $health['expired_pages'] as $row ) : ?>
							<tr><td><?php echo esc_html( $row['slug'] ); ?></td><td><?php echo esc_html( $row['expiresAt'] ); ?></td></tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
				<h3><?php esc_html_e( 'Stale pages', 'nvoos-docs-hub' ); ?></h3>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Page', 'nvoos-docs-hub' ); ?></th><th><?php esc_html_e( 'Age (days)', 'nvoos-docs-hub' ); ?></th></tr></thead>
					<tbody>
					<?php if ( empty( $health['stale_pages'] ) ) : ?>
						<tr><td colspan="2"><?php esc_html_e( 'No stale pages.', 'nvoos-docs-hub' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $health['stale_pages'] as $row ) : ?>
							<tr><td><?php echo esc_html( $row['slug'] ); ?></td><td><?php echo esc_html( (string) (int) $row['age_days'] ); ?></td></tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
				<h3><?php esc_html_e( 'Unowned pages', 'nvoos-docs-hub' ); ?></h3>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Page', 'nvoos-docs-hub' ); ?></th></tr></thead>
					<tbody>
					<?php if ( empty( $health['unowned_pages'] ) ) : ?>
						<tr><td><?php esc_html_e( 'All pages have an owner.', 'nvoos-docs-hub' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $health['unowned_pages'] as $row ) : ?>
							<tr><td><?php echo esc_html( $row['slug'] ); ?></td></tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handle the dismiss-feedback admin-post action.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function handle_dismiss_feedback() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to dismiss feedback.', 'nvoos-docs-hub' ) );
		}
		$nonce = isset( $_POST['nvoos_docs_hub_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nvoos_docs_hub_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'nvoos_docs_hub_dismiss_feedback' ) ) {
			wp_die( esc_html__( 'Nonce verification failed.', 'nvoos-docs-hub' ) );
		}
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( $id > 0 ) {
			NV_oOS_Docs_Hub_Feedback::dismiss( $id );
			NV_oOS_Docs_Hub_Analytics::clear_cache();
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : self::page_url( array( 'tab' => 'feedback' ) ) );
		exit;
	}

	/**
	 * Handle the dismiss-expired-notice admin-post action.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function handle_dismiss_expired_notice() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to dismiss this notice.', 'nvoos-docs-hub' ) );
		}
		$nonce = isset( $_POST['nvoos_docs_hub_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nvoos_docs_hub_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'nvoos_docs_hub_dismiss_expired_notice' ) ) {
			wp_die( esc_html__( 'Nonce verification failed.', 'nvoos-docs-hub' ) );
		}
		update_user_meta( get_current_user_id(), 'nvoos_docs_hub_expired_notice_dismissed', '1' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : self::page_url( array( 'tab' => 'health' ) ) );
		exit;
	}
}

NV_oOS_Docs_Hub_Insights::init();
