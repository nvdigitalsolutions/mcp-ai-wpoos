<?php
/**
 * Canvas async operation queue.
 *
 * Long model calls (decompose, SVG layering, segmentation, 4K/8K work) are
 * queued through Action Scheduler when available, with a single-event cron
 * fallback. The SPA polls the operation node for status.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Canvas_Jobs' ) ) {
	/**
	 * Queue and run canvas operations out of band.
	 */
	class NV_oOS_Media_Studio_Canvas_Jobs {

		/**
		 * Action hook fired by the queue.
		 *
		 * @var string
		 */
		const HOOK = 'nvoos_media_studio_canvas_run_operation';

		/**
		 * Action Scheduler group.
		 *
		 * @var string
		 */
		const GROUP = 'nvoos-canvas';

		/**
		 * Register the worker hook.
		 *
		 * @return void
		 */
		public static function init() {
			add_action( self::HOOK, array( __CLASS__, 'run' ), 10, 3 );
		}

		/**
		 * Whether async execution is enabled.
		 *
		 * @return bool
		 */
		public static function is_enabled() {
			/**
			 * Filter whether canvas operations are queued.
			 *
			 * @param bool $enabled Default true.
			 */
			return (bool) apply_filters( 'nvoos_canvas_async_enabled', true );
		}

		/**
		 * Whether an operation should be queued.
		 *
		 * @param string $recipe Recipe id.
		 * @param array  $params Recipe parameters.
		 * @return bool
		 */
		public static function should_queue( $recipe, array $params ) {
			return self::is_enabled() && NV_oOS_Media_Studio_Canvas_Recipes::is_long_running( $recipe, $params );
		}

		/**
		 * Queue an operation.
		 *
		 * @param int    $document_id Document id.
		 * @param int    $user_id     Acting user.
		 * @param string $node_id     Graph node id.
		 * @return bool
		 */
		public static function enqueue( $document_id, $user_id, $node_id ) {
			$args = array( absint( $document_id ), absint( $user_id ), sanitize_text_field( (string) $node_id ) );

			if ( function_exists( 'as_enqueue_async_action' ) ) {
				$action_id = as_enqueue_async_action( self::HOOK, $args, self::GROUP, true );

				return is_numeric( $action_id ) && (int) $action_id > 0;
			}

			if ( function_exists( 'wp_schedule_single_event' ) ) {
				$scheduled = wp_schedule_single_event( time() + 5, self::HOOK, $args );

				if ( is_wp_error( $scheduled ) ) {
					return false;
				}

				if ( function_exists( 'spawn_cron' ) ) {
					spawn_cron();
				}

				return false !== $scheduled;
			}

			return false;
		}

		/**
		 * Worker callback.
		 *
		 * @param int    $document_id Document id.
		 * @param int    $user_id     Acting user.
		 * @param string $node_id     Graph node id.
		 * @return void
		 */
		public static function run( $document_id, $user_id, $node_id ) {
			NV_oOS_Media_Studio_Canvas_Operations::run_node( absint( $document_id ), absint( $user_id ), sanitize_text_field( (string) $node_id ) );
		}
	}
}
