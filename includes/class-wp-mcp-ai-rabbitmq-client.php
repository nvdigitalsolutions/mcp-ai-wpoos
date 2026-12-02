<?php
/**
 * RabbitMQ Client for NV oOS.
 *
 * Provides message queue integration for agentic workflows and tool management
 * when deployed on Cloudways with RabbitMQ enabled.
 *
 * @package WP_MCP_AI
 * @since 1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RabbitMQ Client class.
 *
 * Handles connection management, message publishing, and queue operations
 * for RabbitMQ integration with NV oOS agentic workflows.
 */
class WP_MCP_AI_RabbitMQ_Client {

	/**
	 * Singleton instance.
	 *
	 * @var WP_MCP_AI_RabbitMQ_Client|null
	 */
	private static $instance = null;

	/**
	 * AMQP connection.
	 *
	 * @var AMQPConnection|null
	 */
	private $connection = null;

	/**
	 * AMQP channel.
	 *
	 * @var AMQPChannel|null
	 */
	private $channel = null;

	/**
	 * Configuration array.
	 *
	 * @var array
	 */
	private $config = array();

	/**
	 * Whether the client is available (extension loaded and configured).
	 *
	 * @var bool|null
	 */
	private $available = null;

	/**
	 * Canonical job message schema version.
	 *
	 * Bumped whenever the published message shape changes in a way that
	 * consumers must understand. Consumers must accept older versions.
	 *
	 * @since 1.3.0
	 */
	const MESSAGE_SCHEMA_VERSION = 1;

	/**
	 * Exchange definitions.
	 *
	 * @var array
	 */
	const EXCHANGES = array(
		'tools'      => array(
			'name'    => 'wp_mcp_ai.tools',
			'type'    => 'direct',
			'durable' => true,
		),
		'ml'         => array(
			'name'    => 'wp_mcp_ai.ml',
			'type'    => 'topic',
			'durable' => true,
		),
		'chat'       => array(
			'name'    => 'wp_mcp_ai.chat',
			'type'    => 'topic',
			'durable' => true,
		),
		'deadletter' => array(
			'name'    => 'wp_mcp_ai.deadletter',
			'type'    => 'fanout',
			'durable' => true,
		),
		'analytics'  => array(
			'name'    => 'wp_mcp_ai.analytics',
			'type'    => 'fanout',
			'durable' => true,
		),
	);

