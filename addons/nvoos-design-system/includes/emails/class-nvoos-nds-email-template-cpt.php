<?php
/**
 * NV oOS Design System — Email Template CPT
 *
 * Registers the private `nds_email_template` post type that stores email
 * templates: built-in seeds, user-created templates, and AI-generated
 * drafts. Post content is the template HTML; post status gates activation
 * (drafts can be previewed but not activated without review).
 *
 * @package NV_oOS_Design_System
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email template custom post type.
 *
 * @since 0.2.0
 */
class NV_oOS_Design_System_Email_Template_CPT {

	/**
	 * Post type slug.
	 *
	 * @var string
	 */
	const POST_TYPE = 'nvoos_nds_email';

	/**
	 * Meta key for the template source ('builtin' | 'ai' | 'custom').
	 *
	 * @var string
	 */
	const META_SOURCE = '_nvoos_nds_template_source';

	/**
	 * Meta key for the template scope ('full' | 'body').
	 *
	 * @var string
	 */
	const META_SCOPE = '_nvoos_nds_template_scope';

	/**
	 * Meta key for per-template settings (logo_url, sub_brand, confidential,
	 * admin_email).
	 *
	 * @var string
	 */
	const META_SETTINGS = '_nvoos_nds_template_settings';

	/**
	 * Whether the post type has been registered.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Register the post type on init.
	 *
	 * @return void
	 */
	public static function register() {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Email Templates', 'nvoos-design-system' ),
					'singular_name' => __( 'Email Template', 'nvoos-design-system' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_menu'    => false,
				'show_in_rest'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title', 'editor', 'revisions' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Migrate templates stored under the pre-1.0 `nds_email_template` type.
	 *
	 * Runs once per site on `init`. The old type and its `_nds_template_*`
	 * meta keys are renamed to the prefixed `nvoos_nds_*` names.
	 *
	 * @since 1.0.1
	 * @return void
	 */
	public static function migrate_legacy() {
		if ( get_option( 'nvoos_nds_cpt_migrated' ) ) {
			return;
		}

		$legacy = get_posts(
			array(
				'post_type'      => 'nds_email_template',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$meta_map = array(
			'_nds_template_source'   => self::META_SOURCE,
			'_nds_template_scope'    => self::META_SCOPE,
			'_nds_template_settings' => self::META_SETTINGS,
		);

		foreach ( $legacy as $post_id ) {
			set_post_type( (int) $post_id, self::POST_TYPE );

			foreach ( $meta_map as $old_key => $new_key ) {
				$value = get_post_meta( $post_id, $old_key, true );
				if ( ! metadata_exists( 'post', $post_id, $new_key ) && '' !== $value && null !== $value ) {
					update_post_meta( $post_id, $new_key, $value );
				}
				delete_post_meta( $post_id, $old_key );
			}
		}

		update_option( 'nvoos_nds_cpt_migrated', 1, false );
	}

	/**
	 * Create (or reset) a template post.
	 *
	 * @param string $slug      Template slug (post_name).
	 * @param string $title     Human-readable title.
	 * @param string $html      Template HTML (post content).
	 * @param string $source    Source: 'builtin' | 'ai' | 'custom'.
	 * @param string $scope     Scope: 'full' | 'body'.
	 * @param array  $settings  Per-template settings.
	 * @param string $status    Post status ('publish' or 'draft').
	 * @return int|\WP_Error Post ID on success.
	 */
	public static function upsert( $slug, $title, $html, $source = 'custom', $scope = 'full', $settings = array(), $status = 'publish' ) {
		$slug  = is_scalar( $slug ) ? (string) $slug : '';
		$title = is_scalar( $title ) ? (string) $title : '';

		$html = NV_oOS_Design_System_Email_Sanitizer::sanitize( $html );

		$safe = NV_oOS_Design_System_Email_Sanitizer::validate( $html );
		if ( is_wp_error( $safe ) ) {
			return $safe;
		}

		$existing = self::get_by_slug( $slug );

		$postarr = array(
			'post_name'    => sanitize_title( $slug ),
			'post_title'   => sanitize_text_field( $title ),
			'post_content' => $html,
			'post_status'  => 'publish' === $status ? 'publish' : 'draft',
			'post_type'    => self::POST_TYPE,
		);

		// Email templates legitimately contain <style>, VML and conditional
		// comments. Core's KSES filter strips those unless the current user has
		// `unfiltered_html` — which is false on front-end requests (where the
		// seeder runs), in cron and in WP-CLI. The content has already passed
		// the active-content validator above, so lift KSES for this one write
		// and restore it immediately.
		$kses_lifted = false;
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			kses_remove_filters();
			$kses_lifted = true;
		}

		try {
			if ( $existing instanceof WP_Post ) {
				$postarr['ID'] = $existing->ID;
				$post_id       = wp_update_post( wp_slash( $postarr ), true );
			} else {
				$post_id = wp_insert_post( wp_slash( $postarr ), true );
			}
		} finally {
			if ( $kses_lifted ) {
				kses_init_filters();
			}
		}

		if ( is_wp_error( $post_id ) || 0 === $post_id ) {
			return is_wp_error( $post_id ) ? $post_id : new WP_Error( 'nvoos_nds_email_template_insert_failed', __( 'Could not save the email template.', 'nvoos-design-system' ) );
		}

		update_post_meta( $post_id, self::META_SOURCE, sanitize_key( is_scalar( $source ) ? (string) $source : 'custom' ) );
		update_post_meta( $post_id, self::META_SCOPE, 'body' === $scope ? 'body' : 'full' );
		update_post_meta( $post_id, self::META_SETTINGS, self::sanitize_settings( $settings ) );

		return (int) $post_id;
	}

	/**
	 * Look up a template post by slug.
	 *
	 * @param string $slug Template slug.
	 * @return WP_Post|null
	 */
	public static function get_by_slug( $slug ) {
		if ( empty( $slug ) ) {
			return null;
		}

		$posts = get_posts(
			array(
				'name'           => sanitize_title( $slug ),
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);

		return empty( $posts ) ? null : $posts[0];
	}

	/**
	 * List all template posts (published + drafts), newest first.
	 *
	 * @return WP_Post[]
	 */
	public static function get_all_templates() {
		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 50,
				'orderby'        => array(
					'post_status' => 'ASC',
					'date'        => 'DESC',
				),
				'no_found_rows'  => true,
			)
		);
	}

	/**
	 * Get a template's source meta.
	 *
	 * @param int $post_id Template post ID.
	 * @return string 'builtin' | 'ai' | 'custom'.
	 */
	public static function get_source( $post_id ) {
		$source = get_post_meta( $post_id, self::META_SOURCE, true );
		return in_array( $source, array( 'builtin', 'ai', 'custom' ), true ) ? $source : 'custom';
	}

	/**
	 * Get a template's scope meta.
	 *
	 * @param int $post_id Template post ID.
	 * @return string 'full' | 'body'.
	 */
	public static function get_scope( $post_id ) {
		$scope = get_post_meta( $post_id, self::META_SCOPE, true );
		return 'body' === $scope ? 'body' : 'full';
	}

	/**
	 * Get a template's per-template settings (with defaults).
	 *
	 * @param int $post_id Template post ID.
	 * @return array{logo_url: string, sub_brand: string, confidential: string, admin_email: string}
	 */
	public static function get_settings( $post_id ) {
		$saved = get_post_meta( $post_id, self::META_SETTINGS, true );

		$defaults = array(
			'logo_url'     => '',
			'sub_brand'    => '',
			'confidential' => '',
			'admin_email'  => '',
		);

		if ( ! is_array( $saved ) ) {
			return $defaults;
		}

		return array_merge( $defaults, self::sanitize_settings( $saved ) );
	}

	/**
	 * Sanitize per-template settings.
	 *
	 * @param array $settings Raw settings.
	 * @return array{logo_url: string, sub_brand: string, confidential: string, admin_email: string}
	 */
	private static function sanitize_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return array(
			'logo_url'     => isset( $settings['logo_url'] ) && is_scalar( $settings['logo_url'] ) ? esc_url_raw( (string) $settings['logo_url'] ) : '',
			'sub_brand'    => isset( $settings['sub_brand'] ) && is_scalar( $settings['sub_brand'] ) ? sanitize_text_field( (string) $settings['sub_brand'] ) : '',
			'confidential' => isset( $settings['confidential'] ) && is_scalar( $settings['confidential'] ) ? sanitize_text_field( (string) $settings['confidential'] ) : '',
			'admin_email'  => isset( $settings['admin_email'] ) && is_scalar( $settings['admin_email'] ) ? sanitize_email( (string) $settings['admin_email'] ) : '',
		);
	}
}
