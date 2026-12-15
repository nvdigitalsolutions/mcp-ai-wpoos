<?php
/**
 * WP-CLI quarantine commands for NV oOS Pro.
 *
 * Proposal 198 (WS5): isolate one principal without disabling the site. The
 * registry and the guard live in `lib/core`; this command performs argument
 * validation and calls the registry, so the CLI and any future API share one
 * state machine and one TTL rule.
 *
 * Every subcommand that changes state requires `manage_options`. Under WP-CLI
 * that means running with the global `--user=<administrator>` flag, because the
 * CLI has no logged-in user by default.
 *
 * ## EXAMPLES
 *
 *     # List live quarantines.
 *     $ wp --user=admin mcp-ai quarantine list
 *
 *     # Quarantine an assistant for 24 hours (the default).
 *     $ wp --user=admin mcp-ai quarantine add assistant-42 \
 *         --reason="Returned a poisoned Paper Store record"
 *
 *     # Softer state: only destructive tools are refused.
 *     $ wp --user=admin mcp-ai quarantine add assistant-42 \
 *         --reason="Under review" --probation --ttl=12h
 *
 *     # Release.
 *     $ wp --user=admin mcp-ai quarantine release assistant-42
 *
 * @package WP_MCP_AI_Pro
 * @subpackage CLI
 * @since 3.6.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
	return;
}

require_once __DIR__ . '/class-wp-mcp-ai-pro-cli-base-command.php';

if ( ! class_exists( 'WP_MCP_AI_Pro_Quarantine' ) ) {
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-pro-quarantine.php';
}

/**
 * Manage principal quarantine state.
 *
 * @since 3.6.0
 */
class WP_MCP_AI_Pro_CLI_Quarantine_Command extends WP_MCP_AI_Pro_CLI_Base_Command {

