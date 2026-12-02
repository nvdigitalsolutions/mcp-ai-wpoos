#!/usr/bin/env php
<?php
/**
 * NV oOS Queue Worker — Processes async jobs from the job queue.
 *
 * Consumes jobs from the custom DB table (wp_mcp_ai_concurrent_jobs) or
 * RabbitMQ (when available) and executes them outside the WordPress
 * request lifecycle.
 *
 * ## Usage
 *
 *   # Process one batch from DB queue and exit
 *   php bin/queue-worker.php
 *
 *   # Process from RabbitMQ (Cloudways with RabbitMQ enabled)
 *   php bin/queue-worker.php --rabbitmq
 *
 *   # Run as daemon (continuous loop)
 *   php bin/queue-worker.php --daemon
 *
 *   # RabbitMQ daemon
 *   php bin/queue-worker.php --rabbitmq --daemon --memory-limit=256M
 *
 *   # Limit memory usage
 *   php bin/queue-worker.php --memory-limit=256M
 *
 *   # Process a maximum number of jobs then exit
 *   php bin/queue-worker.php --max-jobs=50
 *
 *   # Run for a maximum time then exit
 *   php bin/queue-worker.php --timeout=300
 *
 * ## Deployment
 *
 * ### Cloudways Flexible (VPS) — DB Queue
 * Add to Cloudways Cron (every 1 minute):
 *   php /home/master/applications/{app}/public_html/wp-content/plugins/mcp-ai-wpoos/bin/queue-worker.php --timeout=55
 * The script acquires an exclusive lock, so overlapping cron invocations are safe.
 *
 * ### Cloudways Flexible (VPS) — RabbitMQ
 * Add to Cloudways Cron (every 1 minute):
 *   php /home/master/applications/{app}/public_html/wp-content/plugins/mcp-ai-wpoos/bin/queue-worker.php --rabbitmq --timeout=55
 *
 * ### Cloudways Autonomous (Kubernetes)
 * Run as a long-lived daemon process:
 *   php bin/queue-worker.php --daemon --memory-limit=256M
 *   php bin/queue-worker.php --rabbitmq --daemon --memory-limit=256M
 *
 * ### Systemd (self-hosted)
 * See docs/operations/queue-worker-systemd.md for a systemd unit file example.
 *
 * ## Signal Handling
 *
 * SIGTERM / SIGINT: Graceful shutdown — finish current job, acknowledge, exit.
 * SIGHUP: Reload configuration (not yet implemented).
 *
 * @package   WP_MCP_AI
 * @since     1.1.37
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- CLI script, not a web request.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writes to STDOUT/STDERR console streams, not the filesystem.
// phpcs:disable WordPress.PHP.IniSet -- CLI script applies the user-supplied --memory-limit flag; wp_raise_memory_limit() does not accept arbitrary values.

// ─── Parse CLI arguments ─────────────────────────────────────────────
$options = getopt(
	'',
	array(
		'daemon',
		'rabbitmq',
		'memory-limit:',
		'max-jobs:',
		'timeout:',
		'batch-size:',
		'queue:',
		'help',
	)
);

if ( isset( $options['help'] ) ) {
	echo "NV oOS Queue Worker\n\n";
	echo "Usage: php bin/queue-worker.php [options]\n\n";
	echo "Options:\n";
	echo "  --daemon            Run continuously (default: process one batch and exit)\n";
	echo "  --rabbitmq          Consume from RabbitMQ instead of DB queue\n";
	echo "  --memory-limit=N    Set memory limit (e.g., 256M)\n";
	echo "  --max-jobs=N        Exit after processing N jobs\n";
	echo "  --timeout=N         Exit after N seconds\n";
	echo "  --batch-size=N      Process N jobs per batch (default: 3)\n";
	echo "  --queue=LIST        Comma-separated RabbitMQ queue keys to consume\n";
	echo "                      (default: all tool execution queues; e.g. ml.train,ml.predict)\n";
	echo "  --help              Show this help\n";
	exit( 0 );
}

// WordPress is not bootstrapped yet at this point, so WordPress helpers
// (absint(), apply_filters()) are unavailable. Cast CLI values directly;
// the batch-size filter default is applied after wp-load.php below.
$is_daemon    = isset( $options['daemon'] );
$use_rabbitmq = isset( $options['rabbitmq'] );
$max_jobs     = isset( $options['max-jobs'] ) ? (int) $options['max-jobs'] : 0;
$timeout      = isset( $options['timeout'] ) ? (int) $options['timeout'] : 0;
$memory_limit = isset( $options['memory-limit'] ) ? (string) $options['memory-limit'] : '256M';
$batch_size   = isset( $options['batch-size'] ) ? (int) $options['batch-size'] : 0;
$queue_keys   = array();

if ( isset( $options['queue'] ) && is_string( $options['queue'] ) && '' !== $options['queue'] ) {
	$queue_keys = array_values(
		array_filter(
			array_map( 'trim', explode( ',', $options['queue'] ) ),
			static function ( $key ) {
				return '' !== $key;
			}
		)
	);
}

// ─── Bootstrap WordPress ─────────────────────────────────────────────
// Find WordPress root. This script lives in bin/ under the plugin dir.
$plugin_dir = dirname( __DIR__ );

// Try standard WordPress directory structures.
$wp_roots = array(
	dirname( $plugin_dir, 3 ),          // wp-content/plugins/mcp-ai-wpoos/bin → ABSPATH.
	dirname( $plugin_dir, 4 ),          // Nested: wp-content/plugins/vendor/mcp-ai-wpoos/bin.
	dirname( dirname( $plugin_dir ) ),  // One level up from plugin dir.
);

$wp_root = null;
foreach ( $wp_roots as $candidate ) {
	if ( file_exists( $candidate . '/wp-load.php' ) ) {
		$wp_root = $candidate;
		break;
	}
}

if ( null === $wp_root ) {
	fwrite( STDERR, "Error: Could not find WordPress installation.\n" );
	fwrite( STDERR, 'Searched: ' . implode( ', ', $wp_roots ) . "\n" );
	exit( 1 );
}

// Minimal WordPress load.
define( 'WP_USE_THEMES', false );
define( 'WP_ADMIN', false );

// Suppress debug output in CLI mode.
if ( ! defined( 'WP_DEBUG_DISPLAY' ) ) {
	define( 'WP_DEBUG_DISPLAY', false );
}

require_once $wp_root . '/wp-load.php';

// Apply the batch-size filter now that WordPress is loaded (0 = flag omitted).
if ( 0 === $batch_size ) {
	$batch_size = (int) apply_filters( 'wp_mcp_ai_queue_worker_batch_size', 3 );
}

// ─── Verify plugin is loaded ─────────────────────────────────────────
if ( ! class_exists( 'WP_MCP_AI_Job_Queue_Manager' ) ) {
	fwrite( STDERR, "Error: NV oOS plugin is not loaded.\n" );
	exit( 1 );
}

// ─── Set memory limit ─────────────────────────────────────────────────
ini_set( 'memory_limit', $memory_limit );

// ─── File lock to prevent overlapping workers ────────────────────────
$lock_file = sys_get_temp_dir() . '/nvoos-queue-worker.lock';
$lock_fh   = fopen( $lock_file, 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

if ( ! $lock_fh ) {
	fwrite( STDERR, "Error: Could not open lock file: $lock_file\n" );
	exit( 1 );
}

if ( ! flock( $lock_fh, LOCK_EX | LOCK_NB ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_flock
	// Another worker is already running.
	fwrite( STDERR, "Another queue worker is already running. Exiting.\n" );
	fclose( $lock_fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	exit( 0 );
}

// ─── Heartbeat: signal that a queue worker is active ──────────────────
// The QueueClient adapter checks this transient to suppress the
// Action Scheduler fallback enqueue when a dedicated worker is running.
if ( $use_rabbitmq ) {
	set_transient( 'wp_mcp_ai_queue_worker_heartbeat', time(), 120 );
}

// ─── Signal handling for graceful shutdown ───────────────────────────
$should_exit = false;

if ( function_exists( 'pcntl_signal' ) ) {
	pcntl_signal(
		SIGTERM,
		function () use ( &$should_exit ) {
			fwrite( STDOUT, "Received SIGTERM, shutting down gracefully...\n" );
			$should_exit = true;
		}
	);

	pcntl_signal(
		SIGINT,
		function () use ( &$should_exit ) {
			fwrite( STDOUT, "Received SIGINT, shutting down gracefully...\n" );
			$should_exit = true;
		}
	);
}

// ─── Worker loop ─────────────────────────────────────────────────────
$start_time      = time();
$jobs_processed  = 0;
$batch_processed = 0;
$sleep_seconds   = $is_daemon ? 1 : 0; // Daemon polls every 1s; one-shot exits after processing.

fwrite(
	STDOUT,
	sprintf(
		"[%s] NV oOS Queue Worker started. Mode: %s, Daemon: %s, Memory limit: %s, Max jobs: %s, Timeout: %s\n",
		gmdate( 'Y-m-d H:i:s' ),
		$use_rabbitmq ? 'RabbitMQ' : 'DB',
		$is_daemon ? 'yes' : 'no',
		$memory_limit,
		$max_jobs > 0 ? $max_jobs : 'unlimited',
		$timeout > 0 ? "${timeout}s" : 'none'
	)
);

do {
	// Check exit conditions.
	if ( $should_exit ) {
		fwrite( STDOUT, "Shutting down after signal.\n" );
		break;
	}

	if ( $timeout > 0 && ( time() - $start_time ) >= $timeout ) {
		fwrite( STDOUT, sprintf( "Timeout reached (%ds). Exiting.\n", $timeout ) );
		break;
	}

	if ( $max_jobs > 0 && $jobs_processed >= $max_jobs ) {
		fwrite( STDOUT, sprintf( "Max jobs reached (%d). Exiting.\n", $max_jobs ) );
		break;
	}

	// Memory watchdog: exit at 90% of memory limit.
	$mem_usage = memory_get_usage( true );
	$mem_limit = parse_memory_limit( $memory_limit );

	if ( $mem_limit > 0 && $mem_usage > ( $mem_limit * 0.9 ) ) {
		fwrite(
			STDERR,
			sprintf(
				"Memory limit approaching: %s / %s. Exiting.\n",
				format_bytes( $mem_usage ),
				format_bytes( $mem_limit )
			)
		);
		break;
	}

	// Process a batch of jobs.
	try {
		if ( $use_rabbitmq ) {
			$result = process_rabbitmq_queue( $should_exit, $batch_size, $queue_keys );
		} else {
			$result = WP_MCP_AI_Job_Queue_Manager::process_queue( $batch_size );
		}
		$batch_processed = isset( $result['processed'] ) ? (int) $result['processed'] : 0;

		if ( $batch_processed > 0 ) {
			$jobs_processed += $batch_processed;
			fwrite(
				STDOUT,
				sprintf(
					"[%s] Processed %d job(s). Total: %d. Queue stats: %s\n",
					gmdate( 'Y-m-d H:i:s' ),
					$batch_processed,
					$jobs_processed,
					wp_json_encode( isset( $result ) ? array_diff_key( $result, array( 'processed' => 0 ) ) : array() )
				)
			);
		}

		// Refresh the heartbeat so the QueueClient adapter can tell that a
		// live consumer exists and suppress the Action Scheduler fallback.
		if ( $use_rabbitmq ) {
			set_transient( 'wp_mcp_ai_queue_worker_heartbeat', time(), 120 );
		}

		// Reset memory after each batch to help with PHP's internal memory management.
		if ( function_exists( 'gc_collect_cycles' ) ) {
			gc_collect_cycles();
		}
	} catch ( Exception $e ) {
		fwrite( STDERR, sprintf( "[%s] Worker error: %s\n", gmdate( 'Y-m-d H:i:s' ), $e->getMessage() ) );
	}

	// Sleep between iterations (daemon mode only).
	if ( $is_daemon && ! $should_exit && $batch_processed < 1 ) {
		sleep( $sleep_seconds );
	}

	// Check signals.
	if ( function_exists( 'pcntl_signal_dispatch' ) ) {
		pcntl_signal_dispatch();
	}
} while ( $is_daemon && ! $should_exit );

// ─── Cleanup ─────────────────────────────────────────────────────────
flock( $lock_fh, LOCK_UN ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_flock
fclose( $lock_fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

fwrite(
	STDOUT,
	sprintf(
		"[%s] Queue worker exiting. Total jobs processed: %d. Runtime: %ds.\n",
		gmdate( 'Y-m-d H:i:s' ),
		$jobs_processed,
		time() - $start_time
	)
);

exit( 0 );

// ─── Helper functions ─────────────────────────────────────────────────

/**
 * Process jobs from RabbitMQ.
 *
 * In daemon mode, blocks on AMQPQueue::consume() until a signal is
 * received. In batch mode, uses AMQPQueue::get() to fetch available
 * messages without blocking.
 *
 * @since 1.2.0
 *
 * @param bool $should_exit Reference to the exit flag modified by signal handlers.
 * @param int  $batch_size  Number of messages to fetch per batch (batch mode).
 * @return array Processing result with 'processed' count.
 */