	/**
	 * Queue definitions.
	 *
	 * @var array
	 */
	const QUEUES = array(
		'tool.execution'               => array(
			'exchange'    => 'tools',
			'routing_key' => 'execute.normal',
			'durable'     => true,
			'arguments'   => array(
				'x-message-ttl'             => 300000, // 5 minutes.
				'x-dead-letter-exchange'    => 'wp_mcp_ai.deadletter',
				'x-dead-letter-routing-key' => 'failed',
			),
		),
		'tool.execution.priority.high' => array(
			'exchange'    => 'tools',
			'routing_key' => 'execute.high',
			'durable'     => true,
			'arguments'   => array(
				'x-message-ttl'             => 30000, // 30 seconds.
				'x-dead-letter-exchange'    => 'wp_mcp_ai.deadletter',
				'x-dead-letter-routing-key' => 'failed',
				'x-max-priority'            => 10,
			),
		),
		'tool.execution.async'         => array(
			'exchange'    => 'tools',
			'routing_key' => 'execute.async',
			'durable'     => true,
			'arguments'   => array(
				'x-message-ttl'             => 3600000, // 1 hour.
				'x-dead-letter-exchange'    => 'wp_mcp_ai.deadletter',
				'x-dead-letter-routing-key' => 'failed',
			),
		),
		'tool.results'                 => array(
			'exchange'    => 'tools',
			'routing_key' => 'results',
			'durable'     => true,
			'arguments'   => array(
				'x-message-ttl' => 600000, // 10 minutes.
			),
		),
		'agentic.workflow'             => array(
			'exchange'    => 'chat',
			'routing_key' => 'workflow.#',
			'durable'     => true,
			'arguments'   => array(
				'x-message-ttl' => 1800000, // 30 minutes.
			),
		),
		'deadletter.queue'             => array(
			'exchange'    => 'deadletter',
			'routing_key' => '#',
			'durable'     => true,
			'arguments'   => array(
				'x-message-ttl' => 86400000, // 24 hours.
			),
		),
		'ml.train'                     => array(
			'exchange'    => 'ml',
			'routing_key' => 'ml.train',
			'durable'     => true,
			'arguments'   => array(
				'x-message-ttl'             => 7200000, // 2 hours.
				'x-dead-letter-exchange'    => 'wp_mcp_ai.deadletter',
				'x-dead-letter-routing-key' => 'failed',
				'x-single-active-consumer'  => true,
			),
		),
		'ml.evaluate'                  => array(
			'exchange'    => 'ml',
			'routing_key' => 'ml.evaluate',
			'durable'     => true,
			'arguments'   => array(
				'x-message-ttl'             => 7200000, // 2 hours.
				'x-dead-letter-exchange'    => 'wp_mcp_ai.deadletter',
				'x-dead-letter-routing-key' => 'failed',
			),
		),
		'ml.predict'                   => array(
			'exchange'    => 'ml',
			'routing_key' => 'ml.predict',
			'durable'     => true,
			'arguments'   => array(
				'x-message-ttl'             => 3600000, // 1 hour.
				'x-dead-letter-exchange'    => 'wp_mcp_ai.deadletter',
				'x-dead-letter-routing-key' => 'failed',
			),
		),
		'ml.retrain'                   => array(
			'exchange'    => 'ml',
			'routing_key' => 'ml.retrain',
			'durable'     => true,
			'arguments'   => array(
				'x-message-ttl'             => 21600000, // 6 hours.
				'x-dead-letter-exchange'    => 'wp_mcp_ai.deadletter',
				'x-dead-letter-routing-key' => 'failed',
				'x-single-active-consumer'  => true,
			),
		),
	);

	/**
	 * Routing key per priority bucket.
	 *
	 * @var array<string,string>
	 */
	const PRIORITY_ROUTING_KEYS = array(
		'high'   => 'execute.high',
		'normal' => 'execute.normal',
		'async'  => 'execute.async',
	);

	/**
	 * Routing key per ML operation.
	 *
	 * @var array<string,string>
	 */
	const ML_ROUTING_KEYS = array(
		'train'    => 'ml.train',
		'evaluate' => 'ml.evaluate',
		'predict'  => 'ml.predict',
		'retrain'  => 'ml.retrain',
	);

	/**
	 * Get singleton instance.
	 *
	 * @return WP_MCP_AI_RabbitMQ_Client
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor for singleton pattern.
	 */
	private function __construct() {
		$this->load_config();
	}

	/**
	 * Reload configuration from settings or constants.
	 *
	 * Re-reads the plugin settings and resets the cached availability flag so
	 * the next {@see self::is_available()} call re-evaluates against the fresh
	 * configuration. Useful when settings change after the singleton was
	 * constructed (e.g. admin saves, or tests updating the settings option).
	 *
	 * @since 1.2.0
	 */
	public function refresh_config() {
		$this->load_config();
		$this->available = null;
	}

