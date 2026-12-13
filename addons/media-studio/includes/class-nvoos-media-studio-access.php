<?php
/**
 * NV oOS Media Studio — Access helpers.
 *
 * Central object-level checks shared by the REST controllers, the canvas
 * services, the AI service, and the agent tools. Media Studio handles
 * attachments that may be private, so every path that reads or forwards an
 * attachment checks `read_post` for the acting user instead of a generic
 * `read` capability.
 *
 * @package NV_oOS_Media_Studio
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Access' ) ) {
	/**
	 * Object-level access helpers.
	 */
	class NV_oOS_Media_Studio_Access {

		/**
		 * Whether a user may read an attachment.
		 *
		 * Uses the object-level `read_post` capability (never the generic
		 * `read` cap), so a user cannot reach another author's private media
		 * by supplying its ID.
		 *
		 * @param int $attachment_id Attachment post ID.
		 * @param int $user_id       Acting user ID.
		 * @return bool
		 */
		public static function can_read_attachment( $attachment_id, $user_id ) {
			$attachment_id = absint( $attachment_id );
			$user_id       = absint( $user_id );

			if ( ! $attachment_id || ! $user_id ) {
				return false;
			}

			if ( 'attachment' !== get_post_type( $attachment_id ) ) {
				return false;
			}

			return (bool) user_can( $user_id, 'read_post', $attachment_id );
		}

		/**
		 * WP_Error for an attachment the acting user may not read.
		 *
		 * @param int $attachment_id Attachment post ID.
		 * @return WP_Error
		 */
		public static function attachment_forbidden( $attachment_id ) {
			return new WP_Error(
				'nvoos_ms_attachment_forbidden',
				sprintf(
					/* translators: %d: attachment ID */
					__( 'You do not have permission to use attachment %d.', 'nvoos-media-studio' ),
					absint( $attachment_id )
				),
				array( 'status' => 403 )
			);
		}
	}
}
