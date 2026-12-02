#!/usr/bin/env php
<?php
/**
 * NV oOS ML Worker — dedicated consumer for `nvoos.ml.train`.
 *
 * Consumes the `ml.training` RabbitMQ queue so long model fits never
 * head-of-line block interactive tool execution. The generic queue worker
 * remains the fallback for sites without a dedicated ML consumer.
 *
 * ## Usage
 *
 *   php bin/ml-worker.php                  # process available messages and exit
 *   php bin/ml-worker.php --daemon         # poll continuously
 *   php bin/ml-worker.php --timeout=55     # cron-friendly bounded run
 *
 * ## Deployment
 *
 * Cloudways cron (every minute):
 *   php .../bin/ml-worker.php --timeout=55
 *
 * Systemd / Kubernetes: run `--daemon --memory-limit=512M`.
 *
 * @package   WP_MCP_AI
 * @since     1.3.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- CLI script, not a web request.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writes to STDOUT/STDERR streams.

$options = getopt(
	'',
	array(
		'daemon',
		'memory-limit:',
		'max-jobs:',
		'timeout:',
		'help',
	)
);

if ( isset( $options['help'] ) ) {
	echo "NV oOS ML Worker\n\n";
	echo "Usage: php bin/ml-worker.php [options]\n\n";
	echo "Options:\n";
	echo "  --daemon            Poll continuously (default: drain and exit)\n";
	echo "  --memory-limit=N    Set memory limit (default: 512M)\n";
	echo "  --max-jobs=N        Exit after processing N jobs\n";
	echo "  --timeout=N         Exit after N seconds\n";
	echo "  --help              Show this help\n";
	exit( 0 );
}

$is_daemon    = isset( $options['daemon'] );
$max_jobs     = isset( $options['max-jobs'] ) ? (int) $options['max-jobs'] : 0;
$timeout      = isset( $options['timeout'] ) ? (int) $options['timeout'] : 0;
$memory_limit = isset( $options['memory-limit'] ) ? (string) $options['memory-limit'] : '512M';

$plugin_dir = dirname( __DIR__ );
$wp_roots   = array(
	dirname( $plugin_dir, 3 ),
	dirname( $plugin_dir, 4 ),
	dirname( dirname( $plugin_dir ) ),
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
	exit( 1 );
}

define( 'WP_USE_THEMES', false );
define( 'WP_ADMIN', false );

if ( ! defined( 'WP_DEBUG_DISPLAY' ) ) {
	define( 'WP_DEBUG_DISPLAY', false );
}

require_once $wp_root . '/wp-load.php';

if ( ! class_exists( 'WP_MCP_AI_ML_Service' ) || ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
	fwrite( STDERR, "Error: The ML service or RabbitMQ client is not loaded.\n" );
	exit( 1 );
}

if ( ! extension_loaded( 'amqp' ) ) {
	fwrite( STDERR, "Error: PHP AMQP extension is not loaded.\n" );
	exit( 1 );
}

require_once $plugin_dir . '/includes/class-wp-mcp-ai-queue-message.php';

ini_set( 'memory_limit', $memory_limit );

$lock_file = sys_get_temp_dir() . '/nvoos-ml-worker.lock';
$lock_fh   = fopen( $lock_file, 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

if ( ! $lock_fh || ! flock( $lock_fh, LOCK_EX | LOCK_NB ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_flock
	fwrite( STDERR, "Another ML worker is already running. Exiting.\n" );
	exit( 0 );
}

set_transient( 'wp_mcp_ai_ml_worker_heartbeat', time(), 120 );

$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
if ( ! $client->is_available() ) {
	fwrite( STDERR, "Error: RabbitMQ is not available. Check settings and the AMQP extension.\n" );
	exit( 1 );
}

$service = new WP_MCP_AI_ML_Service();
$core    = $service->core();
if ( null === $core ) {
	fwrite( STDERR, "Error: The ML core service is unavailable (PHP 8.2+ and nvoos/core required).\n" );
	exit( 1 );
}

$client->setup_infrastructure();

$should_exit = false;
if ( function_exists( 'pcntl_signal' ) ) {
	$handler = function () use ( &$should_exit ) {
		fwrite( STDOUT, "Shutdown signal received; draining current job...\n" );
		$should_exit = true;
	};
	pcntl_signal( SIGTERM, $handler );
	pcntl_signal( SIGINT, $handler );
}

$queue = new AMQPQueue( $client->get_channel() );
$queue->setName( $client->get_queue_name( 'ml.training' ) );

$start_time = time();
$processed  = 0;

fwrite(
	STDOUT,
	sprintf( "[%s] ML worker started (queue %s, daemon %s).\n", gmdate( 'Y-m-d H:i:s' ), $client->get_queue_name( 'ml.training' ), $is_daemon ? 'yes' : 'no' )
);

do {
	if ( $should_exit || ( $timeout > 0 && ( time() - $start_time ) >= $timeout ) || ( $max_jobs > 0 && $processed >= $max_jobs ) ) {
		break;
	}

	$envelope = $queue->get();
	if ( ! $envelope instanceof AMQPEnvelope ) {
		if ( ! $is_daemon ) {
			break;
		}
		sleep( 1 );
		if ( function_exists( 'pcntl_signal_dispatch' ) ) {
			pcntl_signal_dispatch();
		}
		continue;
	}

	$message    = json_decode( $envelope->getBody(), true );
	$normalized = WP_MCP_AI_Queue_Message::normalize( is_array( $message ) ? $message : array() );

	if ( 'ml_train' !== $normalized['type'] ) {
		// A message on the ML queue that is not an ML job is a routing error:
		// dead-letter it so the operator can inspect it instead of losing it.
		fwrite( STDERR, "Non-ML message on the ML queue; dead-lettering.\n" );
		$queue->nack( $envelope->getDeliveryTag(), AMQP_NOPARAM );
		continue;
	}

	$job_id = '' !== $normalized['job_id'] ? $normalized['job_id'] : 'unknown';
	if ( class_exists( 'WP_MCP_AI_Job_Store' ) ) {
		WP_MCP_AI_Job_Store::update_status( $job_id, 'running' );
	}

	try {
		$result = $core->train( \Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest::fromArray( $normalized['request'] ) );

		$client->store_job_result(
			$job_id,
			array(
				'model_id' => $result->model->id(),
				'metrics'  => $result->metrics,
				'warnings' => $result->warnings,
			),
			'success'
		);

		$queue->ack( $envelope->getDeliveryTag() );
		++$processed;

		fwrite(
			STDOUT,
			sprintf( "[%s] Trained model %s for job %s.\n", gmdate( 'Y-m-d H:i:s' ), $result->model->id(), $job_id )
		);
	} catch ( Throwable $exception ) {
		fwrite( STDERR, sprintf( "[%s] ML job %s failed: %s\n", gmdate( 'Y-m-d H:i:s' ), $job_id, $exception->getMessage() ) );

		if ( class_exists( 'WP_MCP_AI_Job_Store' ) ) {
			WP_MCP_AI_Job_Store::complete( $job_id, null, $exception->getMessage() );
		}

		// Dead-letter rather than requeue: a deterministic data error would
		// otherwise spin forever.
		$queue->nack( $envelope->getDeliveryTag(), AMQP_NOPARAM );
	}

	if ( function_exists( 'pcntl_signal_dispatch' ) ) {
		pcntl_signal_dispatch();
	}
} while ( true );

flock( $lock_fh, LOCK_UN ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_flock
fclose( $lock_fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

fwrite(
	STDOUT,
	sprintf( "[%s] ML worker exiting. Jobs processed: %d. Runtime: %ds.\n", gmdate( 'Y-m-d H:i:s' ), $processed, time() - $start_time )
);

exit( 0 );