	/**
	 * Load configuration from settings or constants.
	 */
	private function load_config() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		$this->config = array(
			'enabled'  => $this->get_config_value( 'rabbitmq_enabled', $settings, false ),
			'host'     => $this->get_config_value( 'rabbitmq_host', $settings, 'localhost' ),
			'port'     => (int) $this->get_config_value( 'rabbitmq_port', $settings, 5672 ),
			'username' => $this->get_config_value( 'rabbitmq_username', $settings, 'guest' ),
			'password' => $this->get_config_value( 'rabbitmq_password', $settings, 'guest' ),
			'vhost'    => $this->get_config_value( 'rabbitmq_vhost', $settings, '/' ),
			'prefix'   => $this->get_config_value( 'rabbitmq_queue_prefix', $settings, 'wp_mcp_ai' ),
		);
	}

	/**
	 * Get configuration value from constant or settings.
	 *
	 * @param string $key      Setting key.
	 * @param array  $settings Settings array.
	 * @param mixed  $default  Default value.
	 * @return mixed Configuration value.
	 */
	private function get_config_value( $key, $settings, $default ) {
		// Check for constant first (uppercase, with prefix).
		$constant_name = 'WP_MCP_AI_' . strtoupper( $key );
		if ( defined( $constant_name ) ) {
			return constant( $constant_name );
		}

		// Then check settings.
		if ( isset( $settings[ $key ] ) && '' !== $settings[ $key ] ) {
			return $settings[ $key ];
		}

		return $default;
	}

	/**
	 * Check if RabbitMQ integration is available.
	 *
	 * @return bool Whether RabbitMQ is available.
	 */
	public function is_available() {
		if ( null !== $this->available ) {
			return $this->available;
		}

		// Check if enabled in settings.
		if ( ! $this->config['enabled'] ) {
			$this->available = false;
			return false;
		}

		// Check if AMQP extension is loaded.
		if ( ! extension_loaded( 'amqp' ) ) {
			$this->available = false;
			return false;
		}

		// Try to establish connection.
		try {
			$this->connect();
			$this->available = true;
		} catch ( Exception $e ) {
			WP_MCP_AI_Logger::log_error(
				'RabbitMQ connection failed',
				array(
					'error' => $e->getMessage(),
					'host'  => $this->config['host'],
					'port'  => $this->config['port'],
				)
			);
			$this->available = false;
		}

		return $this->available;
	}

	/**
	 * Establish connection to RabbitMQ.
	 *
	 * @throws Exception If connection fails.
	 */
	public function connect() {
		if ( null !== $this->connection && $this->connection->isConnected() ) {
			return;
		}

		if ( ! extension_loaded( 'amqp' ) ) {
			throw new Exception( 'AMQP extension not loaded' );
		}

		$connection_params = array(
			'host'            => $this->config['host'],
			'port'            => $this->config['port'],
			'login'           => $this->config['username'],
			'password'        => $this->config['password'],
			'vhost'           => $this->config['vhost'],
			'connect_timeout' => 5,
			'read_timeout'    => 30,
			'write_timeout'   => 30,
		);

		$this->connection = new AMQPConnection( $connection_params );
		$this->connection->connect();

		$this->channel = new AMQPChannel( $this->connection );

		// Set QoS (prefetch count).
		$this->channel->qos( 0, 1 );
	}

	/**
	 * Disconnect from RabbitMQ.
	 */
	public function disconnect() {
		if ( null !== $this->channel ) {
			$this->channel = null;
		}

		if ( null !== $this->connection && $this->connection->isConnected() ) {
			$this->connection->disconnect();
		}

		$this->connection = null;
	}

	/**
	 * Get the AMQP channel.
	 *
	 * @return AMQPChannel
	 * @throws Exception If not connected.
	 */
	public function get_channel() {
		if ( null === $this->channel ) {
			$this->connect();
		}
		return $this->channel;
	}

	/**
	 * Declare exchanges and queues.
	 *
	 * @throws Exception If declaration fails.
	 */
	public function setup_infrastructure() {
		$channel = $this->get_channel();

		// Declare exchanges.
		foreach ( self::EXCHANGES as $key => $config ) {
			$exchange = new AMQPExchange( $channel );
			$exchange->setName( $config['name'] );
			$exchange->setType( $config['type'] );

			$flags = AMQP_DURABLE;
			if ( isset( $config['durable'] ) && ! $config['durable'] ) {
				$flags = AMQP_NOPARAM;
			}
			$exchange->setFlags( $flags );
			$exchange->declareExchange();
		}

		// Declare queues.
		foreach ( self::QUEUES as $name => $config ) {
			$queue = new AMQPQueue( $channel );
			$queue->setName( $this->get_queue_name( $name ) );

			$flags = AMQP_DURABLE;
			if ( isset( $config['durable'] ) && ! $config['durable'] ) {
				$flags = AMQP_NOPARAM;
			}
			$queue->setFlags( $flags );

			if ( isset( $config['arguments'] ) ) {
				$queue->setArguments( $config['arguments'] );
			}

			$queue->declareQueue();

			// Bind to exchange.
			$exchange_name = self::EXCHANGES[ $config['exchange'] ]['name'];
			$queue->bind( $exchange_name, $config['routing_key'] );
		}

		WP_MCP_AI_Logger::log_event(
			'rabbitmq_setup',
			'RabbitMQ infrastructure setup complete',
			array(
				'exchanges' => count( self::EXCHANGES ),
				'queues'    => count( self::QUEUES ),
			)
		);
	}

	/**
	 * Get a single configuration value.
	 *
	 * @since 1.2.0
	 *
	 * @param string $key      Config key.
	 * @param mixed  $fallback Optional. Value to return if key not found.
	 * @return mixed Configuration value.
	 */
	public function get_config( $key, $fallback = null ) {
		return isset( $this->config[ $key ] ) ? $this->config[ $key ] : $fallback;
	}

	/**
	 * Get full queue name with prefix.
	 *
	 * @param string $queue_name Base queue name.
	 * @return string Full queue name.
	 */
	public function get_queue_name( $queue_name ) {
		return $this->config['prefix'] . '.' . $queue_name;
	}

	/**
	 * Resolve the routing key for a priority bucket.
	 *
	 * @since 1.3.0
	 *
	 * @param string $priority Priority bucket: high, normal, async.
	 * @return string Routing key.
	 */
	public static function routing_key_for_priority( $priority ) {
		$priority = is_string( $priority ) ? strtolower( $priority ) : 'normal';

		return isset( self::PRIORITY_ROUTING_KEYS[ $priority ] )
			? self::PRIORITY_ROUTING_KEYS[ $priority ]
			: self::PRIORITY_ROUTING_KEYS['normal'];
	}

	/**
	 * Whether a handler name is shaped like a tool slug.
	 *
	 * Tool slugs are lowercase; queue-job handlers are usually class names
	 * (namespaced, or CamelCase) and must not be executed by the tool worker.
	 *
	 * @since 1.3.0
	 *
	 * @param string $candidate Handler or tool name.
	 * @return bool
	 */
	public static function looks_like_tool_slug( $candidate ) {
		if ( ! is_string( $candidate ) || '' === $candidate || strlen( $candidate ) > 191 ) {
			return false;
		}

		if ( false !== strpos( $candidate, '\\' ) || false !== strpos( $candidate, '::' ) ) {
			return false;
		}

		return 1 === preg_match( '/^[a-z][a-z0-9_-]*$/', $candidate );
	}

	/**
	 * Build the canonical tool-execution message.
	 *
	 * The message carries both the canonical keys (`tool_name`, `arguments`)
	 * and the legacy adapter keys (`handler`, `payload`) so older and newer
	 * consumers can read the same message without a coordinated deploy.
	 *
	 * @since 1.3.0
	 *
	 * @param string $job_id    Job identifier.
	 * @param string $tool_name Registered tool slug.
	 * @param array  $arguments Tool arguments.
	 * @param array  $context   Execution context.
	 * @param string $priority  Priority bucket.
	 * @return array Canonical message.
	 */
	public static function build_tool_execution_message( $job_id, $tool_name, array $arguments, array $context, $priority = 'normal' ) {
		$priority = is_string( $priority ) ? strtolower( $priority ) : 'normal';
		if ( ! isset( self::PRIORITY_ROUTING_KEYS[ $priority ] ) ) {
			$priority = 'normal';
		}

		$user_id      = isset( $context['user_id'] ) ? (int) $context['user_id'] : (int) get_current_user_id();
		$assistant_id = isset( $context['assistant_id'] ) ? (int) $context['assistant_id'] : 0;

		return array(
			'schema_version' => self::MESSAGE_SCHEMA_VERSION,
			'kind'           => 'tool',
			'job_id'         => (string) $job_id,
			'tool_name'      => sanitize_key( $tool_name ),
			'handler'        => (string) $tool_name,
			'arguments'      => $arguments,
			'payload'        => $arguments,
			'context'        => $context,
			'priority'       => $priority,
			'created_at'     => current_time( 'mysql' ),
			'user_id'        => $user_id,
			'assistant_id'   => $assistant_id,
		);
	}

	/**
	 * Normalise an inbound job message to the canonical tool shape.
	 *
	 * Accepts the canonical shape (`tool_name` + `arguments`), the legacy
	 * adapter shape (`handler` + `payload`), and mixes of the two.
	 *
	 * @since 1.3.0
	 *
	 * @param array $message Decoded message body.
	 * @return array|null Normalised message, or null when no tool slug is present.
	 */
	public static function normalize_job_message( array $message ) {
		$job_id = '';
		if ( isset( $message['job_id'] ) && is_scalar( $message['job_id'] ) ) {
			$job_id = (string) $message['job_id'];
		} elseif ( isset( $message['_metadata']['message_id'] ) && is_scalar( $message['_metadata']['message_id'] ) ) {
			$job_id = (string) $message['_metadata']['message_id'];
		}

		if ( '' === $job_id ) {
			$job_id = wp_generate_uuid4();
		}

		$tool_name = '';
		if ( isset( $message['tool_name'] ) && self::looks_like_tool_slug( $message['tool_name'] ) ) {
			$tool_name = (string) $message['tool_name'];
		} elseif ( isset( $message['handler'] ) && self::looks_like_tool_slug( $message['handler'] ) ) {
			$tool_name = (string) $message['handler'];
		}

		if ( '' === $tool_name ) {
			return null;
		}

		$arguments = array();
		if ( isset( $message['arguments'] ) && is_array( $message['arguments'] ) ) {
			$arguments = $message['arguments'];
		} elseif ( isset( $message['payload'] ) && is_array( $message['payload'] ) ) {
			$arguments = $message['payload'];
		}

		$context = isset( $message['context'] ) && is_array( $message['context'] ) ? $message['context'] : array();
		if ( ! isset( $context['user_id'] ) && isset( $message['user_id'] ) ) {
			$context['user_id'] = (int) $message['user_id'];
		}
		if ( ! isset( $context['assistant_id'] ) && isset( $message['assistant_id'] ) ) {
			$context['assistant_id'] = (int) $message['assistant_id'];
		}

		$priority = isset( $message['priority'] ) && is_string( $message['priority'] )
			? strtolower( $message['priority'] )
			: 'normal';
		if ( ! isset( self::PRIORITY_ROUTING_KEYS[ $priority ] ) ) {
			$priority = 'normal';
		}

		return array(
			'schema_version' => isset( $message['schema_version'] ) ? (int) $message['schema_version'] : 0,
			'job_id'         => $job_id,
			'tool_name'      => $tool_name,
			'arguments'      => $arguments,
			'context'        => $context,
			'priority'       => $priority,
			'user_id'        => isset( $context['user_id'] ) ? (int) $context['user_id'] : 0,
		);
	}

	/**
	 * Queue keys a worker may consume by default.
	 *
	 * @since 1.3.0
	 *
	 * @return string[] Queue keys.
	 */
	public static function get_default_consumer_queues() {
		return array( 'tool.execution', 'tool.execution.priority.high', 'tool.execution.async' );
	}

	/**
	 * Every queue key that carries executable jobs.
	 *
	 * @since 1.3.0
	 *
	 * @return string[] Queue keys.
	 */
	public static function get_consumable_queue_keys() {
		$keys = array();

		foreach ( array_keys( self::QUEUES ) as $key ) {
			if ( 0 === strpos( $key, 'tool.execution' ) || 0 === strpos( $key, 'ml.' ) ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/**
	 * Publish a message to an exchange.
	 *
	 * @param string $exchange_key Exchange key from EXCHANGES constant.
	 * @param string $routing_key  Routing key for the message.
	 * @param array  $message      Message payload.
	 * @param array  $properties   Optional message properties.
	 * @return bool Whether publish succeeded.
	 */
	public function publish( $exchange_key, $routing_key, array $message, array $properties = array() ) {
		if ( ! $this->is_available() ) {
			return false;
		}

		try {
			$channel  = $this->get_channel();
			$exchange = new AMQPExchange( $channel );
			$exchange->setName( self::EXCHANGES[ $exchange_key ]['name'] );

			// Add metadata to message.
			$message['_metadata'] = array(
				'timestamp'  => microtime( true ),
				'message_id' => wp_generate_uuid4(),
				'site_id'    => get_current_blog_id(),
			);

			$body = wp_json_encode( $message );

			$default_properties = array(
				'content_type'  => 'application/json',
				'delivery_mode' => 2, // Persistent.
			);

			$properties = wp_parse_args( $properties, $default_properties );

			$exchange->publish( $body, $routing_key, AMQP_NOPARAM, $properties );

			WP_MCP_AI_Logger::log_event(
				'rabbitmq_publish',
				'Message published',
				array(
					'exchange'    => $exchange_key,
					'routing_key' => $routing_key,
					'message_id'  => $message['_metadata']['message_id'],
				)
			);

			return true;

		} catch ( Exception $e ) {
			WP_MCP_AI_Logger::log_error(
				'RabbitMQ publish failed',
				array(
					'exchange' => $exchange_key,
					'error'    => $e->getMessage(),
				)
			);
			return false;
		}
	}

	/**
	 * Publish a tool execution request.
	 *
	 * @param string $tool_name Tool slug.
	 * @param array  $arguments Tool arguments.
	 * @param array  $context   Execution context.
	 * @param string $priority  Priority level: 'high', 'normal', 'async'.
	 * @param string $job_id    Optional. Caller-supplied job ID so the broker
	 *                          message and the job store share one identifier.
	 * @return string|false Job ID or false on failure.
	 */
	public function queue_tool_execution( $tool_name, array $arguments, array $context, $priority = 'normal', $job_id = '' ) {
		$job_id = is_string( $job_id ) && '' !== $job_id ? $job_id : wp_generate_uuid4();

		$message = self::build_tool_execution_message( $job_id, $tool_name, $arguments, $context, $priority );

		$properties = array();
		if ( 'high' === $message['priority'] ) {
			$properties['priority'] = 10;
		}

		$success = $this->publish( 'tools', self::routing_key_for_priority( $message['priority'] ), $message, $properties );

		if ( $success ) {
			// Store job reference in transient for result retrieval.
			set_transient( 'wp_mcp_ai_job_' . $job_id, $message, 3600 );
			return $job_id;
		}

		return false;
	}

	/**
	 * Queue an ML job on the dedicated ML exchange.
	 *
	 * ML jobs are separated from generic tool jobs so a site can run a
	 * dedicated consumer with a larger memory limit and a longer timeout.
	 *
	 * @since 1.3.0
	 *
	 * @param string $tool_name Registered tool slug (e.g. `ml_train`).
	 * @param array  $arguments Tool arguments.
	 * @param array  $context   Execution context.
	 * @param string $operation One of train, evaluate, predict, retrain.
	 * @return string|false Job ID or false on failure.
	 */
	public function queue_ml_job( $tool_name, array $arguments, array $context, $operation = 'train' ) {
		$operation = is_string( $operation ) ? strtolower( $operation ) : 'train';
		if ( ! isset( self::ML_ROUTING_KEYS[ $operation ] ) ) {
			$operation = 'train';
		}

		$job_id  = wp_generate_uuid4();
		$message = self::build_tool_execution_message( $job_id, $tool_name, $arguments, $context, 'async' );

		$message['operation'] = $operation;

		$success = $this->publish( 'ml', self::ML_ROUTING_KEYS[ $operation ], $message );

		if ( $success ) {
			set_transient( 'wp_mcp_ai_job_' . $job_id, $message, 7200 );
			return $job_id;
		}

		return false;
	}

	/**
	 * Check if a job has completed and get its result.
	 *
	 * @param string $job_id Job ID.
	 * @return array|null Result array or null if not ready.
	 */
	public function get_job_result( $job_id ) {
		$result = get_transient( 'wp_mcp_ai_job_result_' . $job_id );

		if ( false !== $result ) {
			// Clean up transients.
			delete_transient( 'wp_mcp_ai_job_' . $job_id );
			delete_transient( 'wp_mcp_ai_job_result_' . $job_id );
			return $result;
		}

		return null;
	}

	/**
	 * Store a job result.
	 *
	 * @param string $job_id Job ID.
	 * @param mixed  $result Job result.
	 * @param string $status Status: 'success', 'error', 'timeout'.
	 */
	public function store_job_result( $job_id, $result, $status = 'success' ) {
		$result_data = array(
			'job_id'       => $job_id,
			'result'       => $result,
			'status'       => $status,
			'completed_at' => current_time( 'mysql' ),
		);

		set_transient( 'wp_mcp_ai_job_result_' . $job_id, $result_data, 3600 );

		// Also publish to results queue for SSE updates.
		$this->publish( 'tools', 'results', $result_data );
	}

	/**
	 * Get queue statistics.
	 *
	 * @return array Queue statistics.
	 */
	public function get_queue_stats() {
		if ( ! $this->is_available() ) {
			return array(
				'available' => false,
				'error'     => 'RabbitMQ not available',
			);
		}

		$stats = array(
			'available' => true,
			'queues'    => array(),
		);

		try {
			$channel = $this->get_channel();

			foreach ( self::QUEUES as $name => $config ) {
				$queue = new AMQPQueue( $channel );
				$queue->setName( $this->get_queue_name( $name ) );

				// This is a passive declare to get queue info.
				try {
					$queue->setFlags( AMQP_PASSIVE );
					$queue->declareQueue();

					$stats['queues'][ $name ] = array(
						'messages'  => method_exists( $queue, 'getLength' ) ? $queue->getLength() : 0,
						'consumers' => 0, // Would require management API for accurate count.
					);
				} catch ( Exception $e ) {
					$stats['queues'][ $name ] = array(
						'error' => 'Queue not found',
					);
				}
			}
		} catch ( Exception $e ) {
			$stats['error'] = $e->getMessage();
		}

		return $stats;
	}

	/**
	 * Health check for RabbitMQ connection.
	 *
	 * @return array Health status.
	 */
	public function health_check() {
		$status = array(
			'status'     => 'unknown',
			'connection' => array(
				'connected' => false,
				'host'      => $this->config['host'],
				'port'      => $this->config['port'],
				'vhost'     => $this->config['vhost'],
			),
			'extension'  => extension_loaded( 'amqp' ),
			'enabled'    => $this->config['enabled'],
		);

		if ( ! $this->config['enabled'] ) {
			$status['status'] = 'disabled';
			return $status;
		}

		if ( ! extension_loaded( 'amqp' ) ) {
			$status['status'] = 'extension_missing';
			return $status;
		}

		try {
			$this->connect();
			$status['connection']['connected'] = true;
			$status['status']                  = 'healthy';
			$status['queues']                  = $this->get_queue_stats();
		} catch ( Exception $e ) {
			$status['status'] = 'connection_failed';
			$status['error']  = $e->getMessage();
		}

		return $status;
	}

	/**
	 * Destructor - ensure connection is closed.
	 */
	public function __destruct() {
		$this->disconnect();
	}
}