function process_rabbitmq_queue( &$should_exit, $batch_size = 5, $queue_keys = array() ) {
	if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
		fwrite( STDERR, "Error: RabbitMQ client class not available.\n" );
		return array( 'processed' => 0 );
	}

	$client = WP_MCP_AI_RabbitMQ_Client::get_instance();

	if ( ! $client->is_available() ) {
		fwrite( STDERR, "Error: RabbitMQ is not available. Check settings and AMQP extension.\n" );
		return array( 'processed' => 0 );
	}

	if ( ! extension_loaded( 'amqp' ) ) {
		fwrite( STDERR, "Error: PHP AMQP extension is not loaded.\n" );
		return array( 'processed' => 0 );
	}

	global $is_daemon;

	$processed = 0;
	$registry  = WP_MCP_AI_Tool_Registry::get_instance();

	if ( empty( $queue_keys ) ) {
		$queue_keys = WP_MCP_AI_RabbitMQ_Client::get_default_consumer_queues();
	} else {
		$queue_keys = array_values( array_intersect( $queue_keys, WP_MCP_AI_RabbitMQ_Client::get_consumable_queue_keys() ) );

		if ( empty( $queue_keys ) ) {
			fwrite( STDERR, "Error: --queue did not match a consumable queue key.\n" );
			return array( 'processed' => 0 );
		}
	}

	try {
		$channel = $client->get_channel();

		if ( $is_daemon && 1 === count( $queue_keys ) ) {
			// ── Daemon mode, single queue: block on consume() ─────────
			$queue = new AMQPQueue( $channel );
			$queue->setName( $client->get_queue_name( $queue_keys[0] ) );

			fwrite( STDOUT, sprintf( "RabbitMQ consumer started on %s.\n", $queue_keys[0] ) );

			$queue->consume(
				function ( AMQPEnvelope $envelope, AMQPQueue $amqp_queue ) use ( &$processed, &$should_exit, $registry, $client ) {
					$outcome = execute_rabbitmq_message( $envelope->getBody(), $client, $registry );

					if ( 'retry' === $outcome['status'] ) {
						// Do not requeue — the dead-letter exchange captures the failure.
						$amqp_queue->nack( $envelope->getDeliveryTag(), AMQP_NOPARAM );
					} else {
						$amqp_queue->ack( $envelope->getDeliveryTag() );
					}

					++$processed;

					if ( $should_exit ) {
						fwrite( STDOUT, "Shutting down RabbitMQ consumer...\n" );
						$amqp_queue->cancelConsumer();
					}

					if ( function_exists( 'pcntl_signal_dispatch' ) ) {
						pcntl_signal_dispatch();
					}
				}
			);
		} else {
			// ── Batch mode or multiple queues: poll with get() ────────
			// A single AMQP consumer blocks the channel, so multiple
			// queues are drained round-robin. This trades a small amount
			// of latency for the ability to run high/async/ML queues from
			// one worker process.
			$queues = array();
			foreach ( $queue_keys as $key ) {
				$queue = new AMQPQueue( $channel );
				$queue->setName( $client->get_queue_name( $key ) );
				$queues[ $key ] = $queue;
			}

			if ( $is_daemon ) {
				fwrite( STDOUT, sprintf( "RabbitMQ poller started on: %s.\n", implode( ', ', $queue_keys ) ) );
			}

			$limit = $is_daemon ? 0 : max( 1, (int) $batch_size );
			$done  = false;

			do {
				$drained = true;

				foreach ( $queues as $queue ) {
					while ( true ) {
						if ( $should_exit || ( $limit > 0 && $processed >= $limit ) ) {
							$done = true;
							break 2;
						}

						$envelope = $queue->get();

						// php-amqp returns false for an empty queue, but some
						// builds return null instead — guard against anything
						// that isn't a real envelope.
						if ( ! $envelope instanceof AMQPEnvelope ) {
							break;
						}

						$drained = false;
						$outcome = execute_rabbitmq_message( $envelope->getBody(), $client, $registry );

						if ( 'retry' === $outcome['status'] ) {
							$queue->nack( $envelope->getDeliveryTag(), AMQP_NOPARAM );
						} else {
							$queue->ack( $envelope->getDeliveryTag() );
						}

						++$processed;
					}
				}

				if ( $done ) {
					break;
				}

				if ( ! $is_daemon ) {
					break;
				}

				if ( $drained ) {
					usleep( 250000 );
				}

				if ( function_exists( 'pcntl_signal_dispatch' ) ) {
					pcntl_signal_dispatch();
				}
			} while ( ! $should_exit );
		}
	} catch ( Exception $e ) {
		fwrite( STDERR, sprintf( "RabbitMQ error: %s\n", $e->getMessage() ) );
	}

	$client->disconnect();

	return array( 'processed' => $processed );
}

