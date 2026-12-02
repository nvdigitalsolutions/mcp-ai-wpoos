<?php
/**
 * Queue message normaliser.
 *
 * RabbitMQ carries two message generations: the legacy tool envelope
 * (`tool_name` / `arguments` / `context`) and the queue-client envelope
 * (`handler` / `payload` / `job_id`). Workers need one shape to dispatch on, so
 * this class is the single translation point — used by the generic queue worker
 * and the dedicated ML consumer alike.
 *
 * @package WP_MCP_AI
 * @since   1.3.0
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue message normaliser.
 */
final class WP_MCP_AI_Queue_Message {

	/**
	 * ML training handler name.
	 */
	const HANDLER_ML_TRAIN = 'nvoos.ml.train';

	/**
	 * Normalise a decoded queue message.
	 *
	 * @param array $message Decoded JSON message.
	 * @return array{
	 *     type:string,
	 *     job_id:string,
	 *     tool_name?:string,
	 *     arguments?:array,
	 *     context?:array,
	 *     handler?:string,
	 *     payload?:array,
	 *     request?:array
	 * }
	 */
	public static function normalize( array $message ) {
		$job_id = isset( $message['job_id'] ) ? (string) $message['job_id'] : '';

		// Legacy tool envelope.
		if ( isset( $message['tool_name'] ) && is_string( $message['tool_name'] ) && '' !== $message['tool_name'] ) {
			return array(
				'type'      => 'tool',
				'job_id'    => $job_id,
				'tool_name' => $message['tool_name'],
				'arguments' => isset( $message['arguments'] ) && is_array( $message['arguments'] ) ? $message['arguments'] : array(),
				'context'   => isset( $message['context'] ) && is_array( $message['context'] ) ? $message['context'] : array(),
			);
		}

		// Queue-client envelope.
		if ( isset( $message['handler'] ) && is_string( $message['handler'] ) && '' !== $message['handler'] ) {
			$payload = isset( $message['payload'] ) && is_array( $message['payload'] ) ? $message['payload'] : array();

			if ( self::HANDLER_ML_TRAIN === $message['handler'] ) {
				$request = isset( $payload['request'] ) && is_array( $payload['request'] )
					? $payload['request']
					: $payload;

				return array(
					'type'    => 'ml_train',
					'job_id'  => $job_id,
					'handler' => $message['handler'],
					'request' => $request,
				);
			}

			return array(
				'type'    => 'handler',
				'job_id'  => $job_id,
				'handler' => $message['handler'],
				'payload' => $payload,
			);
		}

		return array(
			'type'   => 'invalid',
			'job_id' => $job_id,
		);
	}
}
