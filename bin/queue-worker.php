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

if ( ! class_exists( 'WP_MCP_AI_Queue_Message' ) ) {
	require_once $plugin_dir . '/includes/class-wp-mcp-ai-queue-message.php';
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
			$result = process_rabbitmq_queue( $should_exit, $batch_size );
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
function process_rabbitmq_queue( &$should_exit, $batch_size = 5 ) {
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

	try {
		$channel = $client->get_channel();
		$queue   = new AMQPQueue( $channel );
		$queue->setName( $client->get_queue_name( 'tool.execution' ) );

		if ( $is_daemon ) {
			// ── Daemon mode: block on consume() ───────────────────────
			fwrite( STDOUT, "RabbitMQ consumer started. Waiting for messages...\n" );

			$queue->consume(
				function ( AMQPEnvelope $envelope, AMQPQueue $amqp_queue ) use ( &$processed, &$should_exit, $registry, $client ) {
					$message    = json_decode( $envelope->getBody(), true );
					$normalized = WP_MCP_AI_Queue_Message::normalize( is_array( $message ) ? $message : array() );

					if ( 'tool' !== $normalized['type'] ) {
						if ( ! process_non_tool_message( $normalized, $client ) ) {
							$amqp_queue->nack( $envelope->getDeliveryTag(), AMQP_NOPARAM );
							return;
						}

						$amqp_queue->ack( $envelope->getDeliveryTag() );
						++$processed;

						if ( $should_exit ) {
							$amqp_queue->cancelConsumer();
						}

						return;
					}

					$job_id    = '' !== $normalized['job_id'] ? $normalized['job_id'] : 'unknown';
					$tool_name = $normalized['tool_name'];
					$arguments = $normalized['arguments'];
					$context   = $normalized['context'];

					fwrite(
						STDOUT,
						sprintf(
							"[%s] Processing job %s: %s\n",
							gmdate( 'Y-m-d H:i:s' ),
							$job_id,
							$tool_name
						)
					);

					try {
						$result = $registry->execute_tool( $tool_name, $arguments, $context );

						$client->store_job_result(
							$job_id,
							$result,
							is_wp_error( $result ) ? 'error' : 'success'
						);

							$amqp_queue->ack( $envelope->getDeliveryTag() );
							$processed++;

						if ( is_wp_error( $result ) ) {
								fwrite(
									STDERR,
									sprintf(
										"[%s] Job %s completed with error: %s\n",
										gmdate( 'Y-m-d H:i:s' ),
										$job_id,
										$result->get_error_message()
									)
								);
						}
					} catch ( Exception $e ) {
							fwrite(
								STDERR,
								sprintf(
									"[%s] Job %s failed: %s\n",
									gmdate( 'Y-m-d H:i:s' ),
									$job_id,
									$e->getMessage()
								)
							);

							// Don't requeue — let TTL push to dead-letter exchange.
							$amqp_queue->nack( $envelope->getDeliveryTag(), AMQP_NOPARAM );
					}

					// Check exit signal.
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
			// ── Batch mode: consume available messages without blocking ──
			$batch_size = max( 1, (int) $batch_size );

			for ( $i = 0; $i < $batch_size; $i++ ) {
				if ( $should_exit ) {
					break;
				}

				$envelope = $queue->get();

				// php-amqp returns false for an empty queue, but some builds
				// return null instead — guard against anything that isn't
				// a real envelope.
				if ( ! $envelope instanceof AMQPEnvelope ) {
					// No messages available.
					break;
				}

				$message    = json_decode( $envelope->getBody(), true );
				$normalized = WP_MCP_AI_Queue_Message::normalize( is_array( $message ) ? $message : array() );

				if ( 'tool' !== $normalized['type'] ) {
					if ( ! process_non_tool_message( $normalized, $client ) ) {
						$queue->nack( $envelope->getDeliveryTag(), AMQP_NOPARAM );
					} else {
						$queue->ack( $envelope->getDeliveryTag() );
						++$processed;
					}
					continue;
				}

				$job_id    = '' !== $normalized['job_id'] ? $normalized['job_id'] : 'unknown';
				$tool_name = $normalized['tool_name'];
				$arguments = $normalized['arguments'];
				$context   = $normalized['context'];

				fwrite(
					STDOUT,
					sprintf(
						"[%s] Processing job %s: %s\n",
						gmdate( 'Y-m-d H:i:s' ),
						$job_id,
						$tool_name
					)
				);

				try {
					$result = $registry->execute_tool( $tool_name, $arguments, $context );

					$client->store_job_result(
						$job_id,
						$result,
						is_wp_error( $result ) ? 'error' : 'success'
					);

					$queue->ack( $envelope->getDeliveryTag() );
					++$processed;

					if ( is_wp_error( $result ) ) {
						fwrite(
							STDERR,
							sprintf(
								"[%s] Job %s completed with error: %s\n",
								gmdate( 'Y-m-d H:i:s' ),
								$job_id,
								$result->get_error_message()
							)
						);
					}
				} catch ( Exception $e ) {
					fwrite(
						STDERR,
						sprintf(
							"[%s] Job %s failed: %s\n",
							gmdate( 'Y-m-d H:i:s' ),
							$job_id,
							$e->getMessage()
						)
					);
					$queue->nack( $envelope->getDeliveryTag(), AMQP_NOPARAM );
				}
			}
		}
	} catch ( Exception $e ) {
		fwrite( STDERR, sprintf( "RabbitMQ error: %s\n", $e->getMessage() ) );
	}

	$client->disconnect();

	return array( 'processed' => $processed );
}

/**
 * Process a non-tool queue message.
 *
 * Handles ML training jobs and generic queue-client handlers. Invalid messages
 * are acknowledged and discarded rather than poisoning the dead-letter queue.
 *
 * @param array                          $normalized Normalised message.
 * @param WP_MCP_AI_RabbitMQ_Client|null $client     RabbitMQ client.
 * @return bool True to acknowledge, false to nack (dead-letter).
 */
function process_non_tool_message( array $normalized, $client ) {
	try {
		if ( 'invalid' === $normalized['type'] ) {
			fwrite( STDERR, "Invalid queue message received, discarding.\n" );
			return true;
		}

		if ( 'ml_train' === $normalized['type'] ) {
			if ( ! class_exists( 'WP_MCP_AI_ML_Service' ) ) {
				fwrite( STDERR, "ML service is not loaded; refusing training job.\n" );
				return false;
			}

			$service = new WP_MCP_AI_ML_Service();
			$core    = $service->core();
			if ( ! $core instanceof \Nvoos\Core\Application\Ml\MlService ) {
				fwrite( STDERR, "ML core service is unavailable; refusing training job.\n" );
				return false;
			}

			$request = \Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest::fromArray( $normalized['request'] );
			$result  = $core->train( $request );

			if ( $client instanceof WP_MCP_AI_RabbitMQ_Client ) {
				$client->store_job_result(
					$normalized['job_id'],
					array(
						'model_id' => $result->model->id(),
						'metrics'  => $result->metrics,
						'warnings' => $result->warnings,
					),
					'success'
				);
			}

			fwrite(
				STDOUT,
				sprintf( "[%s] Trained model %s for job %s.\n", gmdate( 'Y-m-d H:i:s' ), $result->model->id(), $normalized['job_id'] )
			);

			return true;
		}

		if ( 'handler' === $normalized['type'] ) {
			do_action( $normalized['handler'], $normalized['payload'], $normalized['job_id'] );

			return true;
		}
	} catch ( Throwable $e ) {
		fwrite( STDERR, sprintf( "Queue message failed: %s\n", $e->getMessage() ) );

		return false;
	}

	return true;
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