/**
 * Decode, normalise, and execute one RabbitMQ message.
 *
 * @since 1.3.0
 *
 * @param string $body     Raw message body.
 * @param object $client   RabbitMQ client instance.
 * @param object $registry Tool registry instance.
 * @return array{status:string,error:string} Outcome: ok, skipped, invalid, or retry.
 */
function execute_rabbitmq_message( $body, $client, $registry ) {
	$decoded = json_decode( (string) $body, true );

	if ( ! is_array( $decoded ) ) {
		fwrite( STDERR, "Invalid JSON message; routing to dead-letter.\n" );
		return array(
			'status' => 'invalid',
			'error'  => 'invalid_json',
		);
	}

	$message = WP_MCP_AI_RabbitMQ_Client::normalize_job_message( $decoded );

	if ( null === $message ) {
		$handler = isset( $decoded['handler'] ) && is_scalar( $decoded['handler'] ) ? (string) $decoded['handler'] : 'unknown';
		fwrite(
			STDERR,
			sprintf( "Unsupported job message (handler: %s); routing to dead-letter.\n", $handler )
		);
		return array(
			'status' => 'invalid',
			'error'  => 'unsupported_handler',
		);
	}

	$job_id    = $message['job_id'];
	$tool_name = $message['tool_name'];

	// Idempotency guard: a message may be redelivered, or the same job may
	// have already run through the Action Scheduler fallback.
	if ( class_exists( 'WP_MCP_AI_Job_Store' ) ) {
		$row = WP_MCP_AI_Job_Store::get( $job_id );

		if ( is_array( $row ) && in_array( (string) $row['status'], array( 'completed', 'cancelled' ), true ) ) {
			fwrite(
				STDOUT,
				sprintf( "[%s] Skipping job %s: already %s.\n", gmdate( 'Y-m-d H:i:s' ), $job_id, $row['status'] )
			);
			return array(
				'status' => 'skipped',
				'error'  => '',
			);
		}

		WP_MCP_AI_Job_Store::update_status( $job_id, 'running' );
	}

	fwrite(
		STDOUT,
		sprintf( "[%s] Processing job %s: %s\n", gmdate( 'Y-m-d H:i:s' ), $job_id, $tool_name )
	);

	try {
		$result = $registry->execute_tool( $tool_name, $message['arguments'], $message['context'] );
	} catch ( Throwable $e ) {
		$error = $e->getMessage();

		if ( class_exists( 'WP_MCP_AI_Job_Store' ) ) {
			WP_MCP_AI_Job_Store::complete( $job_id, null, $error );
		}

		$client->store_job_result( $job_id, array( 'error' => $error ), 'error' );

		fwrite( STDERR, sprintf( "[%s] Job %s failed: %s\n", gmdate( 'Y-m-d H:i:s' ), $job_id, $error ) );

		return array(
			'status' => 'retry',
			'error'  => $error,
		);
	}

	$is_error      = is_wp_error( $result );
	$error_message = $is_error ? $result->get_error_message() : '';

	if ( class_exists( 'WP_MCP_AI_Job_Store' ) ) {
		WP_MCP_AI_Job_Store::complete(
			$job_id,
			$is_error ? null : $result,
			'' !== $error_message ? $error_message : null
		);
	}

	$client->store_job_result( $job_id, $result, $is_error ? 'error' : 'success' );

	if ( $is_error ) {
		fwrite(
			STDERR,
			sprintf( "[%s] Job %s completed with error: %s\n", gmdate( 'Y-m-d H:i:s' ), $job_id, $error_message )
		);
	}

	return array(
		'status' => 'ok',
		'error'  => $error_message,
	);
}

/**
 * Parse a PHP memory limit string to bytes.
 *
 * @param string $limit Memory limit string (e.g., "256M").
 * @return int Bytes.
 */
function parse_memory_limit( $limit ) {
	$value = absint( $limit );
	$unit  = strtoupper( substr( $limit, -1 ) );

	switch ( $unit ) {
		case 'G':
			$value *= 1024;
			// Fall through.
		case 'M':
			$value *= 1024;
			// Fall through.
		case 'K':
			$value *= 1024;
			break;
	}

	return $value;
}

/**
 * Format bytes to human-readable string.
 *
 * @param int $bytes Number of bytes.
 * @return string Formatted string.
 */
function format_bytes( $bytes ) {
	$units       = array( 'B', 'KB', 'MB', 'GB' );
	$units_count = count( $units );
	$i           = 0;

	while ( $bytes >= 1024 && $i < $units_count - 1 ) {
		$bytes /= 1024;
		++$i;
	}

	return round( $bytes, 2 ) . ' ' . $units[ $i ];
}

// phpcs:enable WordPress.PHP.DiscouragedPHPFunctions