	/**
	 * List quarantine records.
	 *
	 * Expired records are hidden unless `--all` is passed; expiry is applied by
	 * the registry, so this listing and the guard cannot disagree about whether
	 * a principal is still isolated.
	 *
	 * ## OPTIONS
	 *
	 * [--all]
	 * : Include expired records.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp --user=admin mcp-ai quarantine list
	 *     $ wp --user=admin mcp-ai quarantine list --all --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {
		$this->require_capability( 'manage_options' );

		$all      = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false );
		$format   = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		$registry = $this->registry();
		$records  = $all ? $registry->all() : $registry->active();

		if ( array() === $records ) {
			WP_CLI::warning( __( 'No quarantine records.', 'mcp-ai-wpoos-pro' ) );
			return;
		}

		$rows = array();

		foreach ( $records as $record ) {
			$rows[] = array(
				'principal'  => $record->principal,
				'state'      => $record->effectiveState(),
				'reason'     => $record->reason,
				'expires_at' => $record->expires_at > 0 ? gmdate( 'Y-m-d H:i:s', $record->expires_at ) . ' UTC' : '',
				'created_by' => null !== $record->created_by ? (string) $record->created_by : '',
			);
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'principal', 'state', 'reason', 'expires_at', 'created_by' ) );
	}

	/**
	 * Quarantine a principal.
	 *
	 * ## OPTIONS
	 *
	 * <principal>
	 * : Assistant ID, agent ID, or another principal string.
	 *
	 * --reason=<text>
	 * : Why the principal is being isolated. Required: a quarantine with no
	 * stated reason cannot be reviewed.
	 *
	 * [--ttl=<duration>]
	 * : Duration such as `90`, `30m`, `12h`, or `7d`. Defaults to 24 hours.
	 *
	 * [--probation]
	 * : Use the softer state: only destructive/irreversible tools are refused.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp --user=admin mcp-ai quarantine add assistant-42 --reason="Poisoned record"
	 *     $ wp --user=admin mcp-ai quarantine add assistant-42 --reason="Review" --probation --ttl=12h
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function add( $args, $assoc_args ) {
		$this->require_capability( 'manage_options' );

		$principal = isset( $args[0] ) ? trim( (string) $args[0] ) : '';
		$reason    = isset( $assoc_args['reason'] ) ? sanitize_text_field( (string) $assoc_args['reason'] ) : '';
		$ttl       = isset( $assoc_args['ttl'] ) ? $this->parse_ttl( (string) $assoc_args['ttl'] ) : 0;
		$probation = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'probation', false );

		if ( '' === $principal ) {
			WP_CLI::error( __( 'Provide a principal.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( '' === $reason ) {
			WP_CLI::error( __( 'Provide --reason=<text>. A quarantine without a stated reason cannot be reviewed.', 'mcp-ai-wpoos-pro' ) );
		}

		$registry = $this->registry();
		$actor    = get_current_user_id();

		$record = $probation
			? $registry->probation( $principal, $reason, $ttl, $actor )
			: $registry->quarantine( $principal, $reason, $ttl, $actor );

		WP_CLI::success(
			sprintf(
				/* translators: 1: principal, 2: state, 3: expiry time */
				__( 'Principal %1$s is now %2$s until %3$s UTC.', 'mcp-ai-wpoos-pro' ),
				$record->principal,
				$record->state,
				gmdate( 'Y-m-d H:i:s', $record->expires_at )
			)
		);
	}

	/**
	 * Release a principal.
	 *
	 * ## OPTIONS
	 *
	 * <principal>
	 * : Principal to release.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp --user=admin mcp-ai quarantine release assistant-42
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function release( $args, $assoc_args ) {
		unset( $assoc_args );

		$this->require_capability( 'manage_options' );

		$principal = isset( $args[0] ) ? trim( (string) $args[0] ) : '';

		if ( '' === $principal ) {
			WP_CLI::error( __( 'Provide a principal.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( ! $this->registry()->release( $principal, get_current_user_id() ) ) {
			WP_CLI::warning(
				sprintf(
					/* translators: %s: principal */
					__( 'Principal %s was not quarantined, so there was nothing to release.', 'mcp-ai-wpoos-pro' ),
					$principal
				)
			);

			return;
		}

		WP_CLI::success(
			sprintf(
				/* translators: %s: principal */
				__( 'Principal %s released.', 'mcp-ai-wpoos-pro' ),
				$principal
			)
		);
	}

	/**
	 * Delete expired records.
	 *
	 * Expiry already applies at read time; this only keeps the option tidy.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp --user=admin mcp-ai quarantine prune
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function prune( $args, $assoc_args ) {
		unset( $args, $assoc_args );

		$this->require_capability( 'manage_options' );

		$result = $this->registry()->prune();

		WP_CLI::success(
			sprintf(
				/* translators: 1: pruned count, 2: remaining count */
				__( 'Pruned %1$d expired record(s); %2$d remaining.', 'mcp-ai-wpoos-pro' ),
				$result['pruned'],
				$result['remaining']
			)
		);
	}

	/**
	 * Build the registry over the Pro store.
	 *
	 * @return \Nvoos\Core\Application\Security\QuarantineRegistry
	 */
	private function registry() {
		return new \Nvoos\Core\Application\Security\QuarantineRegistry( new WP_MCP_AI_Pro_Quarantine() );
	}

	/**
	 * Parse a human duration.
	 *
	 * @param string $value Seconds or `<n><unit>` where unit is m, h, or d.
	 * @return int Seconds; 0 means "use the registry default".
	 */
	private function parse_ttl( $value ) {
		$value = trim( $value );

		if ( '' === $value ) {
			return 0;
		}

		if ( ctype_digit( $value ) ) {
			return max( 0, (int) $value );
		}

		if ( ! preg_match( '/^(\d+)\s*([smhd])$/i', $value, $matches ) ) {
			WP_CLI::error(
				sprintf(
					/* translators: %s: supplied duration */
					__( 'Cannot parse --ttl=%s. Use seconds, or a value such as 30m, 12h, or 7d.', 'mcp-ai-wpoos-pro' ),
					$value
				)
			);
		}

		$amount = (int) $matches[1];

		switch ( strtolower( $matches[2] ) ) {
			case 'd':
				$amount *= DAY_IN_SECONDS;
				break;
			case 'h':
				$amount *= HOUR_IN_SECONDS;
				break;
			case 'm':
				$amount *= MINUTE_IN_SECONDS;
				break;
		}

		return max( 0, $amount );
	}
}

if ( class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_command( 'mcp-ai quarantine', 'WP_MCP_AI_Pro_CLI_Quarantine_Command' );
}
