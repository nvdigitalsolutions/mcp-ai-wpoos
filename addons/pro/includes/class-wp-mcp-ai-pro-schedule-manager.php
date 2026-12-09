<?php
/**
 * Pro Schedule Manager for NV oOS.
 *
 * Extends the base cron manager with pro-grade scheduling features:
 * - Named schedules with descriptions and tags
 * - Per-schedule enable/disable toggle
 * - Execution history (ring buffer, last 50 runs per schedule)
 * - Retry logic with configurable attempts and delay
 * - Per-schedule timeout enforcement (industry-standard hung-task protection)
 * - Webhook callback URL (POST run results to external systems on completion/failure)
 * - Admin email notifications on failure (wp_mail + Nodemailer HTML when available)
 * - Channel notifications via unified_channel_broadcast tool (Slack, Teams, Discord, Telegram, etc.)
 * - Priority ordering for schedule creation UI
 * - Central dispatcher hook for auditable execution
 * - assistant_run schedule type: sends message to AI assistant via internal REST chat endpoint
 * - channel_broadcast schedule type: send a message to chat channels on a schedule
 * - Execution History CCT integration when JetEngine is available
 * - Per-step tool-execution logging via WP_MCP_AI_Logger::log_tool_execution()
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Pro_Schedule_Manager' ) ) {
	/**
	 * Manages pro-level scheduled tasks with extended tracking and control.
	 */
	class WP_MCP_AI_Pro_Schedule_Manager {

		/**
		 * Option key for storing pro schedules.
		 */
		const SCHEDULES_OPTION = 'wp_mcp_ai_pro_schedules';

		/**
		 * Option key for storing execution history (ring buffer per schedule).
		 */
		const HISTORY_OPTION = 'wp_mcp_ai_pro_schedule_history';

		/**
		 * Option key for storing per-run structured result envelopes.
		 *
		 * Kept separate from {@see self::HISTORY_OPTION} so that the cheap
		 * status/duration ring buffer can remain compact while consumer-facing
		 * payloads (used by the Scheduled Result widget/block) can be larger
		 * and retain a different retention window.
		 *
		 * @since 1.0.0
		 */
		const RESULTS_OPTION = 'wp_mcp_ai_pro_schedule_results';

		/**
		 * Central dispatcher cron hook.
		 */
		const DISPATCH_HOOK = 'wp_mcp_ai_pro_schedule_exec';

		/**
		 * Action Scheduler group for manually-triggered runs.
		 *
		 * @since 1.2.8
		 */
		const AS_GROUP = 'wp-mcp-ai-pro-schedules';

		/**
		 * Maximum history entries stored per schedule.
		 */
		const MAX_HISTORY_PER_SCHEDULE = 50;

		/**
		 * Seconds after which a `pending`/`running` run is considered abandoned.
		 *
		 * A run is written to history *before* dispatch so the UI can show live
		 * progress. If the PHP worker dies mid-run (fatal error, request killed,
		 * gateway timeout) nothing ever closes the record, so the reaper in
		 * {@see self::reap_stale_runs()} marks it `timeout` once it is older than
		 * this window. Mirrors the 15-minute default job-visibility timeout used
		 * by queue systems such as SQS and Action Scheduler's own claim timeout.
		 *
		 * @since 1.2.8
		 */
		const RUN_STALE_AFTER = 900;

		/**
		 * Seconds a run lease survives without a heartbeat.
		 *
		 * A run is only "active" while its lease holds. The worker renews the lease
		 * from the agentic loop after every iteration; when it stops (crash, fatal,
		 * killed request) the lease lapses and the next trigger can start a fresh
		 * run. Derived from the heartbeat cadence rather than from how long a run may
		 * take — the old 900 s clock conflated the two and blocked retries for ~13
		 * minutes after the worker had already died.
		 *
		 * A heartbeat is only written after an iteration returns, so this must exceed
		 * one worst-case iteration. Four times the 60 s request cap that kills workers
		 * on hosts whose cron runs over HTTP leaves room for a single slow LLM or tool
		 * call without expiring a lease that is still being renewed.
		 *
		 * @since 1.2.27
		 */
		const RUN_LEASE_TTL = 240;

		/**
		 * Seconds a queued run may wait for a worker before its lease lapses.
		 *
		 * Deliberately much longer than {@see self::RUN_LEASE_TTL}. "Queued" says
		 * nothing about liveness: the action is legitimately idle until a cron tick
		 * claims it, and on a site with a slow or disabled cron a short lease would
		 * reap a run that is still going to execute — releasing the lock while the
		 * queued action still exists, so a second trigger could enqueue a duplicate.
		 * Pending records therefore keep the legacy {@see self::RUN_STALE_AFTER}
		 * clock; only `running` records get the short liveness lease.
		 *
		 * @since 1.2.27
		 */
		const RUN_PENDING_LEASE_TTL = self::RUN_STALE_AFTER;

		/**
		 * Minimum gap between heartbeat writes, to keep option churn bounded.
		 *
		 * @since 1.2.27
		 */
		const RUN_HEARTBEAT_INTERVAL = 30;

		/**
		 * Maximum length of a free-text value retained in a history action log.
		 *
		 * The history ring buffer holds up to MAX_HISTORY_PER_SCHEDULE runs for
		 * every schedule in a single option row, so individual assistant responses,
		 * step results and broadcast bodies must be bounded before storage.
		 *
		 * @since 1.0.0
		 */
		const MAX_HISTORY_TEXT_LENGTH = 500;

		/**
		 * Default per-schedule retention for result envelopes.
		 *
		 * @since 1.0.0
		 */
		const DEFAULT_RESULT_RETENTION = 10;

		/**
		 * Supported schedule types.
		 */
		const TYPE_TASK              = 'task';
		const TYPE_WORKFLOW          = 'workflow';
		const TYPE_ASSISTANT_RUN     = 'assistant_run';
		const TYPE_CHANNEL_BROADCAST = 'channel_broadcast';
		const TYPE_WORKFLOW_BUILDER  = 'workflow_builder';

		/**
		 * Bootstrap hooks for the schedule manager.
		 */
		public static function init() {
			// Central dispatcher: all managed schedules call this hook with schedule ID as argument.
			// A second argument (run ID) is forwarded when supplied, so a queued run can be
			// correlated with the history record opened when it was enqueued.
			add_action( self::DISPATCH_HOOK, array( __CLASS__, 'dispatch' ), 10, 2 );

			// Register custom cron intervals used by pro schedules.
			// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- 5-minute intervals are intentional for real-time scheduling use cases; the plugin also supports Action Scheduler for production deployments.
			add_filter( 'cron_schedules', array( __CLASS__, 'register_custom_intervals' ) );

			// Prune stale schedules on init.
			add_action( 'init', array( __CLASS__, 'maybe_prune_history' ) );

			// Wall-clock budget for the agentic loop inside scheduled assistant runs.
			// Registered once; the value is scoped by the static property set in
			// dispatch_assistant_run() so interactive chat stays unbounded.
			add_filter( 'wp_mcp_ai_max_agentic_loop_seconds', array( __CLASS__, 'get_scheduled_run_loop_budget' ), 10, 1 );

			// Queue-only mode. Scheduled runs normally queue through Action
			// Scheduler, which may execute them inside a web request (its async
			// request runner). That request is bounded by the web SAPI's request
			// timeout — measured at ~60 s on some managed hosts, independently of
			// max_execution_time — so a long run is killed mid-loop and reaped as
			// a timeout. Registering the filter here, rather than only while
			// enqueueing, is what makes the opt-out effective: Action Scheduler
			// re-dispatches its runner on the shutdown of ANY request that finds
			// due actions, so an enqueue-scoped filter is long gone by then.
			$allow_async_runner = (bool) apply_filters( 'wp_mcp_ai_pro_schedule_allow_async_runner', true, '', '' );
			if ( ! $allow_async_runner ) {
				add_filter( 'action_scheduler_allow_async_request_runner', '__return_false', 99 );
			}

			// Diagnostic: confirm hooks are registered (visible in error log when WP_DEBUG is on).
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional debug logging guarded by WP_DEBUG.
				error_log( 'WP_MCP_AI_Pro_Schedule_Manager::init() - dispatch hook registered for: ' . self::DISPATCH_HOOK );
			}
		}

		// -------------------------------------------------------------------------
		// Custom intervals
		// -------------------------------------------------------------------------

		/**
		 * Add custom cron intervals to WordPress.
		 *
		 * @param array $schedules Existing registered schedules.
		 * @return array Modified schedules with pro intervals.
		 */
		public static function register_custom_intervals( $schedules ) {
			$custom = array(
				'wp_mcp_ai_every_5_minutes'  => array(
					'interval' => 5 * MINUTE_IN_SECONDS,
					'display'  => __( 'Every 5 Minutes', 'mcp-ai-wpoos-pro' ),
				),
				'wp_mcp_ai_every_15_minutes' => array(
					'interval' => 15 * MINUTE_IN_SECONDS,
					'display'  => __( 'Every 15 Minutes', 'mcp-ai-wpoos-pro' ),
				),
				'wp_mcp_ai_every_30_minutes' => array(
					'interval' => 30 * MINUTE_IN_SECONDS,
					'display'  => __( 'Every 30 Minutes', 'mcp-ai-wpoos-pro' ),
				),
				'wp_mcp_ai_every_2_hours'    => array(
					'interval' => 2 * HOUR_IN_SECONDS,
					'display'  => __( 'Every 2 Hours', 'mcp-ai-wpoos-pro' ),
				),
				'wp_mcp_ai_every_6_hours'    => array(
					'interval' => 6 * HOUR_IN_SECONDS,
					'display'  => __( 'Every 6 Hours', 'mcp-ai-wpoos-pro' ),
				),
				'wp_mcp_ai_every_12_hours'   => array(
					'interval' => 12 * HOUR_IN_SECONDS,
					'display'  => __( 'Every 12 Hours', 'mcp-ai-wpoos-pro' ),
				),
				'wp_mcp_ai_weekly'           => array(
					'interval' => WEEK_IN_SECONDS,
					'display'  => __( 'Once Weekly', 'mcp-ai-wpoos-pro' ),
				),
				'wp_mcp_ai_monthly'          => array(
					'interval' => 30 * DAY_IN_SECONDS,
					'display'  => __( 'Once Monthly (30 days)', 'mcp-ai-wpoos-pro' ),
				),
			);

			foreach ( $custom as $key => $config ) {
				if ( ! isset( $schedules[ $key ] ) ) {
					$schedules[ $key ] = $config;
				}
			}

			return $schedules;
		}

		// -------------------------------------------------------------------------
		// CRUD
		// -------------------------------------------------------------------------

		/**
		 * Create or update a named schedule.
		 *
		 * @param array $data  Schedule data. Required keys depend on schedule_type:
		 *                     - task:              hook (string, required)
		 *                     - workflow:          workflow_steps (array, required)
		 *                     - assistant_run:     assistant_config (array with assistant_id + message, required)
		 *                     - channel_broadcast: broadcast_config (array with message + channels + credentials, required)
		 *                     Optional for all: name, description, schedule, timestamp, enabled, priority, tags,
		 *                     notify_on_failure, notify_email, notify_channels, max_retries, retry_delay.
		 * @param int   $user_id WordPress user performing the action.
		 * @return string|WP_Error Schedule ID on success, WP_Error on failure.
		 */
		public static function create_schedule( array $data, $user_id = 0 ) {
			// Determine schedule type.
			$valid_types   = array( self::TYPE_TASK, self::TYPE_WORKFLOW, self::TYPE_ASSISTANT_RUN, self::TYPE_CHANNEL_BROADCAST, self::TYPE_WORKFLOW_BUILDER );
			$schedule_type = isset( $data['schedule_type'] ) && in_array( $data['schedule_type'], $valid_types, true )
				? $data['schedule_type']
				: self::TYPE_TASK;

			// For tasks, a hook is required. For workflows/assistant_run, we use a synthetic hook.
			if ( self::TYPE_TASK === $schedule_type ) {
				$hook = isset( $data['hook'] ) ? sanitize_key( $data['hook'] ) : '';
				if ( '' === $hook ) {
					return new WP_Error( 'missing_hook', __( 'A hook name is required for task-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}
			} elseif ( self::TYPE_WORKFLOW === $schedule_type ) {
				// Validate workflow steps.
				$workflow_steps = isset( $data['workflow_steps'] ) && is_array( $data['workflow_steps'] )
					? $data['workflow_steps']
					: array();
				if ( empty( $workflow_steps ) ) {
					return new WP_Error( 'missing_workflow_steps', __( 'At least one workflow step is required for workflow-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}
				// Sanitize each step.
				$sanitized_steps = array();
				foreach ( $workflow_steps as $step ) {
					if ( ! is_array( $step ) || empty( $step['tool_slug'] ) ) {
						continue;
					}
					$sanitized_steps[] = array(
						'tool_slug' => sanitize_key( $step['tool_slug'] ),
						'arguments' => isset( $step['arguments'] ) && is_array( $step['arguments'] ) ? $step['arguments'] : array(),
						'label'     => isset( $step['label'] ) ? sanitize_text_field( $step['label'] ) : '',
					);
				}
				if ( empty( $sanitized_steps ) ) {
					return new WP_Error( 'invalid_workflow_steps', __( 'No valid workflow steps were provided.', 'mcp-ai-wpoos-pro' ) );
				}
				$data['workflow_steps'] = $sanitized_steps;
				$hook                   = 'wp_mcp_ai_pro_workflow_run';
			} elseif ( self::TYPE_ASSISTANT_RUN === $schedule_type ) {
				// Validate assistant config.
				$assistant_config = isset( $data['assistant_config'] ) && is_array( $data['assistant_config'] )
					? $data['assistant_config']
					: array();
				if ( empty( $assistant_config['assistant_id'] ) ) {
					return new WP_Error( 'missing_assistant_id', __( 'An assistant_id is required for assistant_run-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}
				if ( empty( $assistant_config['message'] ) ) {
					return new WP_Error( 'missing_assistant_message', __( 'A message is required for assistant_run-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}
				$data['assistant_config'] = array(
					'assistant_id'           => absint( $assistant_config['assistant_id'] ),
					'message'                => sanitize_textarea_field( $assistant_config['message'] ),
					'context'                => isset( $assistant_config['context'] ) && is_array( $assistant_config['context'] )
						? $assistant_config['context']
						: array(),
					'max_agentic_iterations' => isset( $assistant_config['max_agentic_iterations'] )
						? max( 0, absint( $assistant_config['max_agentic_iterations'] ) )
						: 0,
				);
				$hook                     = 'wp_mcp_ai_pro_assistant_run';
			} elseif ( self::TYPE_CHANNEL_BROADCAST === $schedule_type ) {
				// Validate channel broadcast config.
				$broadcast_config = isset( $data['broadcast_config'] ) && is_array( $data['broadcast_config'] )
					? $data['broadcast_config']
					: array();

				if ( empty( $broadcast_config['message'] ) ) {
					return new WP_Error( 'missing_broadcast_message', __( 'A message is required for channel_broadcast-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}
				if ( empty( $broadcast_config['channels'] ) || ! is_array( $broadcast_config['channels'] ) ) {
					return new WP_Error( 'missing_broadcast_channels', __( 'At least one channel is required for channel_broadcast-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}
				if ( empty( $broadcast_config['credentials'] ) || ! is_array( $broadcast_config['credentials'] ) ) {
					return new WP_Error( 'missing_broadcast_credentials', __( 'Channel credentials are required for channel_broadcast-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}

				$allowed_channels = array( 'telegram', 'slack', 'discord', 'teams', 'messenger', 'whatsapp' );
				$sanitized_chans  = array();
				foreach ( $broadcast_config['channels'] as $chan ) {
					$chan = sanitize_key( $chan );
					if ( in_array( $chan, $allowed_channels, true ) ) {
						$sanitized_chans[] = $chan;
					}
				}
				if ( empty( $sanitized_chans ) ) {
					return new WP_Error( 'invalid_broadcast_channels', __( 'No valid channels were provided. Supported: telegram, slack, discord, teams, messenger, whatsapp.', 'mcp-ai-wpoos-pro' ) );
				}

				$data['broadcast_config'] = array(
					'message'     => sanitize_textarea_field( $broadcast_config['message'] ),
					'channels'    => $sanitized_chans,
					'credentials' => $broadcast_config['credentials'],
				);
				$hook                     = 'wp_mcp_ai_pro_channel_broadcast';
			} elseif ( self::TYPE_WORKFLOW_BUILDER === $schedule_type ) {
				// Validate workflow builder reference.
				$workflow_builder_id = isset( $data['workflow_builder_id'] ) ? sanitize_key( $data['workflow_builder_id'] ) : '';
				if ( '' === $workflow_builder_id ) {
					return new WP_Error( 'missing_workflow_builder_id', __( 'A workflow_builder_id is required for workflow_builder-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}
				// Verify the workflow exists in the Pro Workflow Builder option store.
				$saved_workflows = get_option( 'wp_mcp_ai_pro_workflows', array() );
				if ( ! is_array( $saved_workflows ) || ! isset( $saved_workflows[ $workflow_builder_id ] ) ) {
					return new WP_Error( 'workflow_builder_not_found', __( 'The specified Workflow Builder workflow was not found.', 'mcp-ai-wpoos-pro' ) );
				}
				$data['workflow_builder_id'] = $workflow_builder_id;
				$hook                        = 'wp_mcp_ai_pro_workflow_builder_run';
			}

			$schedule = isset( $data['schedule'] ) ? sanitize_key( $data['schedule'] ) : 'single';

			// Validate interval unless single.
			if ( 'single' !== $schedule ) {
				$valid_schedules = array_keys( wp_get_schedules() );
				if ( ! in_array( $schedule, $valid_schedules, true ) ) {
					return new WP_Error(
						'invalid_schedule',
						/* translators: %s: schedule interval slug */
						sprintf( __( 'The schedule interval "%s" is not registered.', 'mcp-ai-wpoos-pro' ), $schedule )
					);
				}
			}

			// Capture current time once for consistent comparisons throughout this method.
			$now       = time();
			$timestamp = isset( $data['timestamp'] ) ? absint( $data['timestamp'] ) : 0;

			// Without an explicit first-run time, one-shot schedules keep the
			// documented 60-second default, while recurring schedules start one
			// full interval from now. Previously every type defaulted to +60 s, so a
			// "daily" schedule fired almost immediately after creation.
			if ( 0 === $timestamp ) {
				if ( 'single' === $schedule ) {
					$timestamp = $now + 60;
				} else {
					$schedules_map = wp_get_schedules();
					$interval      = isset( $schedules_map[ $schedule ]['interval'] ) ? (int) $schedules_map[ $schedule ]['interval'] : 0;
					$timestamp     = $now + max( 60, $interval );
				}
			}

			if ( $timestamp < $now ) {
				return new WP_Error( 'past_timestamp', __( 'Schedule timestamp must be in the future.', 'mcp-ai-wpoos-pro' ) );
			}

			$args        = isset( $data['args'] ) && is_array( $data['args'] ) ? $data['args'] : array();
			$enabled     = isset( $data['enabled'] ) ? (bool) $data['enabled'] : true;
			$priority    = isset( $data['priority'] ) ? max( 1, min( 10, (int) $data['priority'] ) ) : 5;
			$max_retries = isset( $data['max_retries'] ) ? max( 0, min( 5, (int) $data['max_retries'] ) ) : 0;
			$retry_delay = isset( $data['retry_delay'] ) ? max( 60, (int) $data['retry_delay'] ) : 300;
			$name        = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : $hook;
			$description = isset( $data['description'] ) ? sanitize_textarea_field( $data['description'] ) : '';

			$notify       = isset( $data['notify_on_failure'] ) ? (bool) $data['notify_on_failure'] : false;
			$notify_email = isset( $data['notify_email'] ) ? self::normalize_notify_email( $data['notify_email'] ) : get_option( 'admin_email' );

			// Symfony Validator: enforce RFC-compliant emails when a custom address is supplied.
			// Each address in a comma/space/semicolon-separated list is validated
			// individually so multi-recipient lists follow the Result Delivery channel.
			if ( $notify && isset( $data['notify_email'] ) && '' !== $data['notify_email']
				&& class_exists( 'Symfony\Component\Validator\Validation' )
			) {
				$raw_tokens = preg_split( '/[\s,;]+/', (string) $data['notify_email'] );
				$validator  = \Symfony\Component\Validator\Validation::createValidator();
				foreach ( (array) $raw_tokens as $raw_token ) {
					$token = trim( $raw_token );
					if ( '' === $token ) {
						continue;
					}
					$violations = $validator->validate(
						$token,
						array(
							new \Symfony\Component\Validator\Constraints\Email(
								array( 'message' => 'The notify_email "{{ value }}" is not a valid email address.' )
							),
						)
					);
					if ( count( $violations ) > 0 ) {
						return new WP_Error(
							'invalid_notify_email',
							(string) $violations->get( 0 )->getMessage()
						);
					}
				}
			}
			// notify_channels: array of channel slugs (telegram, slack, etc.) to send failure alerts via unified_channel_broadcast.
			$notify_channels = isset( $data['notify_channels'] ) && is_array( $data['notify_channels'] )
				? array_map( 'sanitize_key', $data['notify_channels'] )
				: array();
			// notify_channel_credentials: credentials object keyed by channel slug, passed to unified_channel_broadcast.
			$notify_channel_credentials = isset( $data['notify_channel_credentials'] ) && is_array( $data['notify_channel_credentials'] )
				? $data['notify_channel_credentials']
				: array();
			$tags                       = isset( $data['tags'] ) && is_array( $data['tags'] ) ? array_map( 'sanitize_text_field', $data['tags'] ) : array();
			// result_delivery: unified on-success and on-failure delivery channel configuration.
			$result_delivery = isset( $data['result_delivery'] ) && is_array( $data['result_delivery'] )
				? self::sanitize_result_delivery( $data['result_delivery'] )
				: self::get_default_result_delivery();

			// timeout: maximum execution time in seconds (0 = no limit). Industry-standard safeguard against hung tasks.
			$timeout = isset( $data['timeout'] ) ? max( 0, (int) $data['timeout'] ) : 0;

			// callback_url: external webhook URL that receives a POST with run results on completion/failure.
			// Validate with filter_var() rather than wp_http_validate_url() because
			// the latter performs DNS resolution, which fails for intranet hosts and
			// in CI/test environments where DNS is unavailable.
			$callback_url = isset( $data['callback_url'] ) ? esc_url_raw( $data['callback_url'] ) : '';
			if ( $callback_url && ! filter_var( $callback_url, FILTER_VALIDATE_URL ) ) {
				return new WP_Error( 'invalid_callback_url', __( 'The callback URL is not a valid HTTP(S) URL.', 'mcp-ai-wpoos-pro' ) );
			}
			$callback_secret = isset( $data['callback_secret'] ) ? sanitize_text_field( $data['callback_secret'] ) : '';

			// Display / widget binding fields — power the Scheduled Result block/widget.
			$display_fields = self::sanitize_display_fields( isset( $data['display'] ) && is_array( $data['display'] ) ? $data['display'] : array() );

			// Use a unique ID that incorporates schedule type for workflow/assistant to avoid collisions.
			$id_key      = self::TYPE_TASK === $schedule_type
				? array(
					'hook' => $hook,
					'args' => $args,
				)
				: array(
					'type' => $schedule_type,
					'name' => $name,
					'ts'   => $timestamp,
				);
			$schedule_id = md5( wp_json_encode( $id_key ) );

			$existing = self::get_schedule( $schedule_id );

			$record = array(
				'id'                         => $schedule_id,
				'name'                       => $name,
				'description'                => $description,
				'schedule_type'              => $schedule_type,
				'hook'                       => $hook,
				'args'                       => $args,
				'workflow_steps'             => isset( $data['workflow_steps'] ) ? $data['workflow_steps'] : array(),
				'assistant_config'           => isset( $data['assistant_config'] ) ? $data['assistant_config'] : array(),
				'broadcast_config'           => isset( $data['broadcast_config'] ) ? $data['broadcast_config'] : array(),
				'workflow_builder_id'        => isset( $data['workflow_builder_id'] ) ? $data['workflow_builder_id'] : '',
				'display'                    => $display_fields,
				'schedule'                   => $schedule,
				'timestamp'                  => $timestamp,
				'enabled'                    => $enabled,
				'priority'                   => $priority,
				'tags'                       => $tags,
				'timeout'                    => $timeout,
				'callback_url'               => $callback_url,
				'callback_secret'            => $callback_secret,
				'notify_on_failure'          => $notify,
				'notify_email'               => $notify_email,
				'notify_channels'            => $notify_channels,
				'notify_channel_credentials' => $notify_channel_credentials,
				'result_delivery'            => $result_delivery,
				'max_retries'                => $max_retries,
				'retry_delay'                => $retry_delay,
				'retry_count'                => 0,
				'last_run_status'            => $existing ? $existing['last_run_status'] : 'never',
				'last_run_time'              => $existing ? $existing['last_run_time'] : 0,
				'last_run_duration'          => $existing ? $existing['last_run_duration'] : 0,
				'last_error'                 => $existing ? $existing['last_error'] : '',
				'run_count'                  => $existing ? $existing['run_count'] : 0,
				'created_at'                 => $existing ? $existing['created_at'] : time(),
				'created_by'                 => $existing ? $existing['created_by'] : (int) $user_id,
				'updated_at'                 => time(),
				'updated_by'                 => (int) $user_id,
			);

			// Unschedule any existing WP cron event for this schedule.
			self::unschedule_wp_cron( $schedule_id );

			// Schedule the new WP cron event if enabled.
			if ( $enabled ) {
				$scheduled = self::schedule_wp_cron( $schedule_id, $schedule, $timestamp );
				if ( is_wp_error( $scheduled ) ) {
					return $scheduled;
				}
			}

			$schedules                 = self::load_schedules();
			$schedules[ $schedule_id ] = $record;
			self::save_schedules( $schedules );

			if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
				WP_MCP_AI_Logger::log_event(
					'schedule_run',
					'Pro schedule created: ' . $name,
					array(
						'event'       => 'schedule_created',
						'schedule_id' => $schedule_id,
						'hook'        => $hook,
						'schedule'    => $schedule,
						'enabled'     => $enabled,
						'user_id'     => $user_id,
					)
				);
			}

			return $schedule_id;
		}

		/**
		 * Normalize the legacy notify_email field into a canonical recipient list.
		 *
		 * Reuses the Result Delivery service's multi-recipient normalizer when
		 * the service class is loaded, falling back to the legacy single-address
		 * sanitize_email() otherwise. Duplicate addresses are removed.
		 *
		 * @since 1.2.2
		 *
		 * @param string $value Raw notify_email value.
		 * @return string Canonical comma-separated recipient list.
		 */
		private static function normalize_notify_email( $value ) {
			if ( class_exists( 'WP_MCP_AI_Result_Delivery_Service' ) ) {
				return WP_MCP_AI_Result_Delivery_Service::sanitize_email_recipients( $value );
			}

			return sanitize_email( $value );
		}

		/**
		 * Update an existing named schedule.
		 *
		 * @param string $schedule_id Schedule ID to update.
		 * @param array  $data        Fields to update.
		 * @param int    $user_id     WordPress user performing the action.
		 * @return bool|WP_Error True on success, WP_Error on failure.
		 */
		public static function update_schedule( $schedule_id, array $data, $user_id = 0 ) {
			$schedule_id = (string) $schedule_id;
			$existing    = self::get_schedule( $schedule_id );

			if ( ! $existing ) {
				return new WP_Error(
					'not_found',
					/* translators: %s: schedule ID */
					sprintf( __( 'Schedule "%s" not found.', 'mcp-ai-wpoos-pro' ), $schedule_id )
				);
			}

			// Merge updated fields.
			$updated = $existing;

			if ( isset( $data['name'] ) ) {
				$updated['name'] = sanitize_text_field( $data['name'] );
			}
			if ( isset( $data['description'] ) ) {
				$updated['description'] = sanitize_textarea_field( $data['description'] );
			}
			if ( isset( $data['enabled'] ) ) {
				$updated['enabled'] = (bool) $data['enabled'];
			}
			if ( isset( $data['priority'] ) ) {
				$updated['priority'] = max( 1, min( 10, (int) $data['priority'] ) );
			}
			if ( isset( $data['tags'] ) && is_array( $data['tags'] ) ) {
				$updated['tags'] = array_map( 'sanitize_text_field', $data['tags'] );
			}
			if ( isset( $data['notify_on_failure'] ) ) {
				$updated['notify_on_failure'] = (bool) $data['notify_on_failure'];
			}
			if ( isset( $data['notify_email'] ) ) {
				$updated['notify_email'] = self::normalize_notify_email( $data['notify_email'] );
			}
			if ( isset( $data['notify_channels'] ) && is_array( $data['notify_channels'] ) ) {
				$updated['notify_channels'] = array_map( 'sanitize_key', $data['notify_channels'] );
			}
			if ( isset( $data['notify_channel_credentials'] ) && is_array( $data['notify_channel_credentials'] ) ) {
				$updated['notify_channel_credentials'] = $data['notify_channel_credentials'];
			}
			if ( isset( $data['broadcast_config'] ) && is_array( $data['broadcast_config'] ) ) {
				// Allow updating the broadcast message / channels in update_schedule.
				$updated['broadcast_config'] = $data['broadcast_config'];
			}
			if ( isset( $data['workflow_steps'] ) && is_array( $data['workflow_steps'] ) ) {
				// Workflow steps replace the existing ordered tool chain — the
				// same semantics as create_schedule — so step arguments can be
				// corrected in place instead of recreating the schedule.
				if ( self::TYPE_WORKFLOW !== ( isset( $existing['schedule_type'] ) ? $existing['schedule_type'] : '' ) ) {
					return new WP_Error( 'invalid_schedule_type', __( 'workflow_steps can only be updated on workflow-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}

				$sanitized_steps = array();
				foreach ( $data['workflow_steps'] as $step ) {
					if ( ! is_array( $step ) || empty( $step['tool_slug'] ) ) {
						continue;
					}
					$sanitized_steps[] = array(
						'tool_slug' => sanitize_key( $step['tool_slug'] ),
						'arguments' => isset( $step['arguments'] ) && is_array( $step['arguments'] ) ? $step['arguments'] : array(),
						'label'     => isset( $step['label'] ) ? sanitize_text_field( $step['label'] ) : '',
					);
				}
				if ( empty( $sanitized_steps ) ) {
					return new WP_Error( 'invalid_workflow_steps', __( 'No valid workflow steps were provided.', 'mcp-ai-wpoos-pro' ) );
				}
				$updated['workflow_steps'] = $sanitized_steps;
			}
			if ( isset( $data['assistant_config'] ) && is_array( $data['assistant_config'] ) ) {
				// Merge with the stored config so fields not exposed in the edit modal
				// (context, max_agentic_iterations) survive partial updates.
				$stored_config    = isset( $existing['assistant_config'] ) && is_array( $existing['assistant_config'] )
					? $existing['assistant_config']
					: array();
				$assistant_config = array_merge( $stored_config, $data['assistant_config'] );

				if ( empty( $assistant_config['assistant_id'] ) ) {
					return new WP_Error( 'missing_assistant_id', __( 'An assistant_id is required for assistant_run-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}
				if ( empty( $assistant_config['message'] ) ) {
					return new WP_Error( 'missing_assistant_message', __( 'A message is required for assistant_run-type schedules.', 'mcp-ai-wpoos-pro' ) );
				}

				$updated['assistant_config'] = array(
					'assistant_id'           => max( 0, absint( $assistant_config['assistant_id'] ) ),
					'message'                => sanitize_textarea_field( $assistant_config['message'] ),
					'context'                => isset( $assistant_config['context'] ) && is_array( $assistant_config['context'] )
						? $assistant_config['context']
						: array(),
					'max_agentic_iterations' => isset( $assistant_config['max_agentic_iterations'] )
						? max( 0, absint( $assistant_config['max_agentic_iterations'] ) )
						: 0,
				);
			}
			if ( isset( $data['max_retries'] ) ) {
				$updated['max_retries'] = max( 0, min( 5, (int) $data['max_retries'] ) );
			}
			if ( isset( $data['retry_delay'] ) ) {
				$updated['retry_delay'] = max( 60, (int) $data['retry_delay'] );
			}
			if ( isset( $data['timeout'] ) ) {
				$updated['timeout'] = max( 0, (int) $data['timeout'] );
			}
			if ( isset( $data['callback_url'] ) ) {
				$url = esc_url_raw( $data['callback_url'] );
				if ( '' !== $url && ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
					return new WP_Error( 'invalid_callback_url', __( 'The callback URL is not a valid HTTP(S) URL.', 'mcp-ai-wpoos-pro' ) );
				}
				$updated['callback_url'] = $url;
			}
			if ( isset( $data['callback_secret'] ) ) {
				$updated['callback_secret'] = sanitize_text_field( $data['callback_secret'] );
			}
			if ( isset( $data['display'] ) && is_array( $data['display'] ) ) {
				$existing_display   = isset( $existing['display'] ) && is_array( $existing['display'] ) ? $existing['display'] : array();
				$updated['display'] = self::sanitize_display_fields( array_merge( $existing_display, $data['display'] ) );
			}
			if ( isset( $data['result_delivery'] ) && is_array( $data['result_delivery'] ) ) {
				$existing_rd                = isset( $existing['result_delivery'] ) && is_array( $existing['result_delivery'] )
					? $existing['result_delivery']
					: self::get_default_result_delivery();
				$updated['result_delivery'] = self::sanitize_result_delivery( array_replace_recursive( $existing_rd, $data['result_delivery'] ) );
			}
			if ( isset( $data['schedule'] ) ) {
				$new_schedule = sanitize_key( $data['schedule'] );
				if ( 'single' !== $new_schedule ) {
					$valid = array_keys( wp_get_schedules() );
					if ( ! in_array( $new_schedule, $valid, true ) ) {
						return new WP_Error(
							'invalid_schedule',
							/* translators: %s: schedule interval slug */
							sprintf( __( 'The schedule interval "%s" is not registered.', 'mcp-ai-wpoos-pro' ), $new_schedule )
						);
					}
				}
				$updated['schedule'] = $new_schedule;
			}
			if ( isset( $data['timestamp'] ) ) {
				$ts = absint( $data['timestamp'] );
				if ( $ts < time() ) {
					return new WP_Error( 'past_timestamp', __( 'Schedule timestamp must be in the future.', 'mcp-ai-wpoos-pro' ) );
				}
				$updated['timestamp'] = $ts;
			}

			$updated['updated_at'] = time();
			$updated['updated_by'] = (int) $user_id;

			// Re-schedule WP cron — but only when the timing actually changed.
			// WP cron runs events whose timestamp has already passed on the very
			// next spawn, so re-scheduling with the stored (stale) timestamp made
			// a plain edit-and-save re-trigger the schedule immediately.
			$now = time();

			if ( empty( $updated['enabled'] ) ) {
				self::unschedule_wp_cron( $schedule_id );
			} else {
				$timestamp_provided = isset( $data['timestamp'] );
				$interval_changed   = isset( $data['schedule'] ) && (string) $updated['schedule'] !== (string) $existing['schedule'];
				$turning_on         = empty( $existing['enabled'] );
				$had_event          = (bool) wp_next_scheduled( self::DISPATCH_HOOK, array( (string) $schedule_id ) );

				if ( $timestamp_provided || $interval_changed || $turning_on || ! $had_event ) {
					self::unschedule_wp_cron( $schedule_id );

					if ( $timestamp_provided ) {
						// Explicit first-run time (already validated as future above).
						$ts = (int) $updated['timestamp'];
					} elseif ( 'single' === (string) $updated['schedule'] && (int) $updated['run_count'] > 0 && ! $turning_on ) {
						// A consumed one-shot must not be re-armed by a metadata-only save.
						$ts = 0;
					} else {
						$schedules_map = wp_get_schedules();
						$interval      = isset( $schedules_map[ $updated['schedule'] ]['interval'] ) ? (int) $schedules_map[ $updated['schedule'] ]['interval'] : 0;
						$ts            = $now + max( 60, $interval );
					}

					if ( $ts > 0 ) {
						$scheduled = self::schedule_wp_cron( $schedule_id, $updated['schedule'], $ts );
						if ( is_wp_error( $scheduled ) ) {
							return $scheduled;
						}
					}
				}
			}

			$schedules                 = self::load_schedules();
			$schedules[ $schedule_id ] = $updated;
			self::save_schedules( $schedules );

			return true;
		}

		/**
		 * Delete a named schedule and its WP cron event.
		 *
		 * @param string $schedule_id Schedule ID to remove.
		 * @return bool Whether the schedule was found and removed.
		 */
		public static function delete_schedule( $schedule_id ) {
			$schedule_id = (string) $schedule_id;
			$schedules   = self::load_schedules();

			if ( ! isset( $schedules[ $schedule_id ] ) ) {
				return false;
			}

			self::unschedule_wp_cron( $schedule_id );

			unset( $schedules[ $schedule_id ] );
			self::save_schedules( $schedules );

			// Clean up history.
			$history = self::load_history();
			unset( $history[ $schedule_id ] );
			self::save_history( $history );

			if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
				WP_MCP_AI_Logger::log_event( 'schedule_run', 'Pro schedule deleted: ' . $schedule_id, array( 'event' => 'schedule_deleted' ) );
			}

			return true;
		}

		/**
		 * Get a single named schedule by ID.
		 *
		 * @param string $schedule_id Schedule ID.
		 * @return array|null Schedule record or null if not found.
		 */
		public static function get_schedule( $schedule_id ) {
			$schedules = self::load_schedules();
			$id        = (string) $schedule_id;
			return isset( $schedules[ $id ] ) ? $schedules[ $id ] : null;
		}

		/**
		 * Get all named schedules.
		 *
		 * @param array $filters Optional. 'enabled' (bool), 'tag' (string), 'hook' (string).
		 * @return array Keyed by schedule ID.
		 */
		public static function get_schedules( array $filters = array() ) {
			$schedules = self::load_schedules();

			if ( isset( $filters['enabled'] ) ) {
				$want_enabled = (bool) $filters['enabled'];
				$schedules    = array_filter(
					$schedules,
					function ( $s ) use ( $want_enabled ) {
						return (bool) $s['enabled'] === $want_enabled;
					}
				);
			}

			if ( ! empty( $filters['tag'] ) ) {
				$tag       = sanitize_text_field( $filters['tag'] );
				$schedules = array_filter(
					$schedules,
					function ( $s ) use ( $tag ) {
						return in_array( $tag, (array) $s['tags'], true );
					}
				);
			}

			if ( ! empty( $filters['hook'] ) ) {
				$hook      = sanitize_key( $filters['hook'] );
				$schedules = array_filter(
					$schedules,
					function ( $s ) use ( $hook ) {
						return $s['hook'] === $hook;
					}
				);
			}

			// Sort by priority (lower number = higher priority) then by name.
			uasort(
				$schedules,
				function ( $a, $b ) {
					$pa = isset( $a['priority'] ) ? (int) $a['priority'] : 5;
					$pb = isset( $b['priority'] ) ? (int) $b['priority'] : 5;
					if ( $pa !== $pb ) {
						return $pa - $pb;
					}
					return strcmp( (string) $a['name'], (string) $b['name'] );
				}
			);

			return $schedules;
		}

		/**
		 * Toggle a schedule's enabled state.
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param bool   $enabled     Whether the schedule should be enabled.
		 * @param int    $user_id     User performing the action.
		 * @return bool|WP_Error True on success, WP_Error on failure.
		 */
		public static function toggle_schedule( $schedule_id, $enabled, $user_id = 0 ) {
			return self::update_schedule( $schedule_id, array( 'enabled' => $enabled ), $user_id );
		}

		/**
		 * Manually trigger a named schedule and wait for it to finish.
		 *
		 * This is the *synchronous* execution primitive. It is correct for callers
		 * that own their own time budget (WP-CLI, the MCP tool layer, slash
		 * commands) but must never be called from a browser request: workflow and
		 * assistant schedules make provider round trips that routinely outlive the
		 * ~100 s edge timeout enforced by Cloudflare and similar proxies, which
		 * surfaces to the user as an HTTP 524 while the PHP worker happily keeps
		 * running in the background. Browser entry points should call
		 * {@see self::trigger_now_async()} instead.
		 *
		 * @param string $schedule_id Schedule ID to trigger.
		 * @param int    $user_id     User performing the action.
		 * @return bool|WP_Error True on success, WP_Error on failure.
		 */
		public static function trigger_now( $schedule_id, $user_id = 0 ) {
			$schedule = self::get_schedule( $schedule_id );

			if ( ! $schedule ) {
				return new WP_Error(
					'not_found',
					/* translators: %s: schedule ID */
					sprintf( __( 'Schedule "%s" not found.', 'mcp-ai-wpoos-pro' ), $schedule_id )
				);
			}

			if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
				WP_MCP_AI_Logger::log_event(
					'schedule_run',
					'Pro schedule manually triggered: ' . $schedule['name'],
					array(
						'event'       => 'schedule_triggered',
						'schedule_id' => $schedule_id,
						'user_id'     => $user_id,
					)
				);
			}

			$run_id = self::begin_run( $schedule_id, $user_id, 'manual' );

			return self::dispatch( $schedule_id, $run_id );
		}

		/**
		 * Enqueue a schedule run and return immediately.
		 *
		 * Implements the standard `validate → enqueue → return a handle → poll for
		 * status` contract for long-running work:
		 *
		 * 1. Validate the schedule exists and is enabled.
		 * 2. Refuse a second concurrent run (idempotency — two clicks must not
		 *    start two overlapping workflow executions).
		 * 3. Open a `pending` history record so the UI has something to poll.
		 * 4. Hand the work to Action Scheduler, falling back to a WP-Cron
		 *    single event when Action Scheduler is unavailable.
		 *
		 * The caller gets the run ID back in milliseconds and follows progress via
		 * {@see self::get_run()}.
		 *
		 * @since 1.2.8
		 *
		 * @param string $schedule_id Schedule ID to trigger.
		 * @param int    $user_id     User performing the action.
		 * @return array|WP_Error {
		 *     @type bool   $queued      Always true on success.
		 *     @type string $run_id      Identifier for the enqueued run.
		 *     @type string $schedule_id Schedule ID the run belongs to.
		 *     @type string $backend     `action-scheduler` or `wp-cron`.
		 *     @type string $message     Human-readable status message.
		 * }
		 */
		public static function trigger_now_async( $schedule_id, $user_id = 0 ) {
			$schedule_id = (string) $schedule_id;
			$schedule    = self::get_schedule( $schedule_id );

			if ( ! $schedule ) {
				return new WP_Error(
					'not_found',
					/* translators: %s: schedule ID */
					sprintf( __( 'Schedule "%s" not found.', 'mcp-ai-wpoos-pro' ), $schedule_id ),
					array( 'status' => 404 )
				);
			}

			if ( empty( $schedule['enabled'] ) ) {
				return new WP_Error(
					'schedule_disabled',
					/* translators: %s: schedule name */
					sprintf( __( 'Schedule "%s" is disabled. Enable it before running it.', 'mcp-ai-wpoos-pro' ), $schedule['name'] ),
					array( 'status' => 409 )
				);
			}

			// get_active_run() enforces the lease: it reaps an expired record and
			// returns null, so a worker killed mid-run cannot hold this schedule
			// hostage for the full stale window.
			$active = self::get_active_run( $schedule_id );
			if ( $active ) {
				return new WP_Error(
					'schedule_already_running',
					/* translators: 1: schedule name, 2: run ID */
					sprintf(
						__( 'Schedule "%1$s" is already running (run %2$s). Wait for it to finish or check its history.', 'mcp-ai-wpoos-pro' ),
						$schedule['name'],
						isset( $active['run_id'] ) ? $active['run_id'] : ''
					),
					array( 'status' => 409 )
				);
			}

			$run_id = self::begin_run( $schedule_id, $user_id, 'manual' );

			if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
				WP_MCP_AI_Logger::log_event(
					'schedule_run',
					'Pro schedule queued for background run: ' . $schedule['name'],
					array(
						'event'       => 'schedule_queued',
						'schedule_id' => $schedule_id,
						'run_id'      => $run_id,
						'user_id'     => $user_id,
					)
				);
			}

			$backend = self::enqueue_run( $schedule_id, $run_id );

			if ( is_wp_error( $backend ) ) {
				// Nothing will close the record we just opened — do it here so a
				// failed enqueue does not block the schedule forever.
				self::record_run( $schedule_id, false, 0, $backend->get_error_message(), array( 'type' => $schedule['schedule_type'] ), $run_id );

				return $backend;
			}

			return array(
				'queued'      => true,
				'run_id'      => $run_id,
				'schedule_id' => $schedule_id,
				'backend'     => $backend,
				'message'     => sprintf(
					/* translators: %s: schedule name */
					__( 'Schedule "%s" queued. It is running in the background; the run history updates when it finishes.', 'mcp-ai-wpoos-pro' ),
					$schedule['name']
				),
			);
		}

		/**
		 * Hand a run to a background executor.
		 *
		 * Prefers Action Scheduler (queue semantics, retries, its own admin UI).
		 * Falls back to a WP-Cron single event spawned immediately, which is not as
		 * robust but keeps the feature working on sites that do not load
		 * WooCommerce / Action Scheduler.
		 *
		 * @since 1.2.8
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param string $run_id      Run identifier.
		 * @return string|WP_Error Backend name on success, WP_Error on failure.
		 */
		protected static function enqueue_run( $schedule_id, $run_id ) {
			$args = array( (string) $schedule_id, (string) $run_id );

			/**
			 * Filter the queue backend used for a background run.
			 *
			 * Return `wp-cron` to bypass Action Scheduler on sites where its tables
			 * are missing or its queue is backed up, or a WP_Error to fail the
			 * enqueue outright (the caller closes the run record and surfaces the
			 * error). Return null to auto-select.
			 *
			 * @since 1.2.8
			 *
			 * @param null|string|WP_Error $backend     Null to auto-select.
			 * @param string               $schedule_id Schedule ID.
			 * @param string               $run_id      Run identifier.
			 */
			$forced = apply_filters( 'wp_mcp_ai_pro_schedule_run_backend', null, $schedule_id, $run_id );

			if ( is_wp_error( $forced ) ) {
				return $forced;
			}

			$allow_action_scheduler = ( 'wp-cron' !== $forced );

			if ( $allow_action_scheduler && function_exists( 'as_enqueue_async_action' ) ) {
				$as_error = '';

				/**
				 * Filter whether Action Scheduler's async request runner may execute a
				 * queued run.
				 *
				 * AS spawns that runner on `shutdown` of whichever request stored the
				 * action, so a long run inherits that request's `max_execution_time`
				 * even though the run's own ceiling is the dispatch timeout. On hosts
				 * that cap the web SAPI below the loop budget and forbid
				 * `set_time_limit()` the worker is killed mid-loop and the run is
				 * recorded as a timeout. Returning false leaves the action to the
				 * regular queue runner — the system cron on a managed host — which is
				 * not bound by the web script limit.
				 *
				 * Default true. The loop raises its own time limit first, so this is the
				 * fallback for hosts where that call is blocked.
				 *
				 * @since 1.2.27
				 *
				 * @param bool   $allow       Whether the async runner may claim the run.
				 * @param string $schedule_id Schedule ID.
				 * @param string $run_id      Run identifier.
				 */
				$allow_async_runner = (bool) apply_filters( 'wp_mcp_ai_pro_schedule_allow_async_runner', true, $schedule_id, $run_id );

				if ( ! $allow_async_runner ) {
					// init() registers this site-wide for unconditional opt-outs;
					// re-adding here covers filters registered after init.
					add_filter( 'action_scheduler_allow_async_request_runner', '__return_false', 99 );
				}

				try {
					$action_id = as_enqueue_async_action( self::DISPATCH_HOOK, $args, self::AS_GROUP );
					if ( ! empty( $action_id ) ) {
						return 'action-scheduler';
					}

					$as_error = __( 'Action Scheduler refused to queue the run.', 'mcp-ai-wpoos-pro' );
				} catch ( \Throwable $e ) {
					$as_error = $e->getMessage();
				}

				// Action Scheduler is loaded but unusable — typically because its
				// tables were never created (a WooCommerce install that was cloned,
				// or a plugin that only shims the AS functions). Degrade to WP-Cron
				// instead of failing a run the user explicitly asked for.
				self::debug_log( '[enqueue_run] Action Scheduler unusable (' . $as_error . '); falling back to WP-Cron.' );
			}

			$scheduled = wp_schedule_single_event( time(), self::DISPATCH_HOOK, $args );

			if ( false === $scheduled || is_wp_error( $scheduled ) ) {
				return new WP_Error(
					'cron_enqueue_failed',
					__( 'Could not schedule the background run. WP-Cron may be disabled.', 'mcp-ai-wpoos-pro' )
				);
			}

			// Non-blocking: spin WP-Cron in a separate request rather than
			// waiting for the next page load to trigger it.
			if ( function_exists( 'spawn_cron' ) ) {
				spawn_cron();
			}

			return 'wp-cron';
		}

		// -------------------------------------------------------------------------
		// Run lifecycle
		// -------------------------------------------------------------------------

		/**
		 * Generate a run identifier.
		 *
		 * @since 1.2.8
		 *
		 * @return string 12-character hex run ID.
		 */
		protected static function new_run_id() {
			return substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 12 );
		}

		/**
		 * Open a run record before execution starts.
		 *
		 * Writing the record up front is what makes the run observable: the UI can
		 * render `Pending`/`Running` immediately instead of showing nothing until
		 * the worker either finishes or is killed.
		 *
		 * @since 1.2.8
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param int    $user_id     User who initiated the run (0 for cron).
		 * @param string $trigger     One of `manual`, `cron`, `retry`.
		 * @return string The new run ID.
		 */
		public static function begin_run( $schedule_id, $user_id = 0, $trigger = 'cron' ) {
			$schedule_id = (string) $schedule_id;
			$run_id      = self::new_run_id();
			$history     = self::load_history();

			if ( ! isset( $history[ $schedule_id ] ) || ! is_array( $history[ $schedule_id ] ) ) {
				$history[ $schedule_id ] = array();
			}

			$schedule = self::get_schedule( $schedule_id );

			$history[ $schedule_id ][] = array(
				'run_id'       => $run_id,
				'status'       => 'pending',
				'start_time'   => time(),
				'duration'     => 0,
				'error'        => '',
				'trigger'      => $trigger,
				'user_id'      => (int) $user_id,
				'heartbeat_at' => time(),
				'lease_until'  => time() + self::RUN_PENDING_LEASE_TTL,
				'action_log'   => array(
					'type' => $schedule && isset( $schedule['schedule_type'] ) ? $schedule['schedule_type'] : self::TYPE_TASK,
				),
			);

			if ( count( $history[ $schedule_id ] ) > self::MAX_HISTORY_PER_SCHEDULE ) {
				$history[ $schedule_id ] = array_slice( $history[ $schedule_id ], - self::MAX_HISTORY_PER_SCHEDULE );
			}

			self::save_history( $history );

			$schedules = self::load_schedules();
			if ( isset( $schedules[ $schedule_id ] ) ) {
				$schedules[ $schedule_id ]['last_run_status'] = 'pending';
				$schedules[ $schedule_id ]['last_run_id']     = $run_id;
				$schedules[ $schedule_id ]['last_run_time']   = time();
				self::save_schedules( $schedules );
			}

			return $run_id;
		}

		/**
		 * Flip a run from `pending` to `running` once the worker picks it up.
		 *
		 * @since 1.2.8
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param string $run_id      Run identifier.
		 * @param string $status      Target status (`running` or `pending`).
		 */
		protected static function set_run_status( $schedule_id, $run_id, $status ) {
			if ( '' === (string) $run_id ) {
				return;
			}

			$history = self::load_history();
			$id      = (string) $schedule_id;

			if ( ! isset( $history[ $id ] ) || ! is_array( $history[ $id ] ) ) {
				return;
			}

			foreach ( $history[ $id ] as $index => $entry ) {
				if ( isset( $entry['run_id'] ) && (string) $entry['run_id'] === (string) $run_id ) {
					$history[ $id ][ $index ]['status'] = $status;

					// A run that is now executing holds the short lease the agentic
					// loop renews; a queued run keeps the longer pending lease.
					if ( 'running' === $status ) {
						$history[ $id ][ $index ]['heartbeat_at'] = time();
						$history[ $id ][ $index ]['lease_until']  = time() + self::RUN_LEASE_TTL;
					}

					self::save_history( $history );
					return;
				}
			}
		}

		/**
		 * Renew the lease on an in-flight run.
		 *
		 * The agentic loop fires `wp_mcp_ai_agentic_iteration_complete` after every
		 * iteration, which is proof that the worker is alive. Pushing `lease_until`
		 * forward turns the fixed 900 s clock into a liveness signal: a run that is
		 * still working keeps its lock, and one whose worker was killed releases it
		 * within {@see self::RUN_LEASE_TTL} instead of fifteen minutes.
		 *
		 * Writes are throttled to {@see self::RUN_HEARTBEAT_INTERVAL} so a fast loop
		 * cannot rewrite the history option on every iteration. A run that has already
		 * been closed (finished, failed, reaped by another process) is left alone —
		 * a late heartbeat must never resurrect a terminal record.
		 *
		 * @since 1.2.27
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param string $run_id      Run identifier.
		 * @return void
		 */
		protected static function heartbeat( $schedule_id, $run_id ) {
			static $last_written = array();

			$schedule_id = (string) $schedule_id;
			$run_id      = (string) $run_id;

			if ( '' === $run_id ) {
				return;
			}

			$key = $schedule_id . '|' . $run_id;
			$now = time();

			if ( isset( $last_written[ $key ] ) && ( $now - (int) $last_written[ $key ] ) < self::RUN_HEARTBEAT_INTERVAL ) {
				return;
			}

			$history = self::load_history();

			if ( ! isset( $history[ $schedule_id ] ) || ! is_array( $history[ $schedule_id ] ) ) {
				return;
			}

			foreach ( $history[ $schedule_id ] as $index => $entry ) {
				if ( ! isset( $entry['run_id'] ) || (string) $entry['run_id'] !== $run_id ) {
					continue;
				}

				$status = isset( $entry['status'] ) ? (string) $entry['status'] : '';

				if ( ! in_array( $status, array( 'pending', 'running' ), true ) ) {
					return;
				}

				$history[ $schedule_id ][ $index ]['heartbeat_at'] = $now;
				$history[ $schedule_id ][ $index ]['lease_until']  = $now + self::RUN_LEASE_TTL;

				self::save_history( $history );

				$last_written[ $key ] = $now;
				return;
			}
		}

		/**
		 * Fetch a single run record.
		 *
		 * Used by the status-poller so the UI can follow one specific run instead
		 * of re-reading (and re-sorting) the whole history on every tick.
		 *
		 * @since 1.2.8
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param string $run_id      Run identifier.
		 * @return array|null Run record, or null when not found.
		 */
		public static function get_run( $schedule_id, $run_id ) {
			$history = self::load_history();
			$id      = (string) $schedule_id;

			if ( ! isset( $history[ $id ] ) || ! is_array( $history[ $id ] ) ) {
				return null;
			}

			foreach ( $history[ $id ] as $entry ) {
				if ( isset( $entry['run_id'] ) && (string) $entry['run_id'] === (string) $run_id ) {
					return $entry;
				}
			}

			return null;
		}

		/**
		 * Whether a run record has outlived its lease.
		 *
		 * A lease is the worker's heartbeat: it is renewed from the agentic loop
		 * while the run is making progress. Once it lapses the worker is presumed
		 * gone, so the next trigger may start a fresh run instead of waiting out a
		 * fixed clock. Records written before leases existed fall back to
		 * {@see self::RUN_STALE_AFTER}.
		 *
		 * @since 1.2.27
		 *
		 * @param array $entry Run record.
		 * @param int   $now   Unix time to evaluate at.
		 * @return bool True when the run should be considered abandoned.
		 */
		protected static function is_run_expired( array $entry, $now ) {
			$lease = isset( $entry['lease_until'] ) ? (int) $entry['lease_until'] : 0;

			if ( $lease > 0 ) {
				return (int) $now > $lease;
			}

			$started = isset( $entry['start_time'] ) ? (int) $entry['start_time'] : 0;

			if ( $started <= 0 ) {
				return true;
			}

			return ( (int) $now - $started ) > self::RUN_STALE_AFTER;
		}

		/**
		 * Return the run currently in flight for a schedule, if any.
		 *
		 * Stale records are ignored (and reaped) so a worker killed by a fatal
		 * error cannot permanently block the schedule with an eternal `pending`.
		 *
		 * @since 1.2.8
		 *
		 * @param string $schedule_id Schedule ID.
		 * @return array|null Active run record, or null.
		 */
		public static function get_active_run( $schedule_id ) {
			$history = self::load_history();
			$id      = (string) $schedule_id;

			if ( ! isset( $history[ $id ] ) || ! is_array( $history[ $id ] ) ) {
				return null;
			}

			// Newest first, then stop at the first terminal record.
			foreach ( array_reverse( $history[ $id ] ) as $entry ) {
				$status = isset( $entry['status'] ) ? (string) $entry['status'] : '';

				if ( ! in_array( $status, array( 'pending', 'running' ), true ) ) {
					return null;
				}

				if ( self::is_run_expired( $entry, time() ) ) {
					// The holder is gone: close the record now so the trigger that
					// called us is not refused on behalf of a dead worker, and so the
					// run surfaces in history as `timeout` rather than disappearing.
					self::reap_stale_runs( $schedule_id );

					if ( isset( $entry['run_id'] ) ) {
						self::debug_log(
							sprintf(
								'[lease] Released expired run %s for schedule %s',
								(string) $entry['run_id'],
								$schedule_id
							)
						);
					}

					return null;
				}

				return $entry;
			}

			return null;
		}

		/**
		 * Mark abandoned `pending`/`running` runs as `timeout`.
		 *
		 * @since 1.2.8
		 *
		 * @param string $schedule_id Optional. Restrict to one schedule.
		 * @return int Number of runs reaped.
		 */
		public static function reap_stale_runs( $schedule_id = '' ) {
			// The fleet-wide sweep runs on `init`, so throttle it. A targeted sweep
			// (one schedule) is cheap and is used on the trigger/poll hot path,
			// where correctness matters more than the extra read.
			if ( '' === (string) $schedule_id ) {
				if ( get_transient( 'wp_mcp_ai_pro_sm_reap_lock' ) ) {
					return 0;
				}
				set_transient( 'wp_mcp_ai_pro_sm_reap_lock', 1, 5 * MINUTE_IN_SECONDS );
			}

			$history = self::load_history();
			$now     = time();
			$reaped  = 0;
			$touched = false;

			$reap_message = sprintf(
				/* translators: %d: minutes */
				__( 'Run did not report a result within %d minutes and was marked as timed out. The worker may have been killed by a fatal error, a PHP time limit, or a gateway timeout.', 'mcp-ai-wpoos-pro' ),
				(int) round( self::RUN_STALE_AFTER / 60 )
			);

			$lease_message = __( 'Run stopped reporting progress and was marked as timed out. The worker may have been killed by a fatal error, a PHP time limit, or a gateway timeout.', 'mcp-ai-wpoos-pro' );

			// Run IDs reaped per schedule, so the schedule record (which drives the
			// list's Status column) can be brought in line with history.
			$reaped_by_schedule       = array();
			$reaped_error_by_schedule = array();

			foreach ( $history as $id => $runs ) {
				if ( '' !== $schedule_id && (string) $id !== (string) $schedule_id ) {
					continue;
				}
				if ( ! is_array( $runs ) ) {
					continue;
				}

				foreach ( $runs as $index => $entry ) {
					$status = isset( $entry['status'] ) ? (string) $entry['status'] : '';
					if ( ! in_array( $status, array( 'pending', 'running' ), true ) ) {
						continue;
					}

					if ( ! self::is_run_expired( $entry, $now ) ) {
						continue;
					}

					$entry_lease = isset( $entry['lease_until'] ) ? (int) $entry['lease_until'] : 0;
					$entry_error = ( $entry_lease > 0 && (int) $now > $entry_lease ) ? $lease_message : $reap_message;

					$history[ $id ][ $index ]['status'] = 'timeout';
					$history[ $id ][ $index ]['error']  = $entry_error;
					$reaped_error_by_schedule[ $id ]    = $entry_error;

					if ( isset( $entry['run_id'] ) ) {
						$reaped_by_schedule[ $id ][] = (string) $entry['run_id'];
					}

					++$reaped;
					$touched = true;
				}
			}

			if ( $touched ) {
				self::save_history( $history );

				$schedules = self::load_schedules();
				$dirty     = false;

				foreach ( $reaped_by_schedule as $id => $run_ids ) {
					if ( ! isset( $schedules[ $id ] ) ) {
						continue;
					}

					$last_id     = isset( $schedules[ $id ]['last_run_id'] ) ? (string) $schedules[ $id ]['last_run_id'] : '';
					$last_status = isset( $schedules[ $id ]['last_run_status'] ) ? (string) $schedules[ $id ]['last_run_status'] : '';

					// Only mirror the timeout when the reaped run is still the latest
					// one; a newer run may have already superseded it.
					$is_latest = ( '' !== $last_id )
						? in_array( $last_id, $run_ids, true )
						: ( 'pending' === $last_status || 'running' === $last_status );

					if ( ! $is_latest ) {
						continue;
					}

					$schedules[ $id ]['last_run_status'] = 'timeout';
					$schedules[ $id ]['last_error']      = isset( $reaped_error_by_schedule[ $id ] ) ? $reaped_error_by_schedule[ $id ] : $reap_message;
					$dirty                               = true;
				}

				if ( $dirty ) {
					self::save_schedules( $schedules );
				}
			}

			return $reaped;
		}

		// -------------------------------------------------------------------------
		// Execution history
		// -------------------------------------------------------------------------

		/**
		 * Get execution history for a schedule.
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param int    $limit       Maximum entries to return (default: 20).
		 * @return array Array of run records, newest first.
		 */
		public static function get_run_history( $schedule_id, $limit = 20 ) {
			$history = self::load_history();
			$id      = (string) $schedule_id;

			if ( ! isset( $history[ $id ] ) || ! is_array( $history[ $id ] ) ) {
				return array();
			}

			$runs = $history[ $id ];

			// Newest first.
			$runs = array_reverse( $runs );

			if ( $limit > 0 ) {
				$runs = array_slice( $runs, 0, (int) $limit );
			}

			return $runs;
		}

		/**
		 * Fleet-wide run aggregates for the ops dashboard (console Dashboard card).
		 *
		 * Computed from the schedules table and the per-schedule history ring
		 * buffers — no new storage. "Overdue" applies the same 2x-median-gap
		 * rule the SPA runs view uses (healthchecks freshness model).
		 *
		 * @return array{
		 *     total_schedules:int,
		 *     enabled_schedules:int,
		 *     total_runs:int,
		 *     success_runs:int,
		 *     failure_runs:int,
		 *     success_rate:int,
		 *     failures_24h:int,
		 *     overdue_schedules:int,
		 *     last_run:?int,
		 * }
		 */
		public static function get_fleet_stats() {
			$schedules = self::load_schedules();
			$history   = self::load_history();
			$now       = time();

			$total_schedules = count( $schedules );
			$enabled         = 0;
			$total_runs      = 0;
			$success_runs    = 0;
			$failures_24h    = 0;
			$overdue_count   = 0;
			$last_run_any    = 0;

			foreach ( $schedules as $schedule ) {
				if ( ! empty( $schedule['enabled'] ) ) {
					++$enabled;
				}
			}

			foreach ( $history as $runs ) {
				if ( ! is_array( $runs ) ) {
					continue;
				}
				$start_times = array();
				foreach ( $runs as $run ) {
					$status     = isset( $run['status'] ) ? (string) $run['status'] : '';
					$start_time = isset( $run['start_time'] ) ? (int) $run['start_time'] : 0;

					// In-flight runs are not outcomes yet: counting them would inflate
					// the run total, depress the success rate, and report a failure for
					// a worker that is still going.
					if ( in_array( $status, array( 'pending', 'running' ), true ) ) {
						continue;
					}

					++$total_runs;

					if ( 'success' === $status ) {
						++$success_runs;
					}
					if ( $start_time > $last_run_any ) {
						$last_run_any = $start_time;
					}
					if ( $start_time >= $now - DAY_IN_SECONDS && 'success' !== $status ) {
						++$failures_24h;
					}
					if ( $start_time > 0 ) {
						$start_times[] = $start_time;
					}
				}
				sort( $start_times );
				if ( self::is_overdue_series( $start_times, $now ) ) {
					++$overdue_count;
				}
			}

			return array(
				'total_schedules'   => $total_schedules,
				'enabled_schedules' => $enabled,
				'total_runs'        => $total_runs,
				'success_runs'      => $success_runs,
				'failure_runs'      => $total_runs - $success_runs,
				'success_rate'      => $total_runs > 0 ? (int) round( ( $success_runs / $total_runs ) * 100 ) : 0,
				'failures_24h'      => $failures_24h,
				'overdue_schedules' => $overdue_count,
				'last_run'          => $last_run_any > 0 ? $last_run_any : null,
			);
		}

		/**
		 * Overdue check for one chronological start-time series: the latest run
		 * is older than 2x the median inter-run gap (mirrors the SPA rule).
		 *
		 * @param array<int,int> $start_times Chronological epoch seconds.
		 * @param int            $now         Current epoch seconds.
		 * @return bool
		 */
		private static function is_overdue_series( array $start_times, int $now ): bool {
			$count = count( $start_times );
			if ( $count < 2 ) {
				return false;
			}
			$gaps = array();
			for ( $i = 1; $i < $count; $i++ ) {
				$gaps[] = $start_times[ $i ] - $start_times[ $i - 1 ];
			}
			sort( $gaps );
			$mid        = intdiv( count( $gaps ), 2 );
			$median_gap = ( count( $gaps ) % 2 )
				? $gaps[ $mid ]
				: ( $gaps[ $mid - 1 ] + $gaps[ $mid ] ) / 2;
			if ( $median_gap <= 0 ) {
				return false;
			}
			return ( $now - $start_times[ $count - 1 ] ) > $median_gap * 2;
		}

		/**
		 * Export all enabled schedules as an RFC 5545 iCalendar (.ics) string.
		 *
		 * Each enabled schedule becomes a VEVENT whose DTSTART is the next WP-cron
		 * run time (or now() for single/one-shot schedules that have already fired).
		 * Uses the `wp_mcp_ai_ics_generate_calendar` filter so the Pro ical-generator
		 * Node.js service can produce a fully compliant file when available.
		 *
		 * @param array $filters Optional. Same filter keys as get_schedules().
		 * @return string ICS content string.
		 */
		public static function get_schedules_ical( array $filters = array() ) {
			$filters['enabled'] = true;
			$schedules          = self::get_schedules( $filters );

			$events = array();
			foreach ( $schedules as $schedule ) {
				$next = self::get_next_run_time( $schedule['id'] );
				$ts   = $next ? (int) $next : time();

				$events[] = array(
					'title'       => $schedule['name'],
					'description' => isset( $schedule['description'] ) ? $schedule['description'] : '',
					'start'       => $ts,
					'end'         => $ts + 300, // 5-minute duration placeholder.
					'uid'         => 'nvoos-schedule-' . $schedule['id'] . '@' . wp_parse_url( get_home_url(), PHP_URL_HOST ),
					'type'        => isset( $schedule['schedule_type'] ) ? $schedule['schedule_type'] : 'task',
				);
			}

			// Allow the ical-generator Node.js service to produce a compliant ICS.
			$result = apply_filters(
				'wp_mcp_ai_ics_generate_calendar',
				false,
				array(
					'calendar_name' => get_bloginfo( 'name' ) . ' — Schedules',
					'events'        => $events,
				)
			);

			if ( is_array( $result ) && ! empty( $result['content'] ) ) {
				return $result['content'];
			}

			// Pure-PHP RFC 5545 fallback.
			$crlf = "\r\n";
			$ics  = 'BEGIN:VCALENDAR' . $crlf;
			$ics .= 'VERSION:2.0' . $crlf;
			$ics .= 'PRODID:-//NV Digital Solutions//NV oOS Schedule Manager//EN' . $crlf;
			$ics .= 'CALSCALE:GREGORIAN' . $crlf;
			$ics .= 'X-WR-CALNAME:' . str_replace( array( "\r", "\n" ), ' ', get_bloginfo( 'name' ) ) . ' Schedules' . $crlf;

			foreach ( $events as $event ) {
				$dt_start = gmdate( 'Ymd\THis\Z', $event['start'] );
				$dt_end   = gmdate( 'Ymd\THis\Z', $event['end'] );
				$dt_stamp = gmdate( 'Ymd\THis\Z' );
				$summary  = str_replace( array( "\r", "\n", ',' ), array( ' ', ' ', '\,' ), $event['title'] );
				$desc_raw = trim( $event['description'] . ' [' . strtoupper( $event['type'] ) . ']' );
				$desc     = str_replace( array( "\r", "\n", ',' ), array( ' ', '\n', '\,' ), $desc_raw );

				$ics .= 'BEGIN:VEVENT' . $crlf;
				$ics .= 'UID:' . $event['uid'] . $crlf;
				$ics .= 'DTSTAMP:' . $dt_stamp . $crlf;
				$ics .= 'DTSTART:' . $dt_start . $crlf;
				$ics .= 'DTEND:' . $dt_end . $crlf;
				$ics .= 'SUMMARY:' . $summary . $crlf;
				if ( $desc ) {
					$ics .= 'DESCRIPTION:' . $desc . $crlf;
				}
				$ics .= 'END:VEVENT' . $crlf;
			}

			$ics .= 'END:VCALENDAR' . $crlf;

			return $ics;
		}

		/**
		 * Export run history for a schedule as a CSV string.
		 *
		 * Uses WP_MCP_AI_Contact_Importer_Service (csv-stringify NPM package) when
		 * available; falls back to a pure-PHP fputcsv implementation.
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param int    $limit       Maximum rows (0 = all). Default 50.
		 * @return string CSV content.
		 */
		public static function get_history_csv( $schedule_id, $limit = 50 ) {
			$schedule = self::get_schedule( $schedule_id );
			$runs     = self::get_run_history( $schedule_id, $limit );

			$rows = array();
			foreach ( $runs as $run ) {
				$rows[] = array(
					'schedule_name' => $schedule ? $schedule['name'] : $schedule_id,
					'schedule_id'   => $schedule_id,
					'status'        => $run['status'],
					'start_time'    => isset( $run['start_time'] ) ? wp_date( 'Y-m-d H:i:s', $run['start_time'] ) : '',
					'duration_s'    => isset( $run['duration'] ) ? $run['duration'] : '',
					'error'         => isset( $run['error'] ) ? $run['error'] : '',
					'action_log'    => isset( $run['action_log'] ) && is_array( $run['action_log'] ) ? wp_json_encode( $run['action_log'] ) : '',
				);
			}

			// Try csv-stringify via WP_MCP_AI_Contact_Importer_Service.
			$service_path = defined( 'WP_MCP_AI_PRO_PATH' )
				? WP_MCP_AI_PRO_PATH . 'includes/services/class-wp-mcp-ai-contact-importer-service.php'
				: '';
			if ( $service_path && file_exists( $service_path ) && ! class_exists( 'WP_MCP_AI_Contact_Importer_Service' ) ) {
				require_once $service_path;
			}

			if ( class_exists( 'WP_MCP_AI_Contact_Importer_Service' ) ) {
				$svc    = new WP_MCP_AI_Contact_Importer_Service();
				$result = $svc->generate_csv(
					$rows,
					array(
						'header'    => true,
						'delimiter' => ',',
					)
				);
				if ( ! is_wp_error( $result ) && is_string( $result ) ) {
					return $result;
				}
			}

			// Pure-PHP fputcsv fallback.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://temp is an in-memory stream, not a filesystem file.
			$handle = fopen( 'php://temp', 'r+' );
			fputcsv( $handle, array( 'schedule_name', 'schedule_id', 'status', 'start_time', 'duration_s', 'error', 'action_log' ) );
			foreach ( $rows as $row ) {
				fputcsv( $handle, array_values( $row ) );
			}
			rewind( $handle );
			$csv = stream_get_contents( $handle );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $handle );

			return $csv;
		}

		/**
		 * Clear run history for a schedule.
		 *
		 * @param string $schedule_id Schedule ID.
		 */
		public static function clear_run_history( $schedule_id ) {
			$history = self::load_history();
			unset( $history[ (string) $schedule_id ] );
			self::save_history( $history );
		}

		/**
		 * Prune old history entries to stay within the ring-buffer limit.
		 *
		 * Rate-limited to run at most once per hour via a transient to avoid
		 * iterating all history on every page load.
		 */
		public static function maybe_prune_history() {
			// Reap abandoned runs before the hourly prune lock so a dead worker
			// cannot leave a schedule stuck on `Pending` for an hour.
			self::reap_stale_runs();

			// Run at most once per hour.
			if ( get_transient( 'wp_mcp_ai_pro_sm_prune_lock' ) ) {
				return;
			}

			$history = self::load_history();
			$changed = false;

			foreach ( $history as $id => $runs ) {
				if ( is_array( $runs ) && count( $runs ) > self::MAX_HISTORY_PER_SCHEDULE ) {
					$history[ $id ] = array_slice( $runs, - self::MAX_HISTORY_PER_SCHEDULE );
					$changed        = true;
				}
			}

			if ( $changed ) {
				self::save_history( $history );
			}

			set_transient( 'wp_mcp_ai_pro_sm_prune_lock', 1, HOUR_IN_SECONDS );
		}

		// -------------------------------------------------------------------------
		// Dispatcher
		// -------------------------------------------------------------------------

		/**
		 * Resolve the execution timeout for one dispatch.
		 *
		 * A scheduled assistant run executes a whole agentic loop inside this
		 * worker, unlike chat where each iteration is its own request. When the
		 * schedule carries no timeout (the default), nothing calls
		 * set_time_limit() and the host's max_execution_time can kill the worker
		 * mid-loop, leaving the run "running" until the stale-run reaper marks it
		 * timed out. Give assistant runs the reaper's budget by default so the
		 * limit is raised explicitly and the post-run check reports a real
		 * timeout instead of a silently killed worker.
		 *
		 * @since 1.2.27
		 *
		 * @param array  $schedule      Schedule record.
		 * @param string $schedule_type Resolved schedule type.
		 * @return int Timeout in seconds; 0 means no limit.
		 */
		protected static function get_dispatch_timeout( array $schedule, $schedule_type ) {
			$timeout = isset( $schedule['timeout'] ) ? (int) $schedule['timeout'] : 0;

			if ( 0 === $timeout && self::TYPE_ASSISTANT_RUN === $schedule_type ) {
				$timeout = (int) apply_filters(
					'wp_mcp_ai_pro_schedule_assistant_run_timeout',
					self::RUN_STALE_AFTER,
					$schedule,
					$schedule_type
				);
			}

			return max( 0, $timeout );
		}

		/**
		 * Central dispatcher called by WP cron and by the background queue.
		 *
		 * Routes to the correct execution method based on schedule_type:
		 * - task:          fires the configured WP action hook
		 * - workflow:      executes a sequence of tool calls via the tool registry
		 * - assistant_run: fires a scheduled AI assistant with a configured message
		 *
		 * Records the result, handles retry logic, and sends failure notifications.
		 *
		 * @param string $schedule_id Schedule ID to dispatch.
		 * @param string $run_id      Optional. Run record opened by the trigger/caller.
		 *                            When omitted (plain cron firing) a fresh record is
		 *                            opened here so every run is observable.
		 * @return bool True on success, false on failure.
		 */
		public static function dispatch( $schedule_id, $run_id = '' ) {
			$schedule_id = (string) $schedule_id;
			$run_id      = (string) $run_id;

			self::debug_log( sprintf( '[dispatch] Received schedule_id=%s', $schedule_id ) );

			$schedule = self::get_schedule( $schedule_id );

			if ( ! $schedule ) {
				// Deleting a schedule clears its history, so there is no queued record
				// left to close — and writing one would resurrect a key for a schedule
				// that no longer exists.
				self::debug_log( sprintf( '[dispatch] Schedule not found: %s — returning false', $schedule_id ) );
				return false;
			}

			if ( empty( $schedule['enabled'] ) ) {
				self::debug_log( sprintf( '[dispatch] Schedule disabled: %s (%s) — returning false', $schedule_id, $schedule['name'] ) );

				if ( '' !== $run_id ) {
					// Close the queued run rather than leaving it pending until the
					// reaper sweeps it: the user already saw a queue acknowledgement.
					self::record_run(
						$schedule_id,
						false,
						0,
						__( 'The schedule was disabled before its queued run could start.', 'mcp-ai-wpoos-pro' ),
						array(),
						$run_id
					);
				}

				return false;
			}

			// Every dispatch owns exactly one history record. Callers that already
			// opened one (manual trigger, background queue) pass its ID in; plain
			// cron firings get one opened here so the run is observable either way.
			if ( '' === $run_id ) {
				$run_id = self::begin_run( $schedule_id, 0, 'cron' );
			} else {
				self::set_run_status( $schedule_id, $run_id, 'running' );
			}

			$schedule_type = isset( $schedule['schedule_type'] ) ? $schedule['schedule_type'] : self::TYPE_TASK;
			$start         = microtime( true );
			$error_msg     = '';
			$success       = true;
			$action_log    = array( 'type' => $schedule_type );

			self::debug_log( sprintf( '[dispatch] Dispatching %s schedule: %s (%s)', $schedule_type, $schedule['name'], $schedule_id ) );

			// Timeout: set a PHP time limit for this dispatch if configured (0 = unlimited).
			// Note: set_time_limit() may be disabled on shared hosting environments.
			// As a fallback, the duration is also checked post-execution and the run is
			// marked as failed if it exceeded the timeout (best-effort enforcement).
			$timeout               = self::get_dispatch_timeout( $schedule, $schedule_type );
			$action_log['timeout'] = $timeout;
			if ( $timeout > 0 ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- set_time_limit may be disabled on some hosts.
				@set_time_limit( $timeout );
			}

			if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
				WP_MCP_AI_Logger::log_schedule_run(
					'schedule_run_start',
					$schedule_id,
					$schedule['name'],
					$schedule_type
				);
			}

			try {
				switch ( $schedule_type ) {
					case self::TYPE_WORKFLOW:
						$result = self::dispatch_workflow( $schedule, $schedule_id );
						if ( is_wp_error( $result ) ) {
							$success   = false;
							$error_msg = $result->get_error_message();
						} else {
							$action_log['steps'] = is_array( $result ) ? $result : array();
						}
						break;

					case self::TYPE_ASSISTANT_RUN:
						$result = self::dispatch_assistant_run( $schedule, $schedule_id, $run_id );
						if ( is_wp_error( $result ) ) {
							$success   = false;
							$error_msg = $result->get_error_message();
						} else {
							$action_log['assistant'] = is_array( $result ) ? $result : array();
						}
						break;

					case self::TYPE_CHANNEL_BROADCAST:
						$result = self::dispatch_channel_broadcast( $schedule, $schedule_id );
						if ( is_wp_error( $result ) ) {
							$success   = false;
							$error_msg = $result->get_error_message();
						} else {
							$action_log['broadcast'] = is_array( $result ) ? $result : array();
						}
						break;

					case self::TYPE_WORKFLOW_BUILDER:
						$result = self::dispatch_workflow_builder( $schedule, $schedule_id );
						if ( is_wp_error( $result ) ) {
							$success   = false;
							$error_msg = $result->get_error_message();
						} else {
							$action_log['workflow_builder_id'] = isset( $schedule['workflow_builder_id'] ) ? $schedule['workflow_builder_id'] : '';
							// Carry the full node results so build_result_envelope()
							// can extract a human-readable response from the last
							// agent/tool node's output.
							$action_log['nodes'] = is_array( $result ) ? $result : array();
						}
						break;

					case self::TYPE_TASK:
					default:
						$hook = (string) $schedule['hook'];
						$args = isset( $schedule['args'] ) && is_array( $schedule['args'] ) ? $schedule['args'] : array();
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is user-supplied and sanitized with sanitize_key() during schedule creation. Only users with manage_options can create task schedules.
						do_action_ref_array( $hook, $args );
						$action_log['hook'] = $hook;
						$action_log['args'] = $args;
						break;
				}
			} catch ( Throwable $e ) {
				$success   = false;
				$error_msg = sprintf(
					'%s in %s:%d',
					$e->getMessage(),
					str_replace( ABSPATH, '', $e->getFile() ),
					$e->getLine()
				);

				self::debug_log( sprintf( '[dispatch] Exception in %s schedule %s: %s', $schedule_type, $schedule_id, $error_msg ) );

				if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
					WP_MCP_AI_Logger::log_error(
						'Pro schedule exception: ' . $schedule['name'],
						array(
							'schedule_id'   => $schedule_id,
							'schedule_type' => $schedule_type,
							'error'         => $error_msg,
							'trace'         => $e->getTraceAsString(),
						)
					);
				}
			}

			$end      = microtime( true );
			$duration = round( $end - $start, 3 );

			// Timeout enforcement: if the run exceeded the configured timeout, mark as failed.
			if ( $success && $timeout > 0 && $duration > $timeout ) {
				$success   = false;
				$error_msg = sprintf(
					/* translators: 1: actual duration, 2: allowed timeout */
					__( 'Schedule execution exceeded timeout (%1$.1fs > %2$ds).', 'mcp-ai-wpoos-pro' ),
					$duration,
					$timeout
				);
			}

			// Record run result.
			self::record_run( $schedule_id, $success, $duration, $error_msg, $action_log, $run_id );

			/**
			 * Fires after every Pro schedule run completes, regardless of success.
			 *
			 * Mirrors the action surfaced by the Pro workflow / assistant pipelines so
			 * observability layers (OTel, dashboards, notifications) can subscribe to
			 * a single canonical "run completed" event.
			 *
			 * @since 1.x
			 *
			 * @param string $schedule_id Schedule identifier.
			 * @param array  $result      {
			 *     Result summary.
			 *
			 *     @type bool   $success    Whether the run finished without error.
			 *     @type float  $duration   Execution time in seconds.
			 *     @type string $error      Last error message ('' on success).
			 *     @type array  $action_log Type-specific structured log of what ran.
			 *     @type array  $schedule   The schedule record at dispatch time.
			 * }
			 */
			do_action(
				'wp_mcp_ai_pro_schedule_run_completed',
				$schedule_id,
				array(
					'success'    => (bool) $success,
					'duration'   => (float) $duration,
					'error'      => (string) $error_msg,
					'action_log' => $action_log,
					'schedule'   => $schedule,
				)
			);

			self::debug_log(
				sprintf(
					'[dispatch] Completed %s schedule %s (%s): %s in %.3fs%s',
					$schedule_type,
					$schedule_id,
					$schedule['name'],
					$success ? 'SUCCESS' : 'FAILURE',
					$duration,
					$error_msg ? ' — ' . $error_msg : ''
				)
			);

			// Log the run completion to the Logger service.
			if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
				if ( $success ) {
					WP_MCP_AI_Logger::log_schedule_run(
						'schedule_run_complete',
						$schedule_id,
						$schedule['name'],
						$schedule_type,
						array(
							'duration'   => $duration,
							'action_log' => $action_log,
						)
					);
				} else {
					WP_MCP_AI_Logger::log_schedule_run(
						'schedule_run_failed',
						$schedule_id,
						$schedule['name'],
						$schedule_type,
						array(
							'duration' => $duration,
							'error'    => $error_msg,
						)
					);
				}
			}

			// Handle retry logic on failure.
			if ( ! $success ) {
				self::handle_failure( $schedule_id, $schedule, $error_msg );
			} else {
				// Success: reset retry counter.
				$schedules                                    = self::load_schedules();
				$schedules[ $schedule_id ]['retry_count']     = 0;
				$schedules[ $schedule_id ]['last_run_status'] = 'success';
				self::save_schedules( $schedules );

				// Deliver successful result to configured channels.
				self::deliver_result( $schedule_id, $schedule, true, '', $action_log );
			}

			// Webhook callback: POST run results to the external callback URL if configured.
			$callback_url = isset( $schedule['callback_url'] ) ? $schedule['callback_url'] : '';
			if ( '' !== $callback_url ) {
				self::fire_webhook_callback( $callback_url, $schedule_id, $schedule, $success, $duration, $error_msg, $action_log );
			}

			return $success;
		}

		/**
		 * Execute a workflow schedule: runs each tool step in sequence.
		 *
		 * Each step's result is available to subsequent steps via a shared context
		 * array under the `previous_results` key. If any step returns a WP_Error,
		 * execution stops and the error is returned.
		 *
		 * @param array  $schedule    Schedule record.
		 * @param string $schedule_id Schedule ID (for context).
		 * @return array|WP_Error Step results keyed by step index on success, WP_Error on failure.
		 */
		protected static function dispatch_workflow( array $schedule, $schedule_id ) {
			$steps = isset( $schedule['workflow_steps'] ) ? $schedule['workflow_steps'] : array();

			if ( empty( $steps ) ) {
				return new WP_Error( 'no_workflow_steps', __( 'No workflow steps defined.', 'mcp-ai-wpoos-pro' ) );
			}

			if ( ! class_exists( 'WP_MCP_AI_Tool_Registry' ) ) {
				return new WP_Error( 'no_registry', __( 'Tool registry is not available.', 'mcp-ai-wpoos-pro' ) );
			}

			$registry         = WP_MCP_AI_Tool_Registry::get_instance();
			$previous_results = array();

			$context = array(
				'schedule_id'   => $schedule_id,
				'schedule_name' => $schedule['name'],
				'source'        => 'pro_schedule_manager',
				'user_id'       => isset( $schedule['created_by'] ) ? (int) $schedule['created_by'] : 0,
			);

			foreach ( $steps as $step_index => $step ) {
				$tool_slug = isset( $step['tool_slug'] ) ? (string) $step['tool_slug'] : '';
				$arguments = isset( $step['arguments'] ) && is_array( $step['arguments'] ) ? $step['arguments'] : array();
				$label     = isset( $step['label'] ) && $step['label'] ? $step['label'] : $tool_slug;

				if ( '' === $tool_slug ) {
					return new WP_Error(
						'empty_tool_slug',
						/* translators: %d: step number */
						sprintf( __( 'Workflow step %d has no tool_slug.', 'mcp-ai-wpoos-pro' ), $step_index + 1 )
					);
				}

				$step_context                     = $context;
				$step_context['workflow_step']    = $step_index;
				$step_context['previous_results'] = $previous_results;

				if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
					WP_MCP_AI_Logger::log_event(
						'info',
						sprintf( 'Workflow step %d starting: %s', $step_index + 1, $label ),
						array( 'schedule_id' => $schedule_id )
					);
				}

				$step_start = microtime( true );
				$result     = $registry->execute_tool( $tool_slug, $arguments, $step_context );
				$step_dur   = round( microtime( true ) - $step_start, 3 );

				// Log individual tool execution using the dedicated logger method.
				if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
					WP_MCP_AI_Logger::log_tool_execution(
						$tool_slug,
						$arguments,
						$result,
						self::build_workflow_step_log_context( $step_context, $previous_results, $label, $step_dur )
					);
				}

				if ( is_wp_error( $result ) ) {
					return new WP_Error(
						'workflow_step_failed',
						sprintf(
							/* translators: 1: step number, 2: tool slug, 3: error message */
							__( 'Workflow step %1$d (%2$s) failed: %3$s', 'mcp-ai-wpoos-pro' ),
							$step_index + 1,
							$tool_slug,
							$result->get_error_message()
						)
					);
				}

				$previous_results[ $step_index ] = array(
					'tool_slug' => $tool_slug,
					'label'     => $label,
					'result'    => is_string( $result ) ? wp_trim_words( $result, 80, '…' ) : $result,
					'duration'  => $step_dur,
				);
			}

			/**
			 * Fires after all workflow steps complete successfully.
			 *
			 * @param string $schedule_id      Schedule ID.
			 * @param array  $schedule         Schedule record.
			 * @param array  $previous_results All step results keyed by step index.
			 */
			do_action( 'wp_mcp_ai_pro_workflow_completed', $schedule_id, $schedule, $previous_results );

			return $previous_results;
		}

		/**
		 * Build the context handed to the workflow step logger.
		 *
		 * The execution context carries `previous_results` so downstream tools can
		 * chain on earlier step outputs, but persisting it with every step would
		 * embed each step's entire history in the log buffers — O(N²) growth within
		 * a single workflow run. Replace it in the logged context with a bounded
		 * summary that still shows what ran before.
		 *
		 * @since 1.0.0
		 *
		 * @param array  $step_context     Execution context for the current step.
		 * @param array  $previous_results Results of earlier steps, keyed by index.
		 * @param string $label            Human-readable step label.
		 * @param float  $step_dur         Step execution duration in seconds.
		 * @return array Log context.
		 */
		protected static function build_workflow_step_log_context( array $step_context, array $previous_results, $label, $step_dur ) {
			unset( $step_context['previous_results'] );

			$summary = array();

			foreach ( $previous_results as $index => $previous ) {
				if ( ! is_array( $previous ) ) {
					continue;
				}

				$summary[ $index ] = array(
					'tool_slug' => isset( $previous['tool_slug'] ) ? $previous['tool_slug'] : '',
					'label'     => isset( $previous['label'] ) ? $previous['label'] : '',
					'duration'  => isset( $previous['duration'] ) ? $previous['duration'] : 0,
					'result'    => isset( $previous['result'] ) ? self::build_workflow_result_preview( $previous['result'] ) : '',
				);
			}

			$step_context['previous_step_count'] = count( $summary );
			$step_context['previous_steps']      = $summary;
			$step_context['step_label']          = (string) $label;
			$step_context['step_duration']       = (float) $step_dur;

			return $step_context;
		}

		/**
		 * Bound a workflow step result for the log context.
		 *
		 * String results keep a word-limited excerpt; structured results degrade to
		 * a short JSON preview so the stored entry stays small and serialisable.
		 *
		 * @since 1.0.0
		 *
		 * @param mixed $result Step result.
		 * @return mixed Bounded preview.
		 */
		protected static function build_workflow_result_preview( $result ) {
			if ( is_string( $result ) ) {
				return wp_trim_words( $result, 80, '…' );
			}

			$encoded = wp_json_encode( $result );

			if ( false === $encoded ) {
				return '[unserializable result]';
			}

			if ( strlen( $encoded ) <= 200 ) {
				return $encoded;
			}

			return substr( $encoded, 0, 200 ) . '…';
		}

		/**
		 * Default maximum agentic loop iterations for scheduled assistant runs.
		 *
		 * Matches the Telegram auto-reply default so tool-calling assistants can
		 * complete multi-step workflows (search → analyse → respond, etc.).
		 */
		const DEFAULT_MAX_AGENTIC_ITERATIONS = 10;

		/**
		 * Headroom kept between the agentic-loop budget and the run timeout.
		 *
		 * One final LLM call plus response marshalling has to fit inside the
		 * remaining window; otherwise the loop stops on budget but the reaper still
		 * marks the run `timeout`, which is the outcome the budget exists to avoid.
		 */
		const ASSISTANT_RUN_BUDGET_MARGIN = 150;

		/**
		 * Wall-clock budget applied to the current scheduled assistant run.
		 *
		 * Consumed by get_scheduled_run_loop_budget() and scoped to rest_do_request()
		 * so the filter never leaks into interactive chat on the same process.
		 *
		 * @var float
		 */
		protected static $current_run_loop_budget = 0.0;

		/**
		 * Execute an assistant_run schedule.
		 *
		 * Sends the configured message to the assistant via the internal REST chat
		 * endpoint (`/mcp-ai/v1/chat`) and returns the AI response. Falls back to
		 * firing the `wp_mcp_ai_pro_scheduled_assistant_run` action when the REST
		 * infrastructure is unavailable so that custom listeners can still react.
		 *
		 * @param array  $schedule    Schedule record.
		 * @param string $schedule_id Schedule ID.
		 * @param string $run_id      Optional. Run identifier, used to renew the run
		 *                            lease while the agentic loop is working.
		 * @return array|WP_Error Result array with assistant response on success, WP_Error on failure.
		 */
		protected static function dispatch_assistant_run( array $schedule, $schedule_id, $run_id = '' ) {
			$config = isset( $schedule['assistant_config'] ) && is_array( $schedule['assistant_config'] )
				? $schedule['assistant_config']
				: array();

			if ( empty( $config['assistant_id'] ) || empty( $config['message'] ) ) {
				self::debug_log( sprintf( '[assistant_run] Invalid config for schedule %s — missing assistant_id or message', $schedule_id ) );
				return new WP_Error( 'invalid_assistant_config', __( 'Assistant run is missing assistant_id or message.', 'mcp-ai-wpoos-pro' ) );
			}

			$assistant_id = (int) $config['assistant_id'];
			$message      = (string) $config['message'];
			$user_id      = isset( $schedule['created_by'] ) ? (int) $schedule['created_by'] : 0;

			// Resolve content format template if configured.
			if ( ! empty( $config['template'] ) && class_exists( 'WP_MCP_AI_Content_Template_Engine' ) ) {
				$template_vars    = isset( $config['variables'] ) && is_array( $config['variables'] ) ? $config['variables'] : array();
				$template_message = WP_MCP_AI_Content_Template_Engine::build_prompt( $config['template'], $template_vars );
				if ( ! empty( $template_message ) ) {
					$message = $template_message;
					self::debug_log( sprintf( '[assistant_run] Using content template "%s" for schedule %s', $config['template'], $schedule_id ) );
				}
			}

			self::debug_log(
				sprintf(
					'[assistant_run] schedule=%s assistant_id=%d user_id=%d message="%s"',
					$schedule_id,
					$assistant_id,
					$user_id,
					wp_trim_words( $message, 15, '…' )
				)
			);

			// Switch to the schedule creator so the REST request inherits their capabilities.
			$previous_user = get_current_user_id();
			if ( $user_id > 0 && $user_id !== $previous_user ) {
				wp_set_current_user( $user_id );
				self::debug_log( sprintf( '[assistant_run] Switched user context from %d to %d', $previous_user, $user_id ) );
			}

			$result_log = array(
				'assistant_id' => $assistant_id,
				'message'      => wp_trim_words( $message, 60, '…' ),
			);

			// Build the internal REST request to the chat endpoint.
			if ( function_exists( 'rest_do_request' ) ) {
				self::debug_log( '[assistant_run] Building internal REST request to /mcp-ai/v1/chat' );

				$messages = array(
					array(
						'role'    => 'user',
						'content' => $message,
					),
				);

				$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
				// Nonce ensures the REST permissions_check succeeds for internal requests
				// (same pattern as WP_MCP_AI_Pro_CPT_AI_Integration::send_to_ai).
				$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
				$request->set_body_params(
					array(
						'assistant_id' => $assistant_id,
						'messages'     => $messages,
						'stream'       => false,
						'context'      => array(
							'source'        => 'pro_schedule_manager',
							'schedule_id'   => $schedule_id,
							'schedule_name' => isset( $schedule['name'] ) ? $schedule['name'] : '',
						),
					)
				);

				// Raise the agentic-loop iteration cap so that multi-step tool
				// workflows (search → analyse → respond, etc.) can run to completion.
				// Without this, the /mcp-ai/v1/chat endpoint defaults to 5 iterations
				// and the final content remains null when a second tool round is needed.
				// Same pattern used by the Telegram auto-reply handler.
				//
				// Per-schedule max_agentic_iterations takes highest priority, then the
				// per-assistant config, then the admin setting, then the default (10).
				$schedule_max_iterations = isset( $config['max_agentic_iterations'] ) ? absint( $config['max_agentic_iterations'] ) : 0;
				if ( $schedule_max_iterations > 0 ) {
					// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Filter callback signature requires the parameter.
					$schedule_iterations_filter = function ( $default_max ) use ( $schedule_max_iterations ) {
						return $schedule_max_iterations;
					};
					add_filter( 'wp_mcp_ai_max_agentic_iterations', $schedule_iterations_filter, 15 );
				}
				add_filter( 'wp_mcp_ai_max_agentic_iterations', array( __CLASS__, 'get_scheduled_run_max_agentic_iterations' ), 10, 2 );

				// Pre-flight: verify the REST server is initialised so that
				// rest_do_request() does not throw a fatal error on a null server.
				$rest_server = rest_get_server();
				if ( ! $rest_server ) {
					self::debug_log( '[assistant_run] REST server not available — rest_get_server() returned null' );

					// Restore user context before returning.
					if ( $user_id > 0 && $user_id !== $previous_user ) {
						wp_set_current_user( $previous_user );
					}

					// Clean up filters.
					remove_filter( 'wp_mcp_ai_max_agentic_iterations', array( __CLASS__, 'get_scheduled_run_max_agentic_iterations' ), 10 );
					if ( $schedule_max_iterations > 0 ) {
						remove_filter( 'wp_mcp_ai_max_agentic_iterations', $schedule_iterations_filter, 15 );
					}

					$result_log['status']   = 'error';
					$result_log['response'] = __( 'REST API server is not available.', 'mcp-ai-wpoos-pro' );
					return $result_log;
				}

				// Derive the loop budget from the dispatch timeout, leaving room for one
				// final LLM call. A run that overruns its budget now returns a partial
				// answer instead of being reaped as `timeout`.
				$dispatch_timeout = self::get_dispatch_timeout( $schedule, self::TYPE_ASSISTANT_RUN );
				$loop_budget      = 0.0;
				if ( $dispatch_timeout > 0 ) {
					$loop_budget = (float) max( 60, $dispatch_timeout - self::ASSISTANT_RUN_BUDGET_MARGIN );
				}

				/**
				 * Filter the agentic-loop wall-clock budget for a scheduled assistant run.
				 *
				 * Return 0 to disable the budget; the loop then runs until the run timeout.
				 *
				 * @since 1.2.27
				 *
				 * @param float $loop_budget      Budget in seconds.
				 * @param array $schedule         Schedule record.
				 * @param int   $dispatch_timeout Effective run timeout in seconds (0 = unlimited).
				 */
				$loop_budget = (float) apply_filters( 'wp_mcp_ai_pro_schedule_assistant_run_loop_budget', $loop_budget, $schedule, $dispatch_timeout );

				if ( $loop_budget > 0 ) {
					$result_log['loop_budget'] = $loop_budget;
				}

				// Scope the budget to this request: the filter is consulted
				// synchronously inside rest_do_request(), so it must not leak into any
				// other chat call on the same PHP process.
				self::$current_run_loop_budget = $loop_budget > 0 ? $loop_budget : 0.0;

				// Renew the run lease after every iteration. Inside a synchronous REST
				// dispatch this hook is the only liveness signal the run produces, and it
				// fires often enough that a worker killed by a host request cap releases
				// its lock in minutes instead of the full stale window.
				$heartbeat_callback = null;

				if ( '' !== (string) $run_id ) {
					$heartbeat_callback = static function () use ( $schedule_id, $run_id ) {
						self::heartbeat( $schedule_id, $run_id );
					};
					add_action( 'wp_mcp_ai_agentic_iteration_complete', $heartbeat_callback, 10, 0 );
				}

				try {
					$response                      = rest_do_request( $request );
					self::$current_run_loop_budget = 0.0;
				} catch ( \Throwable $e ) {
					self::$current_run_loop_budget = 0.0;

					if ( null !== $heartbeat_callback ) {
						remove_action( 'wp_mcp_ai_agentic_iteration_complete', $heartbeat_callback, 10 );
					}

					self::debug_log(
						sprintf(
							'[assistant_run] rest_do_request threw %s: %s in %s:%d',
							get_class( $e ),
							$e->getMessage(),
							str_replace( ABSPATH, '', $e->getFile() ),
							$e->getLine()
						)
					);

					if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
						WP_MCP_AI_Logger::log_error(
							'Pro schedule assistant run: rest_do_request fatal error',
							array(
								'schedule_id'  => $schedule_id,
								'assistant_id' => $assistant_id,
								'error'        => $e->getMessage(),
								'file'         => str_replace( ABSPATH, '', $e->getFile() ),
								'line'         => $e->getLine(),
							)
						);
					}

					// Restore user context before returning.
					if ( $user_id > 0 && $user_id !== $previous_user ) {
						wp_set_current_user( $previous_user );
					}

					// Clean up filters.
					remove_filter( 'wp_mcp_ai_max_agentic_iterations', array( __CLASS__, 'get_scheduled_run_max_agentic_iterations' ), 10 );
					if ( $schedule_max_iterations > 0 ) {
						remove_filter( 'wp_mcp_ai_max_agentic_iterations', $schedule_iterations_filter, 15 );
					}

					$result_log['status']   = 'error';
					$result_log['response'] = sprintf(
						/* translators: %s: error message */
						__( 'Internal REST dispatch error: %s', 'mcp-ai-wpoos-pro' ),
						$e->getMessage()
					);
					return $result_log;
				}

				if ( null !== $heartbeat_callback ) {
					remove_action( 'wp_mcp_ai_agentic_iteration_complete', $heartbeat_callback, 10 );
				}

				remove_filter( 'wp_mcp_ai_max_agentic_iterations', array( __CLASS__, 'get_scheduled_run_max_agentic_iterations' ), 10 );
				if ( $schedule_max_iterations > 0 ) {
					remove_filter( 'wp_mcp_ai_max_agentic_iterations', $schedule_iterations_filter, 15 );
				}

				self::debug_log( sprintf( '[assistant_run] REST response status=%d', $response->get_status() ) );

				// Restore the previous user context.
				if ( $user_id > 0 && $user_id !== $previous_user ) {
					wp_set_current_user( $previous_user );
				}

				if ( $response->is_error() ) {
					$error_data  = $response->get_data();
					$status_code = $response->get_status();
					$error_code  = isset( $error_data['code'] ) ? $error_data['code'] : 'unknown';
					$error_msg   = isset( $error_data['message'] ) ? $error_data['message'] : __( 'Chat API request failed.', 'mcp-ai-wpoos-pro' );

					self::debug_log(
						sprintf(
							'[assistant_run] Chat API error: HTTP %d, code=%s, message=%s',
							$status_code,
							$error_code,
							$error_msg
						)
					);

					$result_log['status']   = 'error';
					$result_log['response'] = sprintf(
						/* translators: 1: HTTP status code, 2: error code, 3: error message */
						__( 'Chat API error (HTTP %1$d, %2$s): %3$s', 'mcp-ai-wpoos-pro' ),
						$status_code,
						$error_code,
						$error_msg
					);
				} else {

					$data = $response->get_data();

					// Extract the assistant reply from the response.
					// Uses the industry-standard two-pass extraction (finish_reason
					// preference + agentic_tool_messages fallback) matching every
					// channel webhook controller (Telegram, Slack, Discord, etc.).
					$reply = self::extract_content_from_chat_response( $data );

					// Capture agentic workflow metadata from the response.
					// When the assistant uses tools (agent workflow), the chat endpoint
					// includes tool_results and agentic_tool_messages in the response
					// data so consumers can inspect what the agent did.
					//
					// The REST payload places tool_results at the top level:
					// { assistant_id: …, data: { choices: [ … ] }, tool_results: [ … ] }
					// We check BOTH locations so this continues working regardless of
					// future structural changes to the chat response envelope.
					$tool_results = array();
					if ( isset( $data['tool_results'] ) && is_array( $data['tool_results'] ) ) {
						$tool_results = $data['tool_results'];
					} elseif ( isset( $data['data']['tool_results'] ) && is_array( $data['data']['tool_results'] ) ) {
						$tool_results = $data['data']['tool_results'];
					}

					$agentic_messages = array();
					if ( isset( $data['agentic_tool_messages'] ) && is_array( $data['agentic_tool_messages'] ) ) {
						$agentic_messages = $data['agentic_tool_messages'];
					} elseif ( isset( $data['data']['agentic_tool_messages'] ) && is_array( $data['data']['agentic_tool_messages'] ) ) {
						$agentic_messages = $data['data']['agentic_tool_messages'];
					}

					$tool_results_count     = count( $tool_results );
					$agentic_messages_count = count( $agentic_messages );

					self::debug_log(
						sprintf(
							'[assistant_run] Extracted reply (%d chars), tool_results=%d, agentic_messages=%d: %s',
							strlen( (string) $reply ),
							$tool_results_count,
							$agentic_messages_count,
							wp_trim_words( (string) $reply, 20, '…' )
						)
					);

					// Store the full untruncated reply so the envelope can
					// carry the complete response for delivery channels.
					// The truncated version remains for the action-log UI.
					// A partial answer is still a successful run, but the log must say
					// so: a budget-stopped digest is not the same as a complete one.
					$is_partial = ! empty( $data['partial'] ) || ! empty( $data['data']['loop_time_exhausted'] ) || ! empty( $data['iterations_exhausted'] ) || ! empty( $data['data']['iterations_exhausted'] );

					$result_log['full_response'] = (string) $reply;
					$result_log['response']      = wp_trim_words( (string) $reply, 120, '…' );
					$result_log['status']        = $is_partial ? 'partial' : 'completed';
					$result_log['partial']       = $is_partial;

					// Record agentic workflow details in the action log.
					$result_log['tool_results_count']     = $tool_results_count;
					$result_log['agentic_messages_count'] = $agentic_messages_count;
					$result_log['is_agentic']             = $tool_results_count > 0 || $agentic_messages_count > 0;

					// Store a trimmed summary of tool calls for the action log.
					if ( $tool_results_count > 0 ) {
						$tool_summary = array();
						foreach ( $tool_results as $tr ) {
							if ( ! is_array( $tr ) ) {
								continue;
							}
							$tool_summary[] = array(
								'tool_call_id' => isset( $tr['tool_call_id'] ) ? (string) $tr['tool_call_id'] : '',
								'name'         => isset( $tr['name'] ) ? (string) $tr['name'] : '',
							);
						}
						$result_log['tool_calls'] = $tool_summary;
					}

					// Log the agentic workflow to the Logger service.
					if ( $result_log['is_agentic'] && class_exists( 'WP_MCP_AI_Logger' ) ) {
						WP_MCP_AI_Logger::log_event(
							'info',
							sprintf(
								'Scheduled assistant run completed as agentic workflow: %d tool result(s), %d intermediate message(s)',
								$tool_results_count,
								$agentic_messages_count
							),
							array(
								'schedule_id'  => $schedule_id,
								'assistant_id' => $assistant_id,
								'tool_results' => $tool_results_count,
								'agentic_msgs' => $agentic_messages_count,
							)
						);
					}
				}
			} else {
				self::debug_log( '[assistant_run] rest_do_request() not available — falling back to action hook' );

				// Restore the previous user context before falling back.
				if ( $user_id > 0 && $user_id !== $previous_user ) {
					wp_set_current_user( $previous_user );
				}

				$result_log['status'] = 'delegated';
			}

			/**
			 * Fires after a scheduled assistant run has been dispatched.
			 *
			 * Integrators can hook here to perform post-processing on the assistant
			 * response (e.g. forwarding the reply to a channel or storing results).
			 *
			 * @param int    $assistant_id Assistant post ID.
			 * @param string $message      Message that was sent.
			 * @param array  $context      Context including schedule_id, schedule_name, response,
			 *                              user_id, and agentic workflow data (tool_results_count,
			 *                              agentic_messages_count, is_agentic, tool_calls).
			 */
			do_action(
				'wp_mcp_ai_pro_scheduled_assistant_run',
				$assistant_id,
				$message,
				array(
					'schedule_id'            => $schedule_id,
					'schedule_name'          => isset( $schedule['name'] ) ? $schedule['name'] : '',
					'context'                => isset( $config['context'] ) ? $config['context'] : array(),
					'user_id'                => $user_id,
					'response'               => isset( $result_log['response'] ) ? $result_log['response'] : '',
					'tool_results_count'     => isset( $result_log['tool_results_count'] ) ? $result_log['tool_results_count'] : 0,
					'agentic_messages_count' => isset( $result_log['agentic_messages_count'] ) ? $result_log['agentic_messages_count'] : 0,
					'is_agentic'             => isset( $result_log['is_agentic'] ) ? $result_log['is_agentic'] : false,
					'tool_calls'             => isset( $result_log['tool_calls'] ) ? $result_log['tool_calls'] : array(),
				)
			);

			return $result_log;
		}

		/**
		 * Filter callback: wall-clock budget for a scheduled run's agentic loop.
		 *
		 * Returns 0 (loop unbounded) outside a scheduled assistant run so the
		 * interactive chat behaviour is unchanged.
		 *
		 * @param float $budget Budget supplied by an earlier filter.
		 * @return float
		 */
		public static function get_scheduled_run_loop_budget( $budget ) {
			return self::$current_run_loop_budget > 0
				? (float) self::$current_run_loop_budget
				: (float) $budget;
		}

		/**
		 * Filter callback: raise the agentic iteration cap for scheduled assistant runs.
		 *
		 * Priority order:
		 * 1. Per-assistant config (highest priority).
		 * 2. Admin setting (filter_max_agentic_iterations) applied by an earlier filter.
		 * 3. Schedule manager default (self::DEFAULT_MAX_AGENTIC_ITERATIONS).
		 *
		 * @param int   $default_max      Current maximum (may include admin setting).
		 * @param array $assistant_config Assistant configuration array.
		 * @return int Maximum iterations to allow.
		 */
		public static function get_scheduled_run_max_agentic_iterations( $default_max, $assistant_config = array() ) {
			// Per-assistant override takes highest priority.
			if ( ! empty( $assistant_config['max_agentic_iterations'] ) ) {
				return absint( $assistant_config['max_agentic_iterations'] );
			}

			// If an admin setting or earlier filter has already raised the cap above
			// the hard-coded /chat endpoint base of 5, honour that value.
			if ( $default_max > 5 ) {
				return $default_max;
			}

			return self::DEFAULT_MAX_AGENTIC_ITERATIONS;
		}

		/**
		 * Resolve an LLM message content value to a plain-text string.
		 *
		 * Handles both plain string content (OpenAI/Anthropic) and array-segment
		 * content (Gemini/Ollama). This matches the resolve_content_to_string()
		 * pattern used by the channel webhook controllers (Telegram, Slack, etc.).
		 *
		 * @param mixed $content Raw value of message['content'] from the chat response.
		 * @return string Plain-text string, or empty string when no text can be extracted.
		 */
		public static function resolve_content_to_string( $content ) {
			if ( is_string( $content ) ) {
				return trim( $content );
			}

			if ( ! is_array( $content ) ) {
				return '';
			}

			// Array of content segments (Gemini / Ollama normalised format).
			$parts = array();
			foreach ( $content as $segment ) {
				if ( ! is_array( $segment ) ) {
					continue;
				}

				$type = isset( $segment['type'] ) ? (string) $segment['type'] : '';

				if ( 'text' === $type && isset( $segment['text'] ) && is_string( $segment['text'] ) ) {
					$text = trim( $segment['text'] );
					if ( '' !== $text ) {
						$parts[] = $text;
					}
				}
			}

			return implode( "\n", $parts );
		}

		/**
		 * Extract the assistant reply text from a /mcp-ai/v1/chat REST response.
		 *
		 * Industry-standard agentic workflow extraction: uses a two-pass algorithm
		 * matching the pattern used by every channel webhook controller (Telegram,
		 * WhatsApp, Slack, Discord, Google Chat, Teams, Twitter, etc.):
		 *
		 * 1. **Pass 1 — Choices scan**: Iterates all choices, preferring those with
		 *    `finish_reason = 'stop'` (the definitive final answer) over choices with
		 *    `finish_reason = 'tool_calls'` (intermediate agentic steps). Handles both
		 *    plain string content (OpenAI/Anthropic) and array-segment content
		 *    (Gemini/Ollama) via {@see resolve_content_to_string()}.
		 *
		 * 2. **Pass 2 — Agentic fallback**: When all choices have null/empty content
		 *    (e.g. the agentic loop exhausted its iteration cap before the model
		 *    produced a final text reply), falls back to `agentic_tool_messages` —
		 *    intermediate assistant messages attached to the response by the chat
		 *    service — and returns the last one with non-empty text.
		 *
		 * This ensures scheduled assistant runs that perform agent workflows (tool
		 * calling with no final text response) still capture meaningful output.
		 *
		 * @param mixed $response_data Data returned by WP_REST_Response::get_data().
		 * @return string Assistant reply text, or empty string if not found.
		 */
		public static function extract_content_from_chat_response( $response_data ) {
			if ( ! is_array( $response_data ) ) {
				return '';
			}

			// Normalise: the endpoint wraps the raw LLM response under 'data'.
			$llm_data = isset( $response_data['data'] ) && is_array( $response_data['data'] )
				? $response_data['data']
				: $response_data;

			$choices = isset( $llm_data['choices'] ) && is_array( $llm_data['choices'] )
				? $llm_data['choices']
				: array();

			// --- Pass 1: scan every choice for a non-empty content value.
			// Prefer choices whose finish_reason is 'stop' over 'tool_calls'.
			$best_content = '';
			foreach ( $choices as $choice ) {
				$msg     = isset( $choice['message'] ) && is_array( $choice['message'] ) ? $choice['message'] : array();
				$content = isset( $msg['content'] ) ? self::resolve_content_to_string( $msg['content'] ) : '';

				if ( '' === $content ) {
					continue;
				}

				$finish = isset( $choice['finish_reason'] ) ? (string) $choice['finish_reason'] : '';

				// A 'stop' finish is the definitive final answer — return immediately.
				if ( 'stop' === $finish ) {
					return $content;
				}

				// Keep as a candidate in case no 'stop' choice is found.
				if ( '' === $best_content ) {
					$best_content = $content;
				}
			}

			if ( '' !== $best_content ) {
				return $best_content;
			}

			// --- Pass 2: fall back to agentic_tool_messages.
			// When all choices have null/empty content (e.g. the agentic loop exhausted
			// its iteration cap before the model produced a final text reply), the chat
			// service attaches intermediate assistant messages to the response under
			// `agentic_tool_messages`. Return the last one that contains text so the
			// schedule log at least captures the most recent partial answer.
			$agentic_messages = isset( $llm_data['agentic_tool_messages'] ) && is_array( $llm_data['agentic_tool_messages'] )
				? $llm_data['agentic_tool_messages']
				: array();

			foreach ( array_reverse( $agentic_messages ) as $msg ) {
				if ( ! is_array( $msg ) ) {
					continue;
				}
				$content = isset( $msg['content'] ) ? self::resolve_content_to_string( $msg['content'] ) : '';
				if ( '' !== $content ) {
					return $content;
				}
			}

			return '';
		}

		/**
		 * Execute a channel_broadcast schedule.
		 *
		 * Calls the unified_channel_broadcast tool (when the Chat Channels Toolkit is
		 * active) to deliver the configured message to one or more chat platforms.
		 * Falls back to firing the `wp_mcp_ai_pro_channel_broadcast` action so that
		 * integrators can handle the broadcast themselves when the tool is not loaded.
		 *
		 * @param array  $schedule    Schedule record.
		 * @param string $schedule_id Schedule ID.
		 * @return array|WP_Error Broadcast summary array on success, WP_Error on failure.
		 */
		protected static function dispatch_channel_broadcast( array $schedule, $schedule_id ) {
			$config = isset( $schedule['broadcast_config'] ) && is_array( $schedule['broadcast_config'] )
				? $schedule['broadcast_config']
				: array();

			if ( empty( $config['message'] ) || empty( $config['channels'] ) || empty( $config['credentials'] ) ) {
				return new WP_Error( 'invalid_broadcast_config', __( 'Channel broadcast is missing message, channels, or credentials.', 'mcp-ai-wpoos-pro' ) );
			}

			$context = array(
				'schedule_id'   => $schedule_id,
				'schedule_name' => $schedule['name'],
				'source'        => 'pro_schedule_manager',
				'user_id'       => isset( $schedule['created_by'] ) ? (int) $schedule['created_by'] : 0,
			);

			$broadcast_log = array(
				'channels' => (array) $config['channels'],
				'message'  => wp_trim_words( (string) $config['message'], 60, '…' ),
			);

			// Attempt to use the registered unified_channel_broadcast tool when available.
			if ( class_exists( 'WP_MCP_AI_Tool_Registry' ) ) {
				$tool = WP_MCP_AI_Tool_Registry::get_instance()->get_tool( 'unified_channel_broadcast' );
				if ( $tool ) {
					$result = $tool->execute(
						array(
							'message'     => $config['message'],
							'channels'    => $config['channels'],
							'credentials' => $config['credentials'],
						),
						$context
					);

					if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
						WP_MCP_AI_Logger::log_tool_execution(
							'unified_channel_broadcast',
							array(
								'message'  => $config['message'],
								'channels' => $config['channels'],
							),
							$result,
							$context
						);
					}

					if ( is_wp_error( $result ) ) {
						return $result;
					}

					// Partial failure: if all channels failed, treat as error.
					if ( is_array( $result ) && isset( $result['summary'] ) ) {
						$summary = $result['summary'];
						if ( 0 === (int) $summary['successful_channels'] ) {
							return new WP_Error(
								'broadcast_all_failed',
								sprintf(
									/* translators: %d: number of failed channels */
									__( 'Channel broadcast failed on all %d channel(s).', 'mcp-ai-wpoos-pro' ),
									(int) $summary['total_channels']
								)
							);
						}
						$broadcast_log['summary'] = $summary;
					}

					return $broadcast_log;
				}
			}

			/**
			 * Fires when a scheduled channel broadcast is dispatched but the
			 * unified_channel_broadcast tool is not available (e.g. Chat Channels
			 * Toolkit is disabled). Integrators can hook here to handle the send.
			 *
			 * @param string $message     Message text to broadcast.
			 * @param array  $channels    Channel slugs to broadcast to.
			 * @param array  $credentials Channel credentials keyed by channel slug.
			 * @param array  $context     Schedule context (schedule_id, schedule_name, user_id).
			 */
			do_action(
				'wp_mcp_ai_pro_channel_broadcast',
				(string) $config['message'],
				(array) $config['channels'],
				(array) $config['credentials'],
				$context
			);

			return $broadcast_log;
		}

		/**
		 * Execute a workflow_builder schedule: loads a saved Pro Workflow Builder
		 * workflow by ID and runs its node DAG server-side.
		 *
		 * Walks the workflow graph from trigger nodes to leaf nodes, executing
		 * action, tool, and agent nodes through the Tool Registry and filters.
		 * Each completed node's result is available to downstream nodes via a
		 * shared context map keyed by node ID.
		 *
		 * @param array  $schedule    Schedule record.
		 * @param string $schedule_id Schedule ID.
		 * @return array|WP_Error Node results on success, WP_Error on failure.
		 */
		protected static function dispatch_workflow_builder( array $schedule, $schedule_id ) {
			$workflow_builder_id = isset( $schedule['workflow_builder_id'] ) ? (string) $schedule['workflow_builder_id'] : '';

			if ( '' === $workflow_builder_id ) {
				return new WP_Error( 'missing_workflow_builder_id', __( 'No workflow_builder_id configured.', 'mcp-ai-wpoos-pro' ) );
			}

			self::debug_log( sprintf( '[workflow_builder] Loading workflow %s for schedule %s', $workflow_builder_id, $schedule_id ) );

			$saved_workflows = get_option( 'wp_mcp_ai_pro_workflows', array() );
			if ( ! is_array( $saved_workflows ) || ! isset( $saved_workflows[ $workflow_builder_id ] ) ) {
				self::debug_log( sprintf( '[workflow_builder] Workflow %s not found in option store', $workflow_builder_id ) );
				return new WP_Error(
					'workflow_builder_not_found',
					/* translators: %s: workflow builder ID */
					sprintf( __( 'Workflow Builder workflow "%s" not found.', 'mcp-ai-wpoos-pro' ), $workflow_builder_id )
				);
			}

			$workflow = $saved_workflows[ $workflow_builder_id ];
			$nodes    = isset( $workflow['nodes'] ) && is_array( $workflow['nodes'] ) ? $workflow['nodes'] : array();
			$edges    = isset( $workflow['edges'] ) && is_array( $workflow['edges'] ) ? $workflow['edges'] : array();

			if ( empty( $nodes ) ) {
				return new WP_Error( 'empty_workflow', __( 'Workflow has no nodes to execute.', 'mcp-ai-wpoos-pro' ) );
			}

			self::debug_log( sprintf( '[workflow_builder] Workflow "%s" has %d nodes, %d edges', $workflow_builder_id, count( $nodes ), count( $edges ) ) );

			// Build adjacency list from edges: source -> list of target node IDs.
			$adjacency      = array();
			$incoming_count = array();
			$nodes_by_id    = array();

			foreach ( $nodes as $node ) {
				$nid = isset( $node['id'] ) ? (string) $node['id'] : '';
				if ( '' === $nid ) {
					continue;
				}
				$nodes_by_id[ $nid ]    = $node;
				$adjacency[ $nid ]      = array();
				$incoming_count[ $nid ] = 0;
			}

			foreach ( $edges as $edge ) {
				$src = isset( $edge['source'] ) ? (string) $edge['source'] : '';
				$tgt = isset( $edge['target'] ) ? (string) $edge['target'] : '';
				if ( '' !== $src && '' !== $tgt && isset( $nodes_by_id[ $src ] ) && isset( $nodes_by_id[ $tgt ] ) ) {
					$adjacency[ $src ][] = $tgt;
					++$incoming_count[ $tgt ];
				}
			}

			// Topological sort (Kahn's algorithm) to determine execution order.
			$queue = array();
			foreach ( $incoming_count as $nid => $count ) {
				if ( 0 === $count ) {
					$queue[] = $nid;
				}
			}

			$execution_order = array();
			while ( ! empty( $queue ) ) {
				$current           = array_shift( $queue );
				$execution_order[] = $current;

				foreach ( $adjacency[ $current ] as $neighbor ) {
					--$incoming_count[ $neighbor ];
					if ( 0 === $incoming_count[ $neighbor ] ) {
						$queue[] = $neighbor;
					}
				}
			}

			// If we didn't visit all nodes, there's a cycle.
			if ( count( $execution_order ) !== count( $nodes_by_id ) ) {
				return new WP_Error( 'workflow_cycle', __( 'Workflow contains a cycle and cannot be executed.', 'mcp-ai-wpoos-pro' ) );
			}

			// Execute nodes in topological order, collecting results.
			$context      = array(
				'schedule_id'         => $schedule_id,
				'schedule_name'       => $schedule['name'],
				'workflow_builder_id' => $workflow_builder_id,
				'source'              => 'pro_schedule_manager',
				'user_id'             => isset( $schedule['created_by'] ) ? (int) $schedule['created_by'] : 0,
			);
			$node_results = array();
			$registry     = class_exists( 'WP_MCP_AI_Tool_Registry' ) ? WP_MCP_AI_Tool_Registry::get_instance() : null;

			foreach ( $execution_order as $node_id ) {
				$node      = $nodes_by_id[ $node_id ];
				$node_type = isset( $node['type'] ) ? (string) $node['type'] : '';
				$node_data = isset( $node['data'] ) && is_array( $node['data'] ) ? $node['data'] : array();
				$config    = isset( $node_data['config'] ) && is_array( $node_data['config'] ) ? $node_data['config'] : array();
				$label     = isset( $node_data['label'] ) ? (string) $node_data['label'] : $node_id;

				self::debug_log( sprintf( '[workflow_builder] Executing node %s (type=%s, label=%s)', $node_id, $node_type, $label ) );

				$step_start = microtime( true );
				$result     = null;

				switch ( $node_type ) {
					case 'trigger':
						// Trigger nodes simply start the workflow — no execution needed.
						$result = array(
							'type'   => 'trigger',
							'status' => 'completed',
						);
						break;

					case 'tool':
						if ( ! $registry ) {
							$result = new WP_Error( 'no_registry', __( 'Tool registry not available.', 'mcp-ai-wpoos-pro' ) );
							break;
						}
						$tool_name = isset( $config['tool_name'] ) ? (string) $config['tool_name'] : '';
						$arguments = isset( $config['arguments'] ) && is_array( $config['arguments'] ) ? $config['arguments'] : array();

						if ( '' === $tool_name ) {
							/* translators: %s: node label */
							$result = new WP_Error( 'missing_tool', sprintf( __( 'Tool node "%s" has no tool_name.', 'mcp-ai-wpoos-pro' ), $label ) );
							break;
						}

						$tool = $registry->get_tool( $tool_name );
						if ( ! $tool ) {
							/* translators: %s: tool name */
							$result = new WP_Error( 'tool_not_found', sprintf( __( 'Tool "%s" not found.', 'mcp-ai-wpoos-pro' ), $tool_name ) );
							break;
						}

						$step_context                 = $context;
						$step_context['node_id']      = $node_id;
						$step_context['node_results'] = $node_results;

						$result = $tool->execute( $arguments, $step_context );
						break;

					case 'action':
						$command = isset( $config['command'] ) ? (string) $config['command'] : '';
						$params  = isset( $config['params'] ) && is_array( $config['params'] ) ? $config['params'] : array();

						$action_result = apply_filters( 'wp_mcp_ai_workflow_execute_action', null, $command, $params, array_merge( $context, array( 'node_results' => $node_results ) ) );
						$result        = null !== $action_result ? $action_result : array(
							'type'    => 'action',
							'command' => $command,
							'status'  => 'completed',
						);
						break;

					case 'agent':
						$prompt   = isset( $config['prompt'] ) ? (string) $config['prompt'] : '';
						$agent_id = isset( $config['agent_id'] ) ? $config['agent_id'] : 'default';

						$agent_result = apply_filters( 'wp_mcp_ai_workflow_execute_agent', null, $agent_id, $prompt, array_merge( $context, array( 'node_results' => $node_results ) ) );
						$result       = null !== $agent_result ? $agent_result : array(
							'type'   => 'agent',
							'prompt' => wp_trim_words( $prompt, 20, '…' ),
							'status' => 'completed',
						);
						break;

					case 'condition':
					case 'delay':
					case 'parallel':
					case 'merge':
					case 'loop':
					case 'approval':
						// Control-flow nodes: pass through in server-side linear execution.
						$result = array(
							'type'   => $node_type,
							'status' => 'completed',
						);
						break;

					default:
						$result = array(
							'type'   => $node_type,
							'status' => 'skipped',
						);
						break;
				}

				$step_dur = round( microtime( true ) - $step_start, 3 );

				if ( is_wp_error( $result ) ) {
					self::debug_log( sprintf( '[workflow_builder] Node %s failed: %s', $node_id, $result->get_error_message() ) );
					return new WP_Error(
						'workflow_builder_node_failed',
						sprintf(
							/* translators: 1: node label/ID, 2: error message */
							__( 'Workflow node "%1$s" failed: %2$s', 'mcp-ai-wpoos-pro' ),
							$label,
							$result->get_error_message()
						)
					);
				}

				$node_results[ $node_id ] = array(
					'node_id'  => $node_id,
					'type'     => $node_type,
					'label'    => $label,
					'result'   => $result,
					'duration' => $step_dur,
				);
			}

			self::debug_log( sprintf( '[workflow_builder] Workflow %s completed: %d nodes executed', $workflow_builder_id, count( $node_results ) ) );

			/**
			 * Fires after all workflow builder nodes complete successfully.
			 *
			 * @param string $schedule_id        Schedule ID.
			 * @param array  $schedule           Schedule record.
			 * @param string $workflow_builder_id Workflow Builder workflow ID.
			 * @param array  $node_results       All node results keyed by node ID.
			 */
			do_action( 'wp_mcp_ai_pro_workflow_builder_completed', $schedule_id, $schedule, $workflow_builder_id, $node_results );

			return $node_results;
		}

		// -------------------------------------------------------------------------
		// Internal helpers
		// -------------------------------------------------------------------------

		/**
		 * Write a diagnostic log message for Schedule Manager troubleshooting.
		 *
		 * Always logs to WP_MCP_AI_Logger (when available) at 'debug' level so
		 * that entries appear in the plugin's activity log UI regardless of the
		 * WP_DEBUG constant. Additionally writes to the PHP error log via
		 * error_log() when WP_DEBUG is enabled, ensuring server-side log files,
		 * WP-CLI output, and Docker stdout also capture the messages.
		 *
		 * @param string $message Human-readable diagnostic message.
		 */
		protected static function debug_log( $message ) {
			$prefixed = 'WP_MCP_AI_Pro_Schedule_Manager: ' . $message;

			if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
				WP_MCP_AI_Logger::log_event( 'debug', $prefixed );
			}

			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional debug logging guarded by WP_DEBUG.
				error_log( $prefixed );
			}
		}

		/**
		 * POST schedule run results to an external webhook callback URL.
		 *
		 * The payload follows a common webhook structure used by industry-standard
		 * task schedulers (Airflow, Temporal, AWS Step Functions) so that external
		 * systems can integrate easily.
		 *
		 * @param string $callback_url External URL to POST to.
		 * @param string $schedule_id  Schedule ID.
		 * @param array  $schedule     Schedule record.
		 * @param bool   $success      Whether the run succeeded.
		 * @param float  $duration     Run duration in seconds.
		 * @param string $error_msg    Error message if failed.
		 * @param array  $action_log   Structured action log from the run.
		 */
		protected static function fire_webhook_callback( $callback_url, $schedule_id, array $schedule, $success, $duration, $error_msg, array $action_log ) {
			$payload = array(
				'event'         => $success ? 'schedule.run.success' : 'schedule.run.failure',
				'schedule_id'   => $schedule_id,
				'schedule_name' => isset( $schedule['name'] ) ? $schedule['name'] : '',
				'schedule_type' => isset( $schedule['schedule_type'] ) ? $schedule['schedule_type'] : 'task',
				'status'        => $success ? 'success' : 'failure',
				'duration'      => $duration,
				'error'         => $error_msg,
				'action_log'    => $action_log,
				'timestamp'     => gmdate( 'c' ),
				'site_url'      => home_url(),
			);

			$body    = wp_json_encode( $payload );
			$headers = array( 'Content-Type' => 'application/json' );

			$secret = isset( $schedule['callback_secret'] ) ? (string) $schedule['callback_secret'] : '';
			if ( '' !== $secret ) {
				$ts                               = (string) time();
				$headers['X-WP-MCP-AI-Timestamp'] = $ts;
				$headers['X-WP-MCP-AI-Signature'] = 'sha256=' . hash_hmac( 'sha256', $ts . '.' . $body, $secret );
			}

			$response = wp_remote_post(
				$callback_url,
				array(
					'body'      => $body,
					'headers'   => $headers,
					'timeout'   => 15,
					'blocking'  => false,
					'sslverify' => true,
				)
			);

			if ( is_wp_error( $response ) ) {
				$err_msg = sprintf(
					'Pro schedule webhook callback failed for %s to %s: %s',
					$schedule_id,
					$callback_url,
					$response->get_error_message()
				);

				if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
					WP_MCP_AI_Logger::log_error(
						'Pro schedule webhook callback failed',
						array(
							'schedule_id'  => $schedule_id,
							'callback_url' => $callback_url,
							'error'        => $response->get_error_message(),
						)
					);
				} else {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback when Logger is unavailable.
					error_log( $err_msg );
				}
			}
		}

		/**
		 * Schedule a WP cron event for the central dispatcher.
		 *
		 * @param string $schedule_id Schedule ID (passed as arg to dispatcher).
		 * @param string $interval    WP cron interval slug, or 'single'.
		 * @param int    $timestamp   Unix timestamp for first execution.
		 * @return true|WP_Error
		 */
		protected static function schedule_wp_cron( $schedule_id, $interval, $timestamp ) {
			$args = array( $schedule_id );

			if ( 'single' === $interval ) {
				$result = wp_schedule_single_event( $timestamp, self::DISPATCH_HOOK, $args );
			} else {
				// Check not already scheduled.
				if ( wp_next_scheduled( self::DISPATCH_HOOK, $args ) ) {
					return true; // Already scheduled, no-op.
				}
				$result = wp_schedule_event( $timestamp, $interval, self::DISPATCH_HOOK, $args );
			}

			if ( false === $result ) {
				return new WP_Error(
					'schedule_failed',
					/* translators: %s: hook name */
					sprintf( __( 'Failed to schedule WP cron event for "%s".', 'mcp-ai-wpoos-pro' ), $schedule_id )
				);
			}

			return true;
		}

		/**
		 * Remove any existing WP cron events for a schedule.
		 *
		 * @param string $schedule_id Schedule ID.
		 */
		protected static function unschedule_wp_cron( $schedule_id ) {
			$args = array( (string) $schedule_id );

			// Clear recurring events.
			wp_clear_scheduled_hook( self::DISPATCH_HOOK, $args );

			// Also remove any pending one-time events.
			$timestamp = wp_next_scheduled( self::DISPATCH_HOOK, $args );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, self::DISPATCH_HOOK, $args );
			}
		}

		/**
		 * Record a single run result into the history ring buffer.
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param bool   $success     Whether the run succeeded.
		 * @param float  $duration    Run duration in seconds.
		 * @param string $error_msg   Error message if failed.
		 * @param array  $action_log  Structured log of the action taken during this run.
		 * @param string $run_id      Optional. Run record to close. When supplied and a
		 *                            matching `pending`/`running` entry exists it is
		 *                            completed in place instead of appending a duplicate.
		 */
		protected static function record_run( $schedule_id, $success, $duration, $error_msg = '', $action_log = array(), $run_id = '' ) {
			$history = self::load_history();

			if ( ! isset( $history[ $schedule_id ] ) || ! is_array( $history[ $schedule_id ] ) ) {
				$history[ $schedule_id ] = array();
			}

			$entry = array(
				'status'     => $success ? 'success' : 'failure',
				'start_time' => time(),
				'duration'   => $duration,
				'error'      => $error_msg,
				'action_log' => is_array( $action_log ) ? self::trim_action_log_for_history( $action_log ) : array(),
			);

			$run_id  = (string) $run_id;
			$updated = false;

			if ( '' !== $run_id ) {
				foreach ( $history[ $schedule_id ] as $index => $existing_entry ) {
					if ( ! isset( $existing_entry['run_id'] ) || (string) $existing_entry['run_id'] !== $run_id ) {
						continue;
					}

					// Preserve the run's real start time and provenance.
					$entry['run_id']     = $run_id;
					$entry['start_time'] = isset( $existing_entry['start_time'] ) ? (int) $existing_entry['start_time'] : $entry['start_time'];
					if ( isset( $existing_entry['trigger'] ) ) {
						$entry['trigger'] = $existing_entry['trigger'];
					}
					if ( isset( $existing_entry['user_id'] ) ) {
						$entry['user_id'] = (int) $existing_entry['user_id'];
					}

					$history[ $schedule_id ][ $index ] = $entry;
					$updated                           = true;
					break;
				}
			}

			if ( ! $updated ) {
				if ( '' !== $run_id ) {
					$entry['run_id'] = $run_id;
				}
				$history[ $schedule_id ][] = $entry;
			}

			// Trim to ring buffer limit.
			if ( count( $history[ $schedule_id ] ) > self::MAX_HISTORY_PER_SCHEDULE ) {
				$history[ $schedule_id ] = array_slice( $history[ $schedule_id ], - self::MAX_HISTORY_PER_SCHEDULE );
			}

			self::save_history( $history );

			// Persist to JetEngine Execution History CCT when available.
			self::maybe_persist_cct_history( $schedule_id, $success, $duration, $error_msg );

			// Update the schedule record with last run meta.
			$schedules = self::load_schedules();
			if ( isset( $schedules[ $schedule_id ] ) ) {
				$schedules[ $schedule_id ]['last_run_status']   = $success ? 'success' : 'failure';
				$schedules[ $schedule_id ]['last_run_time']     = time();
				$schedules[ $schedule_id ]['last_run_duration'] = $duration;
				$schedules[ $schedule_id ]['last_error']        = $success ? '' : $error_msg;
				$schedules[ $schedule_id ]['run_count']         = ( (int) $schedules[ $schedule_id ]['run_count'] ) + 1;
				self::save_schedules( $schedules );
			}

			// Build and persist a structured result envelope when capture is enabled.
			$schedule = isset( $schedules[ $schedule_id ] ) ? $schedules[ $schedule_id ] : self::get_schedule( $schedule_id );
			if ( is_array( $schedule ) ) {
				$capture = isset( $schedule['display']['result_capture'] ) ? $schedule['display']['result_capture'] : 'summary';
				if ( 'disabled' !== $capture ) {
					$log_for_envelope     = 'summary' === $capture
						? self::trim_action_log_for_summary( $action_log )
						: $action_log;
					$envelope             = self::build_result_envelope( $schedule, is_array( $log_for_envelope ) ? $log_for_envelope : array(), (bool) $success, (string) $error_msg );
					$envelope['duration'] = (float) $duration;
					self::store_result_envelope( $schedule_id, $envelope, $schedule );
				}
			}
		}

		/**
		 * Trim an action log for storage in the history ring buffer.
		 *
		 * `$action_log` as assembled by {@see self::dispatch()} can carry the entire
		 * assistant response, every workflow step result, and the full
		 * workflow-builder node output. Persisting that verbatim for 50 runs per
		 * schedule grows {@see self::HISTORY_OPTION} without bound, which conflicts
		 * with the compactness guarantee documented on {@see self::RESULTS_OPTION}.
		 *
		 * Preserves exactly the fields the history modal renders (`SM.formatActionLog()`
		 * in `assets/js/schedule-manager.js`) with every free-text value bounded to
		 * {@see self::MAX_HISTORY_TEXT_LENGTH}, and replaces the verbose `nodes`
		 * payload with a count.
		 *
		 * Deliberately separate from {@see self::trim_action_log_for_summary()}: that
		 * method shapes the result envelope and emits different field names
		 * (`result_excerpt`, `assistant.response`) than the history UI reads
		 * (`result`, `assistant.message`).
		 *
		 * @since 1.0.0
		 *
		 * @param array $action_log Raw action log from dispatch().
		 * @return array Bounded action log safe for option storage.
		 */
		protected static function trim_action_log_for_history( array $action_log ) {
			$limit   = self::MAX_HISTORY_TEXT_LENGTH;
			$trimmed = array();

			if ( isset( $action_log['type'] ) ) {
				$trimmed['type'] = $action_log['type'];
			}

			if ( isset( $action_log['hook'] ) ) {
				$trimmed['hook'] = $action_log['hook'];
			}

			if ( isset( $action_log['args'] ) ) {
				$trimmed['args'] = self::truncate_history_value( $action_log['args'], $limit );
			}

			if ( isset( $action_log['workflow_builder_id'] ) ) {
				$trimmed['workflow_builder_id'] = $action_log['workflow_builder_id'];
			}

			if ( isset( $action_log['assistant'] ) && is_array( $action_log['assistant'] ) ) {
				$assistant = array();

				if ( isset( $action_log['assistant']['assistant_id'] ) ) {
					$assistant['assistant_id'] = (int) $action_log['assistant']['assistant_id'];
				}

				if ( isset( $action_log['assistant']['is_agentic'] ) ) {
					$assistant['is_agentic'] = ! empty( $action_log['assistant']['is_agentic'] );
				}

				// Both field names are kept: the history modal reads `message`, the
				// result envelope reads `response`.
				foreach ( array( 'message', 'response' ) as $field ) {
					if ( isset( $action_log['assistant'][ $field ] ) ) {
						$assistant[ $field ] = self::truncate_history_value( $action_log['assistant'][ $field ], $limit );
					}
				}

				$trimmed['assistant'] = $assistant;
			}

			if ( isset( $action_log['steps'] ) && is_array( $action_log['steps'] ) ) {
				$trimmed['steps'] = array();

				foreach ( $action_log['steps'] as $index => $step ) {
					if ( ! is_array( $step ) ) {
						continue;
					}

					$trimmed['steps'][ $index ] = array(
						'tool_slug' => isset( $step['tool_slug'] ) ? $step['tool_slug'] : '',
						'label'     => isset( $step['label'] ) ? $step['label'] : '',
						'duration'  => isset( $step['duration'] ) ? $step['duration'] : 0,
						'result'    => isset( $step['result'] ) ? self::truncate_history_value( $step['result'], $limit ) : '',
					);
				}
			}

			if ( isset( $action_log['broadcast'] ) && is_array( $action_log['broadcast'] ) ) {
				$broadcast = array();

				if ( isset( $action_log['broadcast']['channels'] ) ) {
					$broadcast['channels'] = $action_log['broadcast']['channels'];
				}

				if ( isset( $action_log['broadcast']['message'] ) ) {
					$broadcast['message'] = self::truncate_history_value( $action_log['broadcast']['message'], $limit );
				}

				if ( isset( $action_log['broadcast']['summary'] ) ) {
					$broadcast['summary'] = $action_log['broadcast']['summary'];
				}

				$trimmed['broadcast'] = $broadcast;
			}

			// The full node payload is only needed by build_result_envelope() during
			// dispatch; keep a count so the history entry still conveys the shape.
			if ( isset( $action_log['nodes'] ) && is_array( $action_log['nodes'] ) ) {
				$trimmed['node_count'] = count( $action_log['nodes'] );
			}

			return $trimmed;
		}

		/**
		 * Bound a single action-log value for history storage.
		 *
		 * Arrays and objects keep their original shape while they encode to within
		 * the limit, so the history modal can still render structured `args` and
		 * `summary` payloads. Anything larger degrades to a truncated JSON string.
		 *
		 * @since 1.0.0
		 *
		 * @param mixed $value Raw value.
		 * @param int   $limit Maximum retained length.
		 * @return mixed Bounded value.
		 */
		protected static function truncate_history_value( $value, $limit ) {
			if ( null === $value || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				return $value;
			}

			$keep_shape = false;

			if ( is_array( $value ) || is_object( $value ) ) {
				$encoded = wp_json_encode( $value );

				if ( false === $encoded ) {
					return '';
				}

				$keep_shape = true;
				$string     = $encoded;
			} else {
				$string = (string) $value;
			}

			if ( strlen( $string ) <= $limit ) {
				return $keep_shape ? $value : $string;
			}

			$truncated = function_exists( 'mb_substr' )
				? mb_substr( $string, 0, $limit )
				: substr( $string, 0, $limit );

			return $truncated . '…';
		}

		/**
		 * Trim an action log down to the "summary" capture level.
		 *
		 * Keeps high-signal fields (status, hook, response excerpt) while dropping
		 * verbose nested structures so the stored envelope stays small for the
		 * `summary` capture mode.
		 *
		 * @since 1.0.0
		 *
		 * @param array $action_log Raw action log.
		 * @return array Trimmed action log.
		 */
		protected static function trim_action_log_for_summary( array $action_log ) {
			$trimmed = array();
			if ( isset( $action_log['type'] ) ) {
				$trimmed['type'] = $action_log['type'];
			}
			if ( isset( $action_log['hook'] ) ) {
				$trimmed['hook'] = $action_log['hook'];
			}
			if ( isset( $action_log['assistant']['response'] ) ) {
				$trimmed['assistant'] = array(
					'response'     => wp_trim_words( (string) $action_log['assistant']['response'], 80, '…' ),
					'assistant_id' => isset( $action_log['assistant']['assistant_id'] ) ? (int) $action_log['assistant']['assistant_id'] : 0,
					'is_agentic'   => ! empty( $action_log['assistant']['is_agentic'] ),
				);
			}
			if ( isset( $action_log['steps'] ) && is_array( $action_log['steps'] ) ) {
				$trimmed['steps'] = array();
				foreach ( $action_log['steps'] as $idx => $step ) {
					$step_result              = isset( $step['result'] ) ? $step['result'] : null;
					$trimmed['steps'][ $idx ] = array(
						'tool_slug'      => isset( $step['tool_slug'] ) ? $step['tool_slug'] : '',
						'label'          => isset( $step['label'] ) ? $step['label'] : '',
						'duration'       => isset( $step['duration'] ) ? $step['duration'] : 0,
						'result_excerpt' => is_string( $step_result )
							? wp_trim_words( $step_result, 40, '…' )
							: '',
					);
				}
			}
			if ( isset( $action_log['broadcast'] ) && is_array( $action_log['broadcast'] ) ) {
				$trimmed['broadcast'] = $action_log['broadcast'];
			}
			return $trimmed;
		}

		/**
		 * Handle a failed schedule execution: retry or notify.
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param array  $schedule    Schedule record.
		 * @param string $error_msg   Error message.
		 */
		protected static function handle_failure( $schedule_id, array $schedule, $error_msg ) {
			$max_retries = (int) $schedule['max_retries'];
			$retry_count = (int) $schedule['retry_count'];
			$retry_delay = (int) $schedule['retry_delay'];

			// Update status to failure.
			$schedules                                    = self::load_schedules();
			$schedules[ $schedule_id ]['last_run_status'] = 'failure';

			if ( $max_retries > 0 && $retry_count < $max_retries ) {
				// Schedule a retry.
				$schedules[ $schedule_id ]['retry_count'] = $retry_count + 1;
				self::save_schedules( $schedules );

				$retry_at = time() + $retry_delay;
				self::schedule_wp_cron( $schedule_id, 'single', $retry_at );

				if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
					WP_MCP_AI_Logger::log_event(
						'schedule_run',
						sprintf(
							'Pro schedule retry %d/%d scheduled: %s',
							$retry_count + 1,
							$max_retries,
							$schedule['name']
						),
						array(
							'event'       => 'schedule_retry',
							'schedule_id' => $schedule_id,
							'retry_at'    => $retry_at,
						)
					);
				}
			} else {
				// Max retries reached or no retries configured.
				$schedules[ $schedule_id ]['retry_count'] = 0;
				self::save_schedules( $schedules );

				// Delegate to the Result Delivery Service (handles both legacy notify_* fields
				// and new result_delivery config).
				self::deliver_result( $schedule_id, $schedule, false, $error_msg, array() );
			}
		}

		/**
		 * Send an admin failure notification email.
		 *
		 * Prefers the pro Nodemailer service for HTML email when available;
		 * falls back to plain-text wp_mail().
		 *
		 * @param array  $schedule  Schedule record.
		 * @param string $error_msg Error message.
		 */
		protected static function send_failure_notification( array $schedule, $error_msg ) {
			$to      = $schedule['notify_email'];
			$subject = sprintf(
				/* translators: 1: site name, 2: schedule name */
				__( '[%1$s] Scheduled Task Failed: %2$s', 'mcp-ai-wpoos-pro' ),
				get_bloginfo( 'name' ),
				$schedule['name']
			);

			$manage_url = admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=orchestration' );
			$type_label = isset( $schedule['schedule_type'] ) ? ucfirst( str_replace( '_', ' ', $schedule['schedule_type'] ) ) : 'Task';

			// Build plain-text body (always used as fallback).
			/* translators: %s: schedule name */
			$plain  = sprintf( __( 'The scheduled task "%s" has failed.', 'mcp-ai-wpoos-pro' ), $schedule['name'] );
			$plain .= "\n\n";
			/* translators: %s: schedule type label */
			$plain .= sprintf( __( 'Type: %s', 'mcp-ai-wpoos-pro' ), $type_label );
			$plain .= "\n";
			/* translators: %s: error message */
			$plain .= sprintf( __( 'Error: %s', 'mcp-ai-wpoos-pro' ), $error_msg );
			$plain .= "\n\n";
			/* translators: %s: manage schedules URL */
			$plain .= sprintf( __( 'Manage schedules: %s', 'mcp-ai-wpoos-pro' ), $manage_url );

			// ── MJML: compile a responsive HTML email template ───────────────────
			$html = null;
			if ( class_exists( 'WP_MCP_AI_MJML_Service' ) ) {
				$mjml_service = new WP_MCP_AI_MJML_Service();
				if ( $mjml_service->is_available() ) {
					$desc_row = '';
					if ( ! empty( $schedule['description'] ) ) {
						$desc_row = '<mj-section padding="0 24px"><mj-column><mj-text font-size="14px" color="#555">'
							. '<strong>' . esc_html__( 'Description', 'mcp-ai-wpoos-pro' ) . ':</strong> '
							. esc_html( $schedule['description'] )
							. '</mj-text></mj-column></mj-section>';
					}

					$mjml_src  = '<mjml><mj-head>';
					$mjml_src .= '<mj-attributes><mj-all font-family="Arial, sans-serif" /></mj-attributes>';
					$mjml_src .= '</mj-head><mj-body background-color="#f4f4f4">';

					// Header.
					$mjml_src .= '<mj-section background-color="#cc1818" padding="20px 24px">';
					$mjml_src .= '<mj-column><mj-text font-size="20px" color="#ffffff" font-weight="bold">';
					/* translators: %s: schedule name */
					$mjml_src .= esc_html( sprintf( __( '⚠ %s — Failed', 'mcp-ai-wpoos-pro' ), $schedule['name'] ) );
					$mjml_src .= '</mj-text></mj-column></mj-section>';

					// Details table.
					$mjml_src .= '<mj-section background-color="#ffffff" padding="20px 24px">';
					$mjml_src .= '<mj-column>';
					$mjml_src .= '<mj-table font-size="14px" cell-padding="6px 10px">';
					$mjml_src .= '<tr style="background:#f9f9f9"><td><strong>' . esc_html__( 'Site', 'mcp-ai-wpoos-pro' ) . '</strong></td><td>' . esc_html( get_bloginfo( 'name' ) ) . '</td></tr>';
					$mjml_src .= '<tr><td><strong>' . esc_html__( 'Type', 'mcp-ai-wpoos-pro' ) . '</strong></td><td>' . esc_html( $type_label ) . '</td></tr>';
					$mjml_src .= '<tr style="background:#f9f9f9;color:#cc1818"><td><strong>' . esc_html__( 'Error', 'mcp-ai-wpoos-pro' ) . '</strong></td><td>' . esc_html( $error_msg ) . '</td></tr>';
					$mjml_src .= '</mj-table>';
					$mjml_src .= '</mj-column></mj-section>';

					$mjml_src .= $desc_row;

					// CTA button.
					$mjml_src .= '<mj-section background-color="#ffffff" padding="0 24px 20px">';
					$mjml_src .= '<mj-column>';
					$mjml_src .= '<mj-button background-color="#2271b1" color="#ffffff" href="' . esc_url( $manage_url ) . '">';
					$mjml_src .= esc_html__( 'Manage Schedules', 'mcp-ai-wpoos-pro' );
					$mjml_src .= '</mj-button></mj-column></mj-section>';

					$mjml_src .= '</mj-body></mjml>';

					$compiled = $mjml_service->compile( $mjml_src, array( 'minify' => true ) );
					if ( ! is_wp_error( $compiled ) && ! empty( $compiled ) ) {
						$html = $compiled;
					}
				}
			}

			// ── Fallback HTML (no MJML) ──────────────────────────────────────────
			if ( null === $html ) {
				$html  = '<html><body style="font-family:sans-serif;color:#333">';
				$html .= '<h2 style="color:#cc1818">' . esc_html( $schedule['name'] ) . ' — Failed</h2>';
				$html .= '<table cellpadding="6" style="border-collapse:collapse;width:100%">';
				$html .= '<tr><td><strong>' . esc_html__( 'Site', 'mcp-ai-wpoos-pro' ) . '</strong></td><td>' . esc_html( get_bloginfo( 'name' ) ) . '</td></tr>';
				$html .= '<tr><td><strong>' . esc_html__( 'Type', 'mcp-ai-wpoos-pro' ) . '</strong></td><td>' . esc_html( $type_label ) . '</td></tr>';
				if ( ! empty( $schedule['description'] ) ) {
					$html .= '<tr><td><strong>' . esc_html__( 'Description', 'mcp-ai-wpoos-pro' ) . '</strong></td><td>' . esc_html( $schedule['description'] ) . '</td></tr>';
				}
				$html .= '<tr><td><strong>' . esc_html__( 'Error', 'mcp-ai-wpoos-pro' ) . '</strong></td><td style="color:#cc1818">' . esc_html( $error_msg ) . '</td></tr>';
				$html .= '</table>';
				$html .= '<p><a href="' . esc_url( $manage_url ) . '">' . esc_html__( 'Manage Schedules', 'mcp-ai-wpoos-pro' ) . '</a></p>';
				$html .= '</body></html>';
			}

			// ── Nodemailer (HTML + plain-text) ───────────────────────────────────
			if ( class_exists( 'WP_MCP_AI_Nodemailer_Service' ) ) {
				$nodemailer = new WP_MCP_AI_Nodemailer_Service();
				if ( $nodemailer->is_available() ) {
					$result = $nodemailer->send_email(
						array(
							'to'      => $to,
							'subject' => $subject,
							'html'    => $html,
							'text'    => $plain,
						)
					);

					if ( ! is_wp_error( $result ) ) {
						return;
					}

					if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
						WP_MCP_AI_Logger::log_event(
							'warning',
							'Nodemailer failed for schedule notification, falling back to wp_mail.',
							array( 'error' => $result->get_error_message() )
						);
					}
				}
			}

			// ── Final fallback: wp_mail with HTML headers ────────────────────────
			wp_mail(
				$to,
				$subject,
				$html,
				array( 'Content-Type: text/html; charset=UTF-8' )
			);
		}

		/**
		 * Send a failure notification to one or more chat channels via
		 * the unified_channel_broadcast tool.
		 *
		 * The schedule must have a `notify_channels` array of slugs (e.g. ['telegram','slack'])
		 * and a `notify_channel_credentials` map of credentials keyed by channel slug.
		 *
		 * @param array  $schedule  Schedule record.
		 * @param string $error_msg Error message.
		 */
		protected static function send_channel_failure_notification( array $schedule, $error_msg ) {
			if ( ! class_exists( 'WP_MCP_AI_Tool_Registry' ) ) {
				return;
			}

			$tool = WP_MCP_AI_Tool_Registry::get_instance()->get_tool( 'unified_channel_broadcast' );
			if ( ! $tool ) {
				return;
			}

			$channels    = $schedule['notify_channels'];
			$credentials = isset( $schedule['notify_channel_credentials'] ) && is_array( $schedule['notify_channel_credentials'] )
				? $schedule['notify_channel_credentials']
				: array();

			if ( empty( $credentials ) ) {
				return;
			}

			$message = sprintf(
				/* translators: 1: site name, 2: schedule name, 3: error message */
				__( '\u26a0\ufe0f [%1$s] Scheduled Task Failed: *%2$s*\nError: %3$s', 'mcp-ai-wpoos-pro' ),
				get_bloginfo( 'name' ),
				$schedule['name'],
				$error_msg
			);

			$tool->execute(
				array(
					'message'     => $message,
					'channels'    => $channels,
					'credentials' => $credentials,
				),
				array( 'source' => 'pro_schedule_manager_notification' )
			);
		}

		/**
		 * Persist a run record to the JetEngine Execution History CCT when available.
		 *
		 * Uses the same CCT as the Ralph orchestration layer so that schedule runs
		 * appear in the execution history JetEngine listing alongside autonomous sessions.
		 *
		 * @param string $schedule_id Schedule ID (used as session_id in CCT).
		 * @param bool   $success     Whether the run succeeded.
		 * @param float  $duration    Duration in seconds.
		 * @param string $error_msg   Error message on failure.
		 */
		protected static function maybe_persist_cct_history( $schedule_id, $success, $duration, $error_msg ) {
			if ( ! class_exists( 'WP_MCP_AI_Execution_History_CCT' ) ) {
				return;
			}

			// Use the Execution History CCT's own Item_Handler, which follows
			// the canonical Factory pattern (Module::instance() -> manager ->
			// get_content_types() -> get_item_handler()). This replaces the
			// previous guard that checked jet_engine()->cct, a property
			// JetEngine never populates (always null, unreachable guard), and
			// the Manager::insert_item() call which doesn't exist.
			$handler = WP_MCP_AI_Execution_History_CCT::get_item_handler();
			if ( ! $handler ) {
				return;
			}

			$item_data = array(
				'session_id'    => $schedule_id,
				'tool_name'     => 'pro_schedule_manager',
				'success'       => $success ? '1' : '0',
				'error_message' => (string) $error_msg,
				'duration_ms'   => (int) round( $duration * 1000 ),
				'executed_at'   => current_time( 'mysql' ),
				'cct_status'    => 'publish',
			);

			$handler->update_item( $item_data );
		}

		/**
		 * Generate a stable ID for a schedule.
		 *
		 * @param string $hook Hook name.
		 * @param array  $args Arguments.
		 * @return string MD5 hash identifier.
		 */
		protected static function generate_id( $hook, array $args ) {
			return md5(
				wp_json_encode(
					array(
						'hook' => $hook,
						'args' => $args,
					)
				)
			);
		}

		/**
		 * Load all schedules from the options table.
		 *
		 * @return array Schedules keyed by ID.
		 */
		protected static function load_schedules() {
			// Try Symfony-backed WP_MCP_AI_Cache_Helper (APCu / Redis / Filesystem).
			if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) && WP_MCP_AI_Cache_Helper::is_caching_enabled() ) {
				$cached = WP_MCP_AI_Cache_Helper::get( 'pro_schedules' );
				if ( false !== $cached && is_array( $cached ) ) {
					return $cached;
				}
			}

			$data      = get_option( self::SCHEDULES_OPTION, array() );
			$schedules = is_array( $data ) ? $data : array();

			if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) && WP_MCP_AI_Cache_Helper::is_caching_enabled() ) {
				WP_MCP_AI_Cache_Helper::set( 'pro_schedules', $schedules, 300 );
			}

			return $schedules;
		}

		/**
		 * Persist schedules to the options table and invalidate the cache.
		 *
		 * @param array $schedules Schedules array to store.
		 */
		protected static function save_schedules( array $schedules ) {
			$existing = get_option( self::SCHEDULES_OPTION, null );

			if ( null === $existing ) {
				add_option( self::SCHEDULES_OPTION, $schedules, '', 'no' );
			} else {
				update_option( self::SCHEDULES_OPTION, $schedules );
			}

			// Invalidate Symfony-backed cache so the next read re-fetches from DB.
			if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) ) {
				WP_MCP_AI_Cache_Helper::delete( 'pro_schedules' );
			}
		}

		/**
		 * Load execution history from the options table.
		 *
		 * @return array History keyed by schedule ID.
		 */
		protected static function load_history() {
			if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) && WP_MCP_AI_Cache_Helper::is_caching_enabled() ) {
				$cached = WP_MCP_AI_Cache_Helper::get( 'pro_schedule_history' );
				if ( false !== $cached && is_array( $cached ) ) {
					return $cached;
				}
			}

			$data    = get_option( self::HISTORY_OPTION, array() );
			$history = is_array( $data ) ? $data : array();

			if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) && WP_MCP_AI_Cache_Helper::is_caching_enabled() ) {
				// Short TTL: history updates every run, so 60 s avoids stale data.
				WP_MCP_AI_Cache_Helper::set( 'pro_schedule_history', $history, 60 );
			}

			return $history;
		}

		/**
		 * Persist execution history to the options table and invalidate the cache.
		 *
		 * @param array $history History array to store.
		 */
		protected static function save_history( array $history ) {
			$existing = get_option( self::HISTORY_OPTION, null );

			if ( null === $existing ) {
				add_option( self::HISTORY_OPTION, $history, '', 'no' );
			} else {
				update_option( self::HISTORY_OPTION, $history );
			}

			if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) ) {
				WP_MCP_AI_Cache_Helper::delete( 'pro_schedule_history' );
			}
		}

		/**
		 * Get the next scheduled time for a schedule.
		 *
		 * @param string $schedule_id Schedule ID.
		 * @return int|false Next timestamp or false if not scheduled.
		 */
		public static function get_next_run_time( $schedule_id ) {
			return wp_next_scheduled( self::DISPATCH_HOOK, array( (string) $schedule_id ) );
		}

		/**
		 * Project the next N run timestamps for a schedule.
		 *
		 * Combines the next WP-cron event (which only knows about the upcoming
		 * single trigger) with the schedule's registered interval to extrapolate
		 * subsequent runs. For one-shot ("single") schedules, returns at most one
		 * timestamp.
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param int    $count       Maximum number of run times to return (default 10).
		 * @return int[] Sorted ascending list of timestamps.
		 */
		public static function get_next_run_times( $schedule_id, $count = 10 ) {
			$count = max( 1, (int) $count );
			$next  = self::get_next_run_time( $schedule_id );
			if ( ! $next ) {
				return array();
			}

			$schedule = self::get_schedule( $schedule_id );
			$cadence  = ( $schedule && isset( $schedule['schedule'] ) ) ? (string) $schedule['schedule'] : 'single';

			if ( 'single' === $cadence ) {
				return array( (int) $next );
			}

			$schedules = wp_get_schedules();
			$interval  = isset( $schedules[ $cadence ]['interval'] ) ? (int) $schedules[ $cadence ]['interval'] : 0;

			if ( $interval <= 0 ) {
				return array( (int) $next );
			}

			$times = array();
			for ( $i = 0; $i < $count; $i++ ) {
				$times[] = (int) $next + ( $i * $interval );
			}
			return $times;
		}

		/**
		 * Unschedule all pro managed cron events (for plugin deactivation).
		 */
		public static function deactivate() {
			$schedules = self::load_schedules();
			foreach ( array_keys( $schedules ) as $schedule_id ) {
				self::unschedule_wp_cron( $schedule_id );
			}
		}

		// -------------------------------------------------------------------------
		// Result envelope (Scheduled Result widget/block)
		// -------------------------------------------------------------------------

		/**
		 * Sanitize a `display` settings sub-array attached to a schedule record.
		 *
		 * Display settings power the Scheduled Result block/Elementor widget and
		 * control how the latest run's structured output is surfaced. They are
		 * intentionally separate from the dispatch payload — they describe the
		 * widget's *binding*, not the run itself.
		 *
		 * @since 1.0.0
		 *
		 * @param array $display Raw display settings.
		 * @return array Sanitized display settings with all expected keys.
		 */
		public static function sanitize_display_fields( array $display ) {
			$allowed_capture = array( 'disabled', 'summary', 'full' );
			$capture         = isset( $display['result_capture'] ) ? sanitize_key( $display['result_capture'] ) : 'summary';
			if ( ! in_array( $capture, $allowed_capture, true ) ) {
				$capture = 'summary';
			}

			$public_render = ! empty( $display['public_render'] );

			$public_fields = array();
			if ( isset( $display['public_fields'] ) && is_array( $display['public_fields'] ) ) {
				foreach ( $display['public_fields'] as $field ) {
					if ( ! is_string( $field ) ) {
						continue;
					}
					// Allow dotted JSON paths like "data.items" and "summary".
					$field = preg_replace( '/[^a-zA-Z0-9_.\[\]\-]/', '', $field );
					if ( '' !== $field ) {
						$public_fields[] = $field;
					}
				}
			}

			$retention = isset( $display['result_retention'] ) ? (int) $display['result_retention'] : self::DEFAULT_RESULT_RETENTION;
			$retention = max( 1, min( 100, $retention ) );

			$widget_defaults = array(
				'render_mode'      => 'summary-card',
				'title'            => '',
				'refresh_interval' => 0,
			);
			if ( isset( $display['widget_defaults'] ) && is_array( $display['widget_defaults'] ) ) {
				$raw = $display['widget_defaults'];
				if ( isset( $raw['render_mode'] ) && in_array(
					$raw['render_mode'],
					array( 'summary-card', 'list', 'table', 'metric', 'timeline', 'raw' ),
					true
				) ) {
					$widget_defaults['render_mode'] = $raw['render_mode'];
				}
				if ( isset( $raw['title'] ) ) {
					$widget_defaults['title'] = sanitize_text_field( (string) $raw['title'] );
				}
				if ( isset( $raw['refresh_interval'] ) ) {
					$widget_defaults['refresh_interval'] = max( 0, min( 3600, (int) $raw['refresh_interval'] ) );
				}
			}

			return array(
				'result_capture'   => $capture,
				'public_render'    => (bool) $public_render,
				'public_fields'    => $public_fields,
				'result_retention' => $retention,
				'widget_defaults'  => $widget_defaults,
			);
		}

		/**
		 * Sanitize result_delivery configuration for a schedule.
		 *
		 * @since 1.0.0
		 *
		 * @param array $delivery Raw result_delivery array.
		 * @return array Sanitized result_delivery with on_success and on_failure keys.
		 */
		public static function sanitize_result_delivery( array $delivery ) {
			$default = self::get_default_result_delivery();

			$sanitized = array(
				'on_success' => array(
					'channels' => isset( $delivery['on_success']['channels'] ) && is_array( $delivery['on_success']['channels'] )
						? self::sanitize_delivery_channels( $delivery['on_success']['channels'] )
						: $default['on_success']['channels'],
				),
				'on_failure' => array(
					'channels' => isset( $delivery['on_failure']['channels'] ) && is_array( $delivery['on_failure']['channels'] )
						? self::sanitize_delivery_channels( $delivery['on_failure']['channels'] )
						: $default['on_failure']['channels'],
				),
			);

			return $sanitized;
		}

		/**
		 * Sanitize a set of delivery channel configs.
		 *
		 * @since 1.0.0
		 *
		 * @param array $channels Raw channel configs keyed by slug.
		 * @return array Sanitized channel configs.
		 */
		protected static function sanitize_delivery_channels( array $channels ) {
			$allowed         = array( 'email', 'slack', 'telegram', 'discord', 'teams', 'messenger', 'whatsapp', 'google_chat', 'sms', 'paper_store', 'webhook', 'wordpress' );
			$email_templates = array( 'full', 'summary', 'error', 'response_only', 'action_items' );
			$chat_templates  = array( 'summary', 'error', 'response_only', 'full', 'action_items' );
			$chat_formats    = array(
				'telegram'    => array( 'html', 'markdown', 'markdown_v2', 'plain' ),
				'whatsapp'    => array( 'markdown', 'plain' ),
				'slack'       => array( 'markdown', 'plain' ),
				'discord'     => array( 'markdown', 'plain' ),
				'teams'       => array( 'markdown', 'plain' ),
				'messenger'   => array( 'plain' ),
				'google_chat' => array( 'plain' ),
			);

			$sanitized = array();
			foreach ( $channels as $channel => $config ) {
				$channel = sanitize_key( $channel );
				if ( ! in_array( $channel, $allowed, true ) || ! is_array( $config ) ) {
					continue;
				}

				// Normalise canonical casing for WordPress to avoid case-sensitivity
				// bugs in downstream switch / if comparisons.
				// phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- intentional lowercase key comparison
				if ( 'wordpress' === $channel ) {
					$channel = 'WordPress';
				}

				$entry = array(
					'enabled'  => ! empty( $config['enabled'] ),
					'template' => 'email' === $channel
						? ( isset( $config['template'] ) && in_array( $config['template'], $email_templates, true ) ? $config['template'] : 'summary' )
						: ( isset( $config['template'] ) && in_array( $config['template'], $chat_templates, true ) ? $config['template'] : 'summary' ),
				);

				// Channel-specific fields.
				// Email recipients: a single address or a comma/semicolon/whitespace
				// separated list. Normalized through the shared Result Delivery
				// helper into a comma-joined list of individually sanitized
				// addresses (legacy single-address configs pass through unchanged).
				if ( 'email' === $channel && isset( $config['to'] ) ) {
					$entry['to'] = class_exists( 'WP_MCP_AI_Result_Delivery_Service' )
						? WP_MCP_AI_Result_Delivery_Service::sanitize_email_recipients( $config['to'] )
						: sanitize_email( $config['to'] );
				}
				if ( 'email' === $channel ) {
					// Presentation format: both (HTML + plain-text Markdown fallback),
					// html only, or markdown only. Defaults to 'both' so pre-existing
					// schedules gain properly formatted HTML emails without migration.
					$entry['format'] = isset( $config['format'] ) && in_array( $config['format'], array( 'both', 'html', 'markdown' ), true )
						? $config['format']
						: 'both';
				}
				if ( 'sms' === $channel && isset( $config['to'] ) ) {
					$entry['to'] = sanitize_text_field( $config['to'] );
				}
				if ( in_array( $channel, array( 'slack', 'telegram', 'discord', 'teams', 'messenger', 'whatsapp', 'google_chat' ), true ) ) {
					// Reference a Remote Sites connection (preferred — avoids credential duplication).
					if ( isset( $config['connection_id'] ) && is_string( $config['connection_id'] ) ) {
						$entry['connection_id'] = sanitize_text_field( $config['connection_id'] );
					}
					// Inline credentials (fallback when no connection is configured).
					// Tolerate JSON-encoded strings saved by older edit-modal builds
					// and coerce them into a sanitized credential array.
					if ( isset( $config[ $channel . '_credentials' ] ) ) {
						$creds = $config[ $channel . '_credentials' ];
						if ( is_string( $creds ) && '' !== trim( $creds ) ) {
							$decoded = json_decode( $creds, true );
							if ( is_array( $decoded ) ) {
								$creds = $decoded;
							}
						}
						if ( is_array( $creds ) ) {
							$entry[ $channel . '_credentials' ] = array_map( 'sanitize_text_field', $creds );
						}
					}
					if ( isset( $config['channel'] ) ) {
						$entry['channel'] = sanitize_text_field( $config['channel'] );
					}
					// Channel-specific identifier fields.
					if ( 'telegram' === $channel && isset( $config['chat_id'] ) ) {
						$entry['chat_id'] = sanitize_text_field( $config['chat_id'] );
					}
					if ( 'discord' === $channel && isset( $config['channel_id'] ) ) {
						$entry['channel_id'] = sanitize_text_field( $config['channel_id'] );
					}
					if ( 'teams' === $channel ) {
						if ( isset( $config['team_id'] ) ) {
							$entry['team_id'] = sanitize_text_field( $config['team_id'] );
						}
						if ( isset( $config['channel_id'] ) ) {
							$entry['channel_id'] = sanitize_text_field( $config['channel_id'] );
						}
					}
					if ( 'messenger' === $channel && isset( $config['recipient_id'] ) ) {
						$entry['recipient_id'] = sanitize_text_field( $config['recipient_id'] );
					}
					if ( 'whatsapp' === $channel && isset( $config['to'] ) ) {
						$entry['to'] = sanitize_text_field( $config['to'] );
					}
					if ( 'google_chat' === $channel && isset( $config['space_id'] ) ) {
						$entry['space_id'] = sanitize_text_field( $config['space_id'] );
					}
					// Chat presentation format (Telegram parse mode / markup style).
					if ( isset( $chat_formats[ $channel ] ) && isset( $config['format'] ) && in_array( $config['format'], $chat_formats[ $channel ], true ) ) {
						$entry['format'] = $config['format'];
					}
				}
				if ( 'paper_store' === $channel ) {
					if ( isset( $config['collection'] ) ) {
						$entry['collection'] = sanitize_key( $config['collection'] );
					}
					if ( isset( $config['driver'] ) ) {
						$entry['driver'] = in_array( $config['driver'], array( 'json', 'markdown_yaml' ), true ) ? $config['driver'] : 'json';
					}
					$entry['retention']  = isset( $config['retention'] ) ? max( 0, min( 100, (int) $config['retention'] ) ) : 0;
					$entry['git_commit'] = ! empty( $config['git_commit'] );
				}
				if ( 'webhook' === $channel && isset( $config['url'] ) ) {
					$url = esc_url_raw( $config['url'] );
					if ( filter_var( $url, FILTER_VALIDATE_URL ) ) {
						$entry['url'] = $url;
					}
					if ( isset( $config['secret'] ) ) {
						$entry['secret'] = sanitize_text_field( $config['secret'] );
					}
				}
				if ( 'WordPress' === $channel ) {
					$entry['post_type']         = isset( $config['post_type'] ) ? sanitize_key( $config['post_type'] ) : 'post';
					$entry['post_status']       = isset( $config['post_status'] ) ? sanitize_key( $config['post_status'] ) : 'draft';
					$entry['category']          = isset( $config['category'] ) ? absint( $config['category'] ) : 0;
					$entry['skip_if_ai_posted'] = ! isset( $config['skip_if_ai_posted'] ) || ! empty( $config['skip_if_ai_posted'] );
				}

				$sanitized[ $channel ] = $entry;
			}

			return $sanitized;
		}

		/**
		 * Return the default result_delivery structure (all channels off).
		 *
		 * @since 1.0.0
		 *
		 * @return array Default result_delivery array.
		 */
		public static function get_default_result_delivery() {
			return array(
				'on_success' => array(
					'channels' => array(),
				),
				'on_failure' => array(
					'channels' => array(),
				),
			);
		}

		/**
		 * Deliver a schedule result (success or failure) to configured channels.
		 *
		 * Bridges the Schedule Manager to {@see WP_MCP_AI_Result_Delivery_Service}.
		 * Called from {@see dispatch()} after record_run() completes.
		 *
		 * @since 1.0.0
		 *
		 * @param string              $schedule_id Schedule identifier.
		 * @param array               $schedule    Schedule record.
		 * @param bool                $success     Whether the run succeeded.
		 * @param string              $error_msg   Error message (only relevant on failure).
		 * @param array<string,mixed> $action_log  Raw action log from the dispatcher.
		 */
		protected static function deliver_result( $schedule_id, array $schedule, $success, $error_msg, array $action_log ) {
			if ( ! class_exists( 'WP_MCP_AI_Result_Delivery_Service' ) ) {
				// Fall back to legacy notification if service is not loaded.
				if ( ! $success ) {
					if ( ! empty( $schedule['notify_on_failure'] ) && ! empty( $schedule['notify_email'] ) ) {
						self::send_failure_notification( $schedule, $error_msg );
					}
					if ( ! empty( $schedule['notify_channels'] ) && is_array( $schedule['notify_channels'] ) ) {
						self::send_channel_failure_notification( $schedule, $error_msg );
					}
				}
				return;
			}

			$delivery_statuses = array();
			if ( $success ) {
				$envelope = self::get_latest_result( $schedule_id );
				if ( $envelope ) {
					$delivery_statuses = WP_MCP_AI_Result_Delivery_Service::deliver_success( $schedule_id, $envelope, $schedule, $action_log );
				}
			} else {
				$delivery_statuses = WP_MCP_AI_Result_Delivery_Service::deliver_failure( $schedule_id, $error_msg, $schedule );
			}

			// Append delivery status to the most recent run history entry.
			if ( ! empty( $delivery_statuses ) ) {
				self::append_delivery_to_history( $schedule_id, $delivery_statuses );
				self::append_delivery_to_results( $schedule_id, $delivery_statuses );
			}
		}

		/**
		 * Append per-channel delivery status to the most recent run history entry.
		 *
		 * @since 1.0.0
		 *
		 * @param string $schedule_id       Schedule identifier.
		 * @param array  $delivery_statuses Per-channel delivery statuses from the service.
		 */
		protected static function append_delivery_to_history( $schedule_id, array $delivery_statuses ) {
			$history = self::load_history();
			$id      = (string) $schedule_id;

			if ( empty( $history[ $id ] ) || ! is_array( $history[ $id ] ) ) {
				return;
			}

			// Get the most recent entry.
			$last_key = array_key_last( $history[ $id ] );
			if ( null === $last_key || ! isset( $history[ $id ][ $last_key ] ) ) {
				return;
			}

			$history[ $id ][ $last_key ]['delivery'] = $delivery_statuses;
			self::save_history( $history );
		}

		/**
		 * Append per-channel delivery status to the most recent result envelope.
		 *
		 * @since 1.0.0
		 *
		 * @param string $schedule_id       Schedule identifier.
		 * @param array  $delivery_statuses Per-channel delivery statuses.
		 */
		protected static function append_delivery_to_results( $schedule_id, array $delivery_statuses ) {
			$results = self::load_results();
			$id      = (string) $schedule_id;

			if ( empty( $results[ $id ] ) || ! is_array( $results[ $id ] ) ) {
				return;
			}

			// Get the most recent envelope.
			$last_key = array_key_last( $results[ $id ] );
			if ( null === $last_key || ! isset( $results[ $id ][ $last_key ] ) ) {
				return;
			}

			$results[ $id ][ $last_key ]['delivery'] = $delivery_statuses;
			self::save_results( $results );
		}

		/**
		 * Build a structured result envelope from a dispatcher's raw action log.
		 *
		 * The envelope shape — summary / data / render / response — is the
		 * contract consumed by the Scheduled Result widget and block, the REST
		 * controller, the `get_schedule_latest_result` / `render_schedule_result`
		 * tools, and the Result Delivery Service for email/chat/SMS/webhook/etc.
		 *
		 * The `response` field (added 1.x) carries the substantive output the
		 * schedule produced — the AI reply, the last tool result, or the final
		 * node output — so delivery channels can include the actual answer, not
		 * just a "1 step completed" execution log.
		 *
		 * @since 1.0.0
		 *
		 * @param array  $schedule      Schedule record (post-sanitize).
		 * @param array  $action_log    Action log produced by the dispatcher.
		 * @param bool   $success       Whether the run succeeded.
		 * @param string $error_msg     Error message if the run failed.
		 * @return array Envelope: { summary, data, render, response, generated_at, status, duration?, error }.
		 */
		public static function build_result_envelope( array $schedule, array $action_log, $success, $error_msg ) {
			$schedule_type = isset( $schedule['schedule_type'] ) ? (string) $schedule['schedule_type'] : self::TYPE_TASK;
			$widget_mode   = isset( $schedule['display']['widget_defaults']['render_mode'] )
				? (string) $schedule['display']['widget_defaults']['render_mode']
				: 'summary-card';

			$summary  = '';
			$data     = array();
			$render   = 'text';
			$response = '';

			if ( ! $success ) {
				$summary = $error_msg ? (string) $error_msg : __( 'Schedule run failed.', 'mcp-ai-wpoos-pro' );
				$render  = 'text';
			} else {
				switch ( $schedule_type ) {
					case self::TYPE_ASSISTANT_RUN:
						// Prefer the untruncated full_response when available; fall
						// back to the truncated version for backward compatibility.
						$full_response = isset( $action_log['assistant']['full_response'] )
							? (string) $action_log['assistant']['full_response']
							: '';
						$truncated     = isset( $action_log['assistant']['response'] )
							? (string) $action_log['assistant']['response']
							: '';
						$response      = '' !== $full_response ? $full_response : $truncated;
						$summary       = $response
							? wp_trim_words( wp_strip_all_tags( $response ), 25, '…' )
							: __( 'Assistant run completed.', 'mcp-ai-wpoos-pro' );
						$data          = array(
							'response'     => $truncated,
							'assistant_id' => isset( $action_log['assistant']['assistant_id'] ) ? (int) $action_log['assistant']['assistant_id'] : 0,
							'is_agentic'   => ! empty( $action_log['assistant']['is_agentic'] ),
						);
						$render        = 'markdown';
						break;

					case self::TYPE_WORKFLOW:
						$steps   = isset( $action_log['steps'] ) && is_array( $action_log['steps'] ) ? $action_log['steps'] : array();
						$summary = sprintf(
							/* translators: %d: step count */
							_n( '%d workflow step completed.', '%d workflow steps completed.', count( $steps ), 'mcp-ai-wpoos-pro' ),
							count( $steps )
						);
						$data   = array(
							'steps' => $steps,
						);
						$render = 'list';

						// Build the response from the last step's result. When the
						// last step's result is a string, use it directly; otherwise
						// collect text from all steps in order for a composite output.
						if ( ! empty( $steps ) ) {
							$last_idx = max( array_keys( $steps ) );
							$last     = isset( $steps[ $last_idx ] ) && is_array( $steps[ $last_idx ] ) ? $steps[ $last_idx ] : array();
							$last_res = isset( $last['result'] ) ? $last['result'] : null;
							if ( is_string( $last_res ) && '' !== $last_res ) {
								$response = (string) $last_res;
							} else {
								// Composite: concatenate all string step results.
								$parts = array();
								foreach ( $steps as $step ) {
									if ( ! is_array( $step ) ) {
										continue;
									}
									$sr = isset( $step['result'] ) ? $step['result'] : null;
									if ( is_string( $sr ) && '' !== $sr ) {
										$parts[] = $sr;
									}
								}
								$response = implode( "\n\n", $parts );

								// Fallback: when no step produced a string result,
								// build a human-readable summary from structured
								// result data so email/chat recipients see useful
								// output instead of an empty body.
								if ( '' === $response ) {
									$response = self::build_workflow_structured_response( $steps );
								}
							}
						}
						break;

					case self::TYPE_CHANNEL_BROADCAST:
						$broadcast = isset( $action_log['broadcast'] ) && is_array( $action_log['broadcast'] ) ? $action_log['broadcast'] : array();
						$channels  = isset( $broadcast['channels'] ) && is_array( $broadcast['channels'] ) ? $broadcast['channels'] : array();
						$summary   = sprintf(
							/* translators: %d: channel count */
							_n( 'Broadcast delivered to %d channel.', 'Broadcast delivered to %d channels.', count( $channels ), 'mcp-ai-wpoos-pro' ),
							count( $channels )
						);
						$data   = $broadcast;
						$render = 'list';
						break;

					case self::TYPE_WORKFLOW_BUILDER:
						$summary = __( 'Workflow builder run completed.', 'mcp-ai-wpoos-pro' );
						$data    = array(
							'workflow_builder_id' => isset( $action_log['workflow_builder_id'] ) ? (string) $action_log['workflow_builder_id'] : '',
						);
						$render  = 'text';

						// Build the response from the last agent/tool node's output.
						// dispatch_workflow_builder() stores its result in the action
						// log under a structured key. We walk the node results in
						// reverse order to find the first tool/agent node with a
						// string result and use that as the response.
						if ( isset( $action_log['nodes'] ) && is_array( $action_log['nodes'] ) ) {
							$node_results = $action_log['nodes'];
						} else {
							// Fallback: check if the whole action_log is the node
							// results map returned by dispatch_workflow_builder().
							$node_results = $action_log;
						}
						foreach ( array_reverse( $node_results ) as $node ) {
							if ( ! is_array( $node ) ) {
								continue;
							}
							$node_result = isset( $node['result'] ) ? $node['result'] : null;
							if ( is_string( $node_result ) && '' !== $node_result ) {
								$response = $node_result;
								break;
							}
							if ( is_array( $node_result ) && isset( $node_result['output'] ) && is_string( $node_result['output'] ) ) {
								$response = $node_result['output'];
								break;
							}
						}
						break;

					case self::TYPE_TASK:
					default:
						$summary = isset( $action_log['hook'] )
							/* translators: %s: WordPress action hook */
							? sprintf( __( 'Hook fired: %s', 'mcp-ai-wpoos-pro' ), (string) $action_log['hook'] )
							: __( 'Task completed.', 'mcp-ai-wpoos-pro' );
						$data   = $action_log;
						$render = 'text';
						break;
				}
			}

			// If the widget defaults indicate a specific mode, honour it as the canonical render hint.
			if ( $widget_mode ) {
				$mode_to_render = array(
					'summary-card' => $render,
					'list'         => 'list',
					'table'        => 'table',
					'metric'       => 'metric',
					'timeline'     => 'timeline',
					'raw'          => 'text',
				);
				if ( isset( $mode_to_render[ $widget_mode ] ) ) {
					$render = $mode_to_render[ $widget_mode ];
				}
			}

			$envelope = array(
				'summary'      => (string) $summary,
				'data'         => is_array( $data ) ? $data : array(),
				'render'       => $render,
				'response'     => (string) $response,
				'status'       => $success ? 'success' : 'failure',
				'error'        => $success ? '' : (string) $error_msg,
				'generated_at' => time(),
			);

			/**
			 * Filter the structured result envelope before it is stored.
			 *
			 * Integrators can shape the envelope per schedule type — for instance,
			 * an assistant_run that returns JSON can populate `data.items` so the
			 * Scheduled Result widget renders a list, or inject a curated
			 * `response` string for delivery to external channels.
			 *
			 * @since 1.0.0
			 *
			 * @param array  $envelope      The envelope about to be stored.
			 * @param array  $schedule      Schedule record.
			 * @param array  $action_log    Dispatcher's structured action log.
			 * @param bool   $success       Whether the run succeeded.
			 */
			return (array) apply_filters( 'wp_mcp_ai_pro_schedule_result_envelope', $envelope, $schedule, $action_log, $success );
		}

		/**
		 * Build a human-readable text response from structured workflow step
		 * results when no step produced a plain string output.
		 *
		 * Walks each step's result array and extracts descriptive fields
		 * (notice, message, total_count, item lists with title/name) into a
		 * readable summary suitable for email, chat, and SMS delivery.
		 *
		 * @since  1.1.33
		 * @param  array $steps Workflow step results from the action log.
		 * @return string Human-readable summary text.
		 */
		protected static function build_workflow_structured_response( array $steps ) {
			$lines = array();

			foreach ( $steps as $idx => $step ) {
				if ( ! is_array( $step ) ) {
					continue;
				}
				$result = isset( $step['result'] ) ? $step['result'] : null;
				if ( ! is_array( $result ) ) {
					continue;
				}

				$label = isset( $step['label'] ) ? (string) $step['label'] : '';

				// Step header.
				if ( '' !== $label ) {
					$lines[] = "\n## {$label}";
				}

				// Notice / message — often the most useful field.
				$notice = isset( $result['notice'] ) ? (string) $result['notice'] : '';
				if ( '' !== $notice ) {
					$lines[] = $notice;
				}
				$message = isset( $result['message'] ) ? (string) $result['message'] : '';
				if ( '' !== $message && $message !== $notice ) {
					$lines[] = $message;
				}

				// Count summary.
				$total = isset( $result['total_count'] ) ? (int) $result['total_count'] : 0;
				$count = isset( $result['count'] ) ? (int) $result['count'] : 0;
				if ( $total > 0 || $count > 0 ) {
					$display_count = $total > 0 ? $total : $count;
					$lines[]       = sprintf(
					/* translators: %d: number of items found */
						_n( '%d result found.', '%d results found.', $display_count, 'mcp-ai-wpoos-pro' ),
						$display_count
					);
				}

				// Item list — look for common array keys that hold lists.
				$item_keys = array( 'jobs', 'products', 'orders', 'posts', 'items', 'results', 'files', 'records' );
				foreach ( $item_keys as $item_key ) {
					if ( ! empty( $result[ $item_key ] ) && is_array( $result[ $item_key ] ) ) {
						$items = $result[ $item_key ];

						// Deliver the full result set, not a five-item summary. The
						// search tools cap at 50 postings, so 50 is the natural
						// default; brevity-constrained channels choose the summary
						// template instead of relying on this response being short.
						/**
						 * Filters the number of list items included in a workflow
						 * delivery response before the “… and N more.” line.
						 *
						 * @since 1.1.83
						 *
						 * @param int $item_cap Maximum items per list.
						 */
						$item_cap    = (int) apply_filters( 'wp_mcp_ai_pro_workflow_response_item_cap', 50 );
						$max_display = min( max( 1, $item_cap ), count( $items ) );
						$item_lines  = array();
						for ( $i = 0; $i < $max_display; $i++ ) {
							if ( ! is_array( $items[ $i ] ) ) {
								continue;
							}
							$name = isset( $items[ $i ]['title'] )
							? (string) $items[ $i ]['title']
							: ( isset( $items[ $i ]['name'] ) ? (string) $items[ $i ]['name'] : '' );
							if ( '' !== $name ) {
								// Append the same decision-driving details a freelancer
								// scans a listing for: budget, contract type, and
								// recency — so the digest shows real job info, not
								// bare titles.
								$details = array();

								$budget = isset( $items[ $i ]['budget'] ) ? $items[ $i ]['budget'] : null;
								if ( is_array( $budget ) && isset( $budget['amount'] ) && is_numeric( $budget['amount'] ) ) {
									$details[] = '$' . number_format( (float) $budget['amount'], 0 );
								} elseif ( is_numeric( $budget ) && (float) $budget > 0 ) {
									$details[] = '$' . number_format( (float) $budget, 0 );
								}

								$job_type = isset( $items[ $i ]['job_type'] ) ? (string) $items[ $i ]['job_type'] : '';
								if ( 'hourly' === $job_type ) {
									$details[] = __( 'Hourly', 'mcp-ai-wpoos-pro' );
								} elseif ( '' !== $job_type ) {
									$details[] = __( 'Fixed-price', 'mcp-ai-wpoos-pro' );
								}

								$published = isset( $items[ $i ]['published'] ) ? (string) $items[ $i ]['published'] : '';
								if ( '' !== $published ) {
									if ( preg_match( '/^\d{4}-\d{2}-\d{2}T/', $published ) ) {
										$timestamp = strtotime( $published );
										if ( false !== $timestamp ) {
											$details[] = date_i18n( get_option( 'date_format' ), $timestamp );
										}
									} else {
										$details[] = $published;
									}
								}

								if ( ! empty( $details ) ) {
									$name .= ' — ' . implode( ' · ', $details );
								}

								$item_lines[] = ( $i + 1 ) . '. ' . $name;

								// The listing URL is what makes the result actionable —
								// carry it as an indented line under each item.
								$url = isset( $items[ $i ]['url'] ) ? (string) $items[ $i ]['url'] : '';
								if ( '' !== $url ) {
									$item_lines[] = '   ' . $url;
								}
							}
						}
						if ( ! empty( $item_lines ) ) {
							$lines = array_merge( $lines, $item_lines );
						}
						$remaining = count( $items ) - $max_display;
						if ( $remaining > 0 ) {
							$lines[] = sprintf(
							/* translators: %d: number of additional items */
								__( '… and %d more.', 'mcp-ai-wpoos-pro' ),
								$remaining
							);
						}
						// Only process the first matching item key.
						break;
					}
				}
			}

			return '' !== implode( '', $lines ) ? implode( "\n", $lines ) : '';
		}

		/**
		 * Persist a result envelope for a schedule.
		 *
		 * @since 1.0.0
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param array  $envelope    Sanitized envelope.
		 * @param array  $schedule    Schedule record (for retention).
		 */
		protected static function store_result_envelope( $schedule_id, array $envelope, array $schedule ) {
			$results = self::load_results();

			if ( ! isset( $results[ $schedule_id ] ) || ! is_array( $results[ $schedule_id ] ) ) {
				$results[ $schedule_id ] = array();
			}

			$results[ $schedule_id ][] = $envelope;

			$retention = isset( $schedule['display']['result_retention'] )
				? (int) $schedule['display']['result_retention']
				: self::DEFAULT_RESULT_RETENTION;
			/** This filter is documented above. */
			$retention = (int) apply_filters( 'wp_mcp_ai_pro_schedule_result_retention', $retention, $schedule_id, $schedule );
			$retention = max( 1, min( 100, $retention ) );

			if ( count( $results[ $schedule_id ] ) > $retention ) {
				$results[ $schedule_id ] = array_slice( $results[ $schedule_id ], - $retention );
			}

			self::save_results( $results );

			/**
			 * Fires after a result envelope is stored.
			 *
			 * Observability / cache-bumping subscribers should listen here.
			 *
			 * @since 1.0.0
			 *
			 * @param string $schedule_id Schedule ID.
			 * @param array  $envelope    The envelope that was stored.
			 * @param array  $schedule    Schedule record at the time of recording.
			 */
			do_action( 'wp_mcp_ai_pro_schedule_result_recorded', $schedule_id, $envelope, $schedule );
		}

		/**
		 * Return the latest result envelope for a schedule.
		 *
		 * @since 1.0.0
		 *
		 * @param string $schedule_id Schedule ID.
		 * @return array|null Envelope or null if none recorded yet.
		 */
		public static function get_latest_result( $schedule_id ) {
			$results = self::load_results();
			$id      = (string) $schedule_id;
			if ( ! isset( $results[ $id ] ) || ! is_array( $results[ $id ] ) || empty( $results[ $id ] ) ) {
				return null;
			}
			$envelope = end( $results[ $id ] );
			return is_array( $envelope ) ? $envelope : null;
		}

		/**
		 * Return the last N result envelopes for a schedule (newest first).
		 *
		 * @since 1.0.0
		 *
		 * @param string $schedule_id Schedule ID.
		 * @param int    $limit       Maximum number of envelopes to return.
		 * @return array Envelopes, newest first.
		 */
		public static function get_results( $schedule_id, $limit = 10 ) {
			$results = self::load_results();
			$id      = (string) $schedule_id;
			if ( ! isset( $results[ $id ] ) || ! is_array( $results[ $id ] ) ) {
				return array();
			}
			$slice = array_reverse( $results[ $id ] );
			$limit = max( 1, min( 100, (int) $limit ) );
			return array_slice( $slice, 0, $limit );
		}

		/**
		 * Clear the result store for a schedule.
		 *
		 * @since 1.0.0
		 *
		 * @param string $schedule_id Schedule ID.
		 */
		public static function clear_results( $schedule_id ) {
			$results = self::load_results();
			unset( $results[ (string) $schedule_id ] );
			self::save_results( $results );
		}

		/**
		 * Trigger a synchronous "preview" run that only updates the result store,
		 * never the history ring buffer. Used by the block editor's preview button.
		 *
		 * @since 1.0.0
		 *
		 * @param string $schedule_id Schedule ID.
		 * @return array|WP_Error Envelope on success, WP_Error otherwise.
		 */
		public static function trigger_preview( $schedule_id ) {
			$schedule = self::get_schedule( $schedule_id );
			if ( ! $schedule ) {
				return new WP_Error(
					'not_found',
					/* translators: %s: schedule ID */
					sprintf( __( 'Schedule "%s" not found.', 'mcp-ai-wpoos-pro' ), $schedule_id )
				);
			}

			$schedule_type = isset( $schedule['schedule_type'] ) ? $schedule['schedule_type'] : self::TYPE_TASK;
			$start         = microtime( true );
			$action_log    = array(
				'type'    => $schedule_type,
				'preview' => true,
			);
			$success       = true;
			$error_msg     = '';

			try {
				switch ( $schedule_type ) {
					case self::TYPE_WORKFLOW:
						$result = self::dispatch_workflow( $schedule, $schedule_id );
						if ( is_wp_error( $result ) ) {
							$success   = false;
							$error_msg = $result->get_error_message();
						} else {
							$action_log['steps'] = is_array( $result ) ? $result : array();
						}
						break;
					case self::TYPE_ASSISTANT_RUN:
						$result = self::dispatch_assistant_run( $schedule, $schedule_id );
						if ( is_wp_error( $result ) ) {
							$success   = false;
							$error_msg = $result->get_error_message();
						} else {
							$action_log['assistant'] = is_array( $result ) ? $result : array();
						}
						break;
					default:
						$success   = false;
						$error_msg = __( 'Preview is only supported for workflow and assistant_run schedules.', 'mcp-ai-wpoos-pro' );
						break;
				}
			} catch ( Throwable $e ) {
				$success   = false;
				$error_msg = $e->getMessage();
			}

			$duration               = round( microtime( true ) - $start, 3 );
			$action_log['duration'] = $duration;

			$envelope             = self::build_result_envelope( $schedule, $action_log, $success, $error_msg );
			$envelope['preview']  = true;
			$envelope['duration'] = $duration;

			self::store_result_envelope( $schedule_id, $envelope, $schedule );

			return $envelope;
		}

		/**
		 * Redact a schedule record for REST display.
		 *
		 * Strips credential-bearing blocks (broadcast config, assistant config,
		 * result delivery, notify emails) before a schedule record leaves the
		 * capability-gated REST surface. Credentials are write-only: the SPA
		 * updates schedules with partial payloads and never needs them echoed back.
		 *
		 * @since 1.2.8
		 *
		 * @param array $schedule Schedule record.
		 * @return array Redacted schedule record.
		 */
		public static function redact_schedule_for_public( array $schedule ) {
			$sensitive = array(
				'broadcast_config',
				'assistant_config',
				'result_delivery',
				'notify_email',
				'callback_secret',
				'notify_channel_credentials',
			);

			foreach ( $sensitive as $key ) {
				if ( isset( $schedule[ $key ] ) ) {
					unset( $schedule[ $key ] );
				}
			}

			return $schedule;
		}

		/**
		 * Public-facing redaction: trim a stored envelope to allow-listed fields.
		 *
		 * Used by the REST controller and the renderer when surfacing results to
		 * unauthenticated visitors. Fields not on the allow-list are removed.
		 *
		 * @since 1.0.0
		 *
		 * @param array $envelope      The full stored envelope.
		 * @param array $schedule      Schedule record.
		 * @return array Redacted envelope.
		 */
		public static function redact_envelope_for_public( array $envelope, array $schedule ) {
			$public_render = ! empty( $schedule['display']['public_render'] );
			if ( ! $public_render ) {
				return array(
					'summary'      => '',
					'data'         => array(),
					'render'       => 'text',
					'response'     => '',
					'status'       => 'forbidden',
					'error'        => '',
					'generated_at' => isset( $envelope['generated_at'] ) ? (int) $envelope['generated_at'] : 0,
				);
			}

			$allowed = isset( $schedule['display']['public_fields'] ) && is_array( $schedule['display']['public_fields'] )
				? $schedule['display']['public_fields']
				: array();

			// summary + render hint + generated_at are always public when public_render is on.
			$redacted = array(
				'summary'      => isset( $envelope['summary'] ) ? (string) $envelope['summary'] : '',
				'data'         => array(),
				'render'       => isset( $envelope['render'] ) ? (string) $envelope['render'] : 'text',
				'response'     => '',
				'status'       => isset( $envelope['status'] ) ? (string) $envelope['status'] : 'success',
				'error'        => '',
				'generated_at' => isset( $envelope['generated_at'] ) ? (int) $envelope['generated_at'] : 0,
			);

			// Apply allow-list to the data tree. Each allowed entry is a dotted path; we copy that path through.
			foreach ( $allowed as $path ) {
				if ( 'summary' === $path || 'response' === $path ) {
					continue; // Already included in redacted base; handled below.
				}
				$value = self::extract_path( $envelope, $path );
				if ( null !== $value ) {
					self::assign_path( $redacted, $path, $value );
				}
			}

			// The `response` field is a top-level envelope key alongside
			// `summary`.  Include it when the allow-list explicitly lists
			// "response" or "data.response".
			if ( in_array( 'response', $allowed, true ) || in_array( 'data.response', $allowed, true ) ) {
				$redacted['response'] = isset( $envelope['response'] ) ? (string) $envelope['response'] : '';
			}

			/**
			 * Last-chance filter to redact the public envelope.
			 *
			 * @since 1.0.0
			 *
			 * @param array $redacted Redacted envelope.
			 * @param array $envelope Full envelope.
			 * @param array $schedule Schedule record.
			 */
			return (array) apply_filters( 'wp_mcp_ai_pro_schedule_public_result', $redacted, $envelope, $schedule );
		}

		/**
		 * Walk a dotted path into a nested array. Returns null when any segment is missing.
		 *
		 * @since 1.0.0
		 *
		 * @param array  $source Source array.
		 * @param string $path   Dotted path (e.g. "data.items").
		 * @return mixed Value at the path, or null if not present.
		 */
		protected static function extract_path( array $source, $path ) {
			$segments = explode( '.', (string) $path );
			$current  = $source;
			foreach ( $segments as $segment ) {
				if ( '' === $segment ) {
					return null;
				}
				if ( ! is_array( $current ) || ! array_key_exists( $segment, $current ) ) {
					return null;
				}
				$current = $current[ $segment ];
			}
			return $current;
		}

		/**
		 * Assign a value into a dotted path within a nested array (creating sub-arrays as needed).
		 *
		 * @since 1.0.0
		 *
		 * @param array  $target Reference to the array to mutate.
		 * @param string $path   Dotted path.
		 * @param mixed  $value  Value to assign.
		 */
		protected static function assign_path( array &$target, $path, $value ) {
			$segments = explode( '.', (string) $path );
			$ref      = &$target;
			foreach ( $segments as $segment ) {
				if ( '' === $segment ) {
					return;
				}
				if ( ! isset( $ref[ $segment ] ) || ! is_array( $ref[ $segment ] ) ) {
					$ref[ $segment ] = array();
				}
				$ref = &$ref[ $segment ];
			}
			$ref = $value;
		}

		/**
		 * Load the result-store from options (with cache).
		 *
		 * @since 1.0.0
		 *
		 * @return array Results keyed by schedule ID.
		 */
		protected static function load_results() {
			if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) && WP_MCP_AI_Cache_Helper::is_caching_enabled() ) {
				$cached = WP_MCP_AI_Cache_Helper::get( 'pro_schedule_results' );
				if ( false !== $cached && is_array( $cached ) ) {
					return $cached;
				}
			}
			$data    = get_option( self::RESULTS_OPTION, array() );
			$results = is_array( $data ) ? $data : array();
			if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) && WP_MCP_AI_Cache_Helper::is_caching_enabled() ) {
				WP_MCP_AI_Cache_Helper::set( 'pro_schedule_results', $results, 30 );
			}
			return $results;
		}

		/**
		 * Persist the result-store and invalidate the cache.
		 *
		 * @since 1.0.0
		 *
		 * @param array $results Results array to store.
		 */
		protected static function save_results( array $results ) {
			$existing = get_option( self::RESULTS_OPTION, null );
			if ( null === $existing ) {
				add_option( self::RESULTS_OPTION, $results, '', 'no' );
			} else {
				update_option( self::RESULTS_OPTION, $results );
			}
			if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) ) {
				WP_MCP_AI_Cache_Helper::delete( 'pro_schedule_results' );
			}
		}

		/**
		 * Resolve {{node_X.field}} template variables in tool node arguments.
		 *
		 * Walks through argument values and replaces {{node_id.field_name}}
		 * placeholders with actual values from previously executed node results.
		 *
		 * @since 1.0.0
		 *
		 * @param array $arguments    Tool node arguments (may contain {{placeholders}}).
		 * @param array $node_results Previously executed node results keyed by node ID.
		 * @return array Arguments with template variables resolved.
		 */
		protected static function resolve_node_template_variables( $arguments, $node_results ) {
			foreach ( $arguments as $key => $value ) {
				if ( ! is_string( $value ) ) {
					continue;
				}
				if ( preg_match( '/\{\{(\w+)\.(\w+)\}\}/', $value, $matches ) ) {
					$source_node  = $matches[1];
					$source_field = $matches[2];
					if ( isset( $node_results[ $source_node ]['result'][ $source_field ] ) ) {
						$arguments[ $key ] = $node_results[ $source_node ]['result'][ $source_field ];
					}
				}
			}
			return $arguments;
		}
	}

	WP_MCP_AI_Pro_Schedule_Manager::init();
}
