<?php
/**
 * Flowhub Order Ahead background scheduling.
 *
 * Registers Action Scheduler hooks (with a WP-Cron fallback) for processing
 * the outbox, pulling statuses, polling open orders and nightly reconcile.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_FlowHub_Order_Scheduler' ) ) {

	/**
	 * Scheduler wiring.
	 */
	class WP_MCP_AI_FlowHub_Order_Scheduler {

		/**
		 * Action Scheduler group.
		 *
		 * @var string
		 */
		const GROUP = 'wp-mcp-ai-flowhub';

		/**
		 * Option storing configured recurring intervals.
		 *
		 * @var string
		 */
		const INTERVALS_OPTION = 'wp_mcp_ai_flowhub_order_recurring_intervals';

		/**
		 * Ensure service dependencies are loaded.
		 *
		 * @return void
		 */
		protected static function load_deps() {
			$base = defined( 'WP_MCP_AI_PRO_PATH' ) ? WP_MCP_AI_PRO_PATH : trailingslashit( dirname( __DIR__ ) );
			$dir  = $base . 'includes/';
			foreach ( array(
				'class-wp-mcp-ai-flowhub-order-settings.php',
				'class-wp-mcp-ai-flowhub-order-payload.php',
				'class-wp-mcp-ai-flowhub-orders-store.php',
				'class-wp-mcp-ai-flowhub-order-service.php',
			) as $file ) {
				if ( file_exists( $dir . $file ) ) {
					require_once $dir . $file;
				}
			}
		}

		/**
		 * Register hooks (idempotent).
		 *
		 * @return void
		 */
		public static function init() {
			add_action( 'init', array( __CLASS__, 'ensure_recurring' ), 20 );
			add_filter( 'cron_schedules', array( __CLASS__, 'add_cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected

			add_action( 'wp_mcp_ai_flowhub_process_order', array( __CLASS__, 'handle_process_order' ), 10, 1 );
			add_action( 'wp_mcp_ai_flowhub_pull_order_status', array( __CLASS__, 'handle_pull_order_status' ), 10, 1 );
			add_action( 'wp_mcp_ai_flowhub_reconcile_single', array( __CLASS__, 'handle_reconcile_single' ), 10, 1 );
			add_action( 'wp_mcp_ai_flowhub_poll_orders', array( __CLASS__, 'handle_poll_orders' ) );
			add_action( 'wp_mcp_ai_flowhub_reconcile', array( __CLASS__, 'handle_reconcile' ) );
		}

		/**
		 * Schedule a single event (Action Scheduler, else WP-Cron).
		 *
		 * @param string $hook      Hook name.
		 * @param array  $args      Arguments.
		 * @param int    $timestamp Unix timestamp.
		 * @return bool
		 */
		public static function schedule_single( $hook, array $args = array(), $timestamp = null ) {
			$timestamp = null === $timestamp ? time() + 5 : (int) $timestamp;
			$hook      = (string) $hook;

			if ( function_exists( 'as_schedule_single_action' ) ) {
				if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, self::GROUP ) ) {
					return true;
				}
				if ( function_exists( 'as_next_scheduled_action' ) && false !== as_next_scheduled_action( $hook, $args, self::GROUP ) ) {
					return true;
				}
				$result = as_schedule_single_action( $timestamp, $hook, $args, self::GROUP );
				return false !== $result && null !== $result && 0 !== $result;
			}

			if ( wp_next_scheduled( $hook, $args ) ) {
				return true;
			}
			return (bool) wp_schedule_single_event( $timestamp, $hook, $args );
		}

		/**
		 * Ensure recurring actions exist when Order Ahead is enabled.
		 *
		 * @return void
		 */
		public static function ensure_recurring() {
			self::load_deps();
			if ( ! class_exists( 'WP_MCP_AI_FlowHub_Order_Settings' ) || ! WP_MCP_AI_FlowHub_Order_Settings::is_order_ahead_enabled() ) {
				return;
			}
			$settings  = WP_MCP_AI_FlowHub_Order_Settings::get();
			$poll      = max( 60, (int) $settings['order_sync_interval'] );
			$reconcile = max( 300, (int) $settings['reconcile_interval'] );

			self::ensure_recurring_action( WP_MCP_AI_FlowHub_Order_Service::HOOK_POLL, $poll, 'poll' );
			self::ensure_recurring_action( WP_MCP_AI_FlowHub_Order_Service::HOOK_RECONCILE, $reconcile, 'reconcile' );
		}

		/**
		 * Ensure one recurring action exists at the configured interval.
		 *
		 * @param string $hook     Hook name.
		 * @param int    $interval Interval in seconds.
		 * @param string $key      Interval key.
		 * @return void
		 */
		protected static function ensure_recurring_action( $hook, $interval, $key ) {
			$stored  = get_option( self::INTERVALS_OPTION, array() );
			$stored  = is_array( $stored ) ? $stored : array();
			$changed = ! isset( $stored[ $key ] ) || (int) $stored[ $key ] !== (int) $interval;

			if ( function_exists( 'as_schedule_recurring_action' ) ) {
				$next = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( $hook, array(), self::GROUP ) : false;
				if ( ( false === $next || $changed ) && function_exists( 'as_unschedule_all_actions' ) ) {
					if ( false !== $next ) {
						as_unschedule_all_actions( $hook, array(), self::GROUP );
					}
					as_schedule_recurring_action( time() + $interval, (int) $interval, $hook, array(), self::GROUP );
					$stored[ $key ] = (int) $interval;
					update_option( self::INTERVALS_OPTION, $stored, false );
				}
				return;
			}

			$schedule = 'wp_mcp_ai_flowhub_' . $key . '_interval';
			$next     = wp_next_scheduled( $hook );
			if ( ! $next || $changed ) {
				if ( $next ) {
					wp_clear_scheduled_hook( $hook );
				}
				wp_schedule_event( time() + $interval, $schedule, $hook );
				$stored[ $key ] = (int) $interval;
				update_option( self::INTERVALS_OPTION, $stored, false );
			}
		}

		/**
		 * Register custom WP-Cron intervals for the fallback runner.
		 *
		 * @param array $schedules Schedules.
		 * @return array
		 */
		public static function add_cron_schedules( $schedules ) {
			self::load_deps();
			if ( ! is_array( $schedules ) ) {
				$schedules = array();
			}
			$settings = class_exists( 'WP_MCP_AI_FlowHub_Order_Settings' )
				? WP_MCP_AI_FlowHub_Order_Settings::get()
				: array(
					'order_sync_interval' => 300,
					'reconcile_interval'  => 86400,
				);

			$schedules['wp_mcp_ai_flowhub_poll_interval']      = array(
				'interval' => max( 60, (int) $settings['order_sync_interval'] ),
				'display'  => __( 'Flowhub order poll interval', 'mcp-ai-wpoos-pro' ),
			);
			$schedules['wp_mcp_ai_flowhub_reconcile_interval'] = array(
				'interval' => max( 300, (int) $settings['reconcile_interval'] ),
				'display'  => __( 'Flowhub reconcile interval', 'mcp-ai-wpoos-pro' ),
			);
			return $schedules;
		}

		/**
		 * Handler: process one order row.
		 *
		 * @param int $order_row_id Row ID.
		 * @return void
		 */
		public static function handle_process_order( $order_row_id ) {
			self::load_deps();
			if ( class_exists( 'WP_MCP_AI_FlowHub_Order_Service' ) ) {
				WP_MCP_AI_FlowHub_Order_Service::process( (int) $order_row_id );
			}
		}

		/**
		 * Handler: pull status for one Flowhub order ID.
		 *
		 * @param string $flowhub_order_id Flowhub order ID.
		 * @return void
		 */
		public static function handle_pull_order_status( $flowhub_order_id ) {
			self::load_deps();
			if ( class_exists( 'WP_MCP_AI_FlowHub_Order_Service' ) ) {
				WP_MCP_AI_FlowHub_Order_Service::handle_postback_pull( (string) $flowhub_order_id );
			}
		}

		/**
		 * Handler: reconcile single row.
		 *
		 * @param int $order_row_id Row ID.
		 * @return void
		 */
		public static function handle_reconcile_single( $order_row_id ) {
			self::load_deps();
			if ( class_exists( 'WP_MCP_AI_FlowHub_Order_Service' ) ) {
				WP_MCP_AI_FlowHub_Order_Service::reconcile_single( (int) $order_row_id );
			}
		}

		/**
		 * Handler: recurring poll.
		 *
		 * @return void
		 */
		public static function handle_poll_orders() {
			self::load_deps();
			if ( class_exists( 'WP_MCP_AI_FlowHub_Order_Service' ) ) {
				WP_MCP_AI_FlowHub_Order_Service::poll_open_orders();
			}
		}

		/**
		 * Handler: recurring reconcile.
		 *
		 * @return void
		 */
		public static function handle_reconcile() {
			self::load_deps();
			if ( ! class_exists( 'WP_MCP_AI_FlowHub_Order_Service' ) || ! WP_MCP_AI_FlowHub_Order_Settings::is_order_ahead_enabled() ) {
				return;
			}
			$settings = WP_MCP_AI_FlowHub_Order_Settings::get();
			$location = isset( $settings['location_import_id'] ) ? (string) $settings['location_import_id'] : '';
			$last     = get_option( 'wp_mcp_ai_flowhub_last_reconcile_at', '' );
			$since    = '';
			if ( is_string( $last ) && '' !== $last ) {
				$ts = strtotime( $last . ' UTC' );
				if ( false !== $ts ) {
					$since = gmdate( 'Y-m-d H:i:s', $ts - DAY_IN_SECONDS );
				}
			}
			$result = WP_MCP_AI_FlowHub_Order_Service::reconcile( $location, $since, false );
			do_action( 'wp_mcp_ai_flowhub_order_reconcile_completed', $result );
		}

		/**
		 * Clear all scheduled actions owned by the Order Ahead scheduler.
		 *
		 * @return void
		 */
		public static function clear() {
			self::load_deps();
			$hooks = array(
				'wp_mcp_ai_flowhub_process_order',
				'wp_mcp_ai_flowhub_pull_order_status',
				'wp_mcp_ai_flowhub_reconcile_single',
				'wp_mcp_ai_flowhub_poll_orders',
				'wp_mcp_ai_flowhub_reconcile',
			);
			foreach ( $hooks as $hook ) {
				if ( function_exists( 'as_unschedule_all_actions' ) ) {
					as_unschedule_all_actions( $hook, array(), self::GROUP );
				}
				wp_clear_scheduled_hook( $hook );
			}
			delete_option( self::INTERVALS_OPTION );
		}
	}
}
