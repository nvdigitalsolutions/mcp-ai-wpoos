<?php
/**
 * CRM Business Profile store.
 *
 * One validated business context for the CRM toolkit: identity, market,
 * discovery hints, exclusion policy and sender identity. The profile is
 * intentionally separate from the ICP scoring profiles — ICP profiles are
 * plural scoring contracts, while this is the singular business context the
 * import gate and the pre-send gate read.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.4.0
 *
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Business Profile store.
 *
 * @since 3.4.0
 */
class WP_MCP_AI_CRM_Business_Profile {

	/**
	 * Option key.
	 *
	 * @var string
	 */
	const OPTION = 'wp_mcp_ai_crm_business_profiles';

	/**
	 * Schema version.
	 *
	 * @var int
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * Default profile slug.
	 *
	 * @var string
	 */
	const DEFAULT_SLUG = 'default';

	/**
	 * Maximum list items per field.
	 *
	 * @var int
	 */
	const MAX_LIST_ITEMS = 100;

	/**
	 * Maximum characters per list item.
	 *
	 * @var int
	 */
	const MAX_ITEM_LENGTH = 80;

	/**
	 * Request-scoped cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Keys changed by the last save.
	 *
	 * @var array
	 */
	private static $last_changed = array();

	/**
	 * Profile field schema.
	 *
	 * @return array<string,array>
	 */
	public static function fields() {
		return array(
			'business_name'          => array(
				'type'    => 'text',
				'default' => '',
			),
			'description'            => array(
				'type'    => 'textarea',
				'default' => '',
			),
			'services'               => array(
				'type'    => 'list',
				'default' => array(),
			),
			'website_url'            => array(
				'type'    => 'url',
				'default' => '',
			),
			'target_industries'      => array(
				'type'    => 'list',
				'default' => array(),
			),
			'target_locations'       => array(
				'type'    => 'list',
				'default' => array(),
			),
			'target_roles'           => array(
				'type'    => 'list',
				'default' => array(),
			),
			'company_size_min'       => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 1000000,
			),
			'company_size_max'       => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 1000000,
			),
			'include_keywords'       => array(
				'type'    => 'list',
				'default' => array(),
			),
			'exclude_keywords'       => array(
				'type'    => 'list',
				'default' => array(),
			),
			'competitors'            => array(
				'type'    => 'list',
				'default' => array(),
			),
			'exclude_agencies'       => array(
				'type'    => 'bool',
				'default' => false,
			),
			'exclude_tech_companies' => array(
				'type'    => 'bool',
				'default' => false,
			),
			'exclude_recruiters'     => array(
				'type'    => 'bool',
				'default' => false,
			),
			'exclude_junior_roles'   => array(
				'type'    => 'bool',
				'default' => false,
			),
			'require_demand_signal'  => array(
				'type'    => 'bool',
				'default' => true,
			),
			'evidence_ttl_days'      => array(
				'type'    => 'int',
				'default' => 14,
				'min'     => 1,
				'max'     => 365,
			),
			'sender_name'            => array(
				'type'    => 'text',
				'default' => '',
			),
			'sender_email'           => array(
				'type'    => 'email',
				'default' => '',
			),
			'reply_to'               => array(
				'type'    => 'email',
				'default' => '',
			),
			'postal_address'         => array(
				'type'    => 'textarea',
				'default' => '',
			),
			'booking_url'            => array(
				'type'    => 'url',
				'default' => '',
			),
			'icp_profile_slug'       => array(
				'type'    => 'key',
				'default' => '',
			),
		);
	}

	/**
	 * Default profile.
	 *
	 * @param string $slug Profile slug.
	 * @return array
	 */
	public static function defaults( $slug = self::DEFAULT_SLUG ) {
		$profile = array(
			'slug' => sanitize_key( $slug ) ? sanitize_key( $slug ) : self::DEFAULT_SLUG,
		);

		foreach ( self::fields() as $key => $spec ) {
			$profile[ $key ] = $spec['default'];
		}

		$profile['schema_version'] = self::SCHEMA_VERSION;
		$profile['updated_at']     = '';
		$profile['updated_by']     = 0;

		return $profile;
	}

	/**
	 * All stored profiles.
	 *
	 * @return array
	 */
	public static function get_all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = is_array( $stored ) ? $stored : array();
		}

		return self::$cache;
	}

	/**
	 * Whether a profile exists.
	 *
	 * @param string $slug Profile slug.
	 * @return bool
	 */
	public static function has( $slug ) {
		$slug = sanitize_key( $slug );
		$all  = self::get_all();

		return '' !== $slug && isset( $all[ $slug ] );
	}

	/**
	 * Resolve a profile, merging defaults.
	 *
	 * @param string $slug Profile slug.
	 * @return array
	 */
	public static function get( $slug = self::DEFAULT_SLUG ) {
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			$slug = self::DEFAULT_SLUG;
		}

		$all    = self::get_all();
		$stored = isset( $all[ $slug ] ) && is_array( $all[ $slug ] ) ? $all[ $slug ] : array();

		return wp_parse_args( $stored, self::defaults( $slug ) );
	}

	/**
	 * Default profile.
	 *
	 * @return array
	 */
	public static function get_default() {
		return self::get( self::DEFAULT_SLUG );
	}

	/**
	 * Keys changed by the last save.
	 *
	 * @return array
	 */
	public static function get_last_changed() {
		return self::$last_changed;
	}

	/**
	 * Save a partial profile.
	 *
	 * @param string $slug    Profile slug.
	 * @param array  $fields  Partial fields.
	 * @param array  $context Optional context (`user_id`).
	 * @return array|WP_Error
	 */
	public static function save( $slug, $fields, $context = array() ) {
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			$slug = self::DEFAULT_SLUG;
		}

		if ( ! is_array( $fields ) ) {
			return new WP_Error(
				'wp_mcp_ai_invalid_profile_fields',
				__( 'Profile fields must be an object.', 'mcp-ai-wpoos-pro' )
			);
		}

		$all      = self::get_all();
		$existing = isset( $all[ $slug ] ) && is_array( $all[ $slug ] ) ? $all[ $slug ] : self::defaults( $slug );

		$sanitized = self::sanitize( $fields );
		if ( is_wp_error( $sanitized ) ) {
			return $sanitized;
		}

		$clean                   = array_merge( $existing, $sanitized );
		$clean['slug']           = $slug;
		$clean['schema_version'] = self::SCHEMA_VERSION;
		$clean['updated_at']     = gmdate( 'c' );
		$clean['updated_by']     = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();

		$changed = array();
		foreach ( $sanitized as $key => $value ) {
			$old = array_key_exists( $key, $existing ) ? $existing[ $key ] : null;
			if ( $old !== $value ) {
				$changed[] = $key;
			}
		}

		$all[ $slug ] = $clean;
		update_option( self::OPTION, $all, false );
		self::$cache        = $all;
		self::$last_changed = $changed;

		self::audit( $slug, $changed, $clean );

		/**
		 * Fires after a business profile is saved.
		 *
		 * @since 3.4.0
		 *
		 * @param string $slug    Profile slug.
		 * @param array  $profile Saved profile.
		 * @param array  $changed Changed keys.
		 */
		do_action( 'wp_mcp_ai_crm_business_profile_updated', $slug, $clean, $changed );

		return $clean;
	}

	/**
	 * Delete a profile.
	 *
	 * @param string $slug Profile slug.
	 * @return bool
	 */
	public static function delete( $slug ) {
		$slug = sanitize_key( $slug );
		$all  = self::get_all();

		if ( ! isset( $all[ $slug ] ) ) {
			return false;
		}

		unset( $all[ $slug ] );
		update_option( self::OPTION, $all, false );
		self::$cache = $all;
		self::audit( $slug, array( 'deleted' ), array() );

		return true;
	}

	/**
	 * Sanitise a partial field map.
	 *
	 * @param array $input    Raw fields.
	 * @return array|WP_Error
	 */
	public static function sanitize( $input ) {
		$fields = self::fields();
		$clean  = array();

		foreach ( $input as $key => $value ) {
			$key = sanitize_key( (string) $key );

			if ( ! isset( $fields[ $key ] ) ) {
				return new WP_Error(
					'wp_mcp_ai_invalid_profile_field',
					sprintf(
						/* translators: %s: field key */
						__( 'Unknown profile field "%s".', 'mcp-ai-wpoos-pro' ),
						$key
					),
					array( 'field' => $key )
				);
			}

			$spec = $fields[ $key ];

			switch ( $spec['type'] ) {
				case 'list':
					$clean[ $key ] = self::sanitize_list( $value );
					break;

				case 'bool':
					$clean[ $key ] = ! empty( $value );
					break;

				case 'int':
					$int = absint( $value );
					if ( isset( $spec['min'] ) ) {
						$int = max( (int) $spec['min'], $int );
					}
					if ( isset( $spec['max'] ) ) {
						$int = min( (int) $spec['max'], $int );
					}
					$clean[ $key ] = $int;
					break;

				case 'email':
					$email = sanitize_email( (string) $value );
					if ( '' !== trim( (string) $value ) && ! is_email( $email ) ) {
						return new WP_Error(
							'wp_mcp_ai_invalid_profile_email',
							sprintf(
								/* translators: %s: field key */
								__( 'Invalid email for "%s".', 'mcp-ai-wpoos-pro' ),
								$key
							),
							array( 'field' => $key )
						);
					}
					$clean[ $key ] = $email;
					break;

				case 'url':
					$url = trim( (string) $value );
					if ( '' !== $url ) {
						$url    = esc_url_raw( $url );
						$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
						if ( '' === $url || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
							return new WP_Error(
								'wp_mcp_ai_invalid_profile_url',
								sprintf(
									/* translators: %s: field key */
									__( 'Invalid URL for "%s"; use http or https.', 'mcp-ai-wpoos-pro' ),
									$key
								),
								array( 'field' => $key )
							);
						}
					}
					$clean[ $key ] = $url;
					break;

				case 'textarea':
					$clean[ $key ] = sanitize_textarea_field( (string) $value );
					break;

				case 'key':
					$clean[ $key ] = sanitize_key( (string) $value );
					break;

				case 'text':
				default:
					$clean[ $key ] = sanitize_text_field( (string) $value );
					break;
			}
		}

		return $clean;
	}

	/**
	 * Sanitise a list value.
	 *
	 * @param mixed $value Raw list (array or newline/comma string).
	 * @return array
	 */
	public static function sanitize_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n,]+/', $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$items = array();
		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$item = trim( sanitize_text_field( (string) $item ) );
			if ( '' === $item ) {
				continue;
			}
			$items[] = mb_substr( $item, 0, self::MAX_ITEM_LENGTH );
		}

		return array_slice( array_values( array_unique( $items ) ), 0, self::MAX_LIST_ITEMS );
	}

	/**
	 * Profile health checks.
	 *
	 * @param array $profile Profile.
	 * @return array
	 */
	public static function profile_health( $profile ) {
		$profile = wp_parse_args( is_array( $profile ) ? $profile : array(), self::defaults() );

		$warnings  = array();
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$site_host = $site_host ? strtolower( preg_replace( '/^www\./', '', $site_host ) ) : '';

		$sender_host = '';
		if ( ! empty( $profile['sender_email'] ) ) {
			$parts       = explode( '@', strtolower( (string) $profile['sender_email'] ) );
			$sender_host = isset( $parts[1] ) ? preg_replace( '/^www\./', '', $parts[1] ) : '';
		}

		$domain_match = ( '' !== $sender_host && '' !== $site_host && $sender_host === $site_host );
		if ( '' === $sender_host ) {
			$warnings[] = __( 'Sender email is not set.', 'mcp-ai-wpoos-pro' );
		} elseif ( ! $domain_match ) {
			$warnings[] = __( 'Sender email domain does not match the site domain.', 'mcp-ai-wpoos-pro' );
		}

		$postal_present = '' !== trim( (string) $profile['postal_address'] );
		if ( ! $postal_present ) {
			$warnings[] = __( 'Postal address is not set; CAN-SPAM cold email requires one.', 'mcp-ai-wpoos-pro' );
		}

		$booking_valid = true;
		if ( '' !== (string) $profile['booking_url'] ) {
			$scheme        = strtolower( (string) wp_parse_url( (string) $profile['booking_url'], PHP_URL_SCHEME ) );
			$booking_valid = in_array( $scheme, array( 'http', 'https' ), true );
		}
		if ( ! $booking_valid ) {
			$warnings[] = __( 'Booking URL is not a valid http(s) URL.', 'mcp-ai-wpoos-pro' );
		}

		$age_days = null;
		if ( ! empty( $profile['updated_at'] ) ) {
			$ts = strtotime( (string) $profile['updated_at'] );
			if ( $ts ) {
				$age_days = max( 0, (int) floor( ( time() - $ts ) / DAY_IN_SECONDS ) );
			}
		}
		if ( null !== $age_days && $age_days > 180 ) {
			$warnings[] = __( 'The business profile has not been reviewed in over 180 days.', 'mcp-ai-wpoos-pro' );
		}

		return array(
			'sender_domain_matches_site' => $domain_match,
			'postal_address_present'     => $postal_present,
			'booking_url_valid'          => $booking_valid,
			'profile_age_days'           => $age_days,
			'completeness'               => self::completeness( $profile ),
			'warnings'                   => $warnings,
		);
	}

	/**
	 * Rough completeness percentage.
	 *
	 * @param array $profile Profile.
	 * @return int
	 */
	public static function completeness( $profile ) {
		$fields = self::fields();
		$total  = count( $fields );
		if ( 0 === $total ) {
			return 0;
		}

		$filled = 0;
		foreach ( $fields as $key => $spec ) {
			$value = array_key_exists( $key, $profile ) ? $profile[ $key ] : $spec['default'];

			if ( is_array( $value ) ) {
				if ( ! empty( $value ) ) {
					++$filled;
				}
			} elseif ( is_bool( $value ) ) {
				++$filled;
			} elseif ( '' !== trim( (string) $value ) && '0' !== (string) $value ) {
				++$filled;
			}
		}

		return (int) round( ( $filled / $total ) * 100 );
	}

	/**
	 * Derived discovery hints. Data only; nothing is fetched.
	 *
	 * @param array $profile Profile.
	 * @return array
	 */
	public static function discovery_hints( $profile ) {
		$profile    = wp_parse_args( is_array( $profile ) ? $profile : array(), self::defaults() );
		$services   = (array) $profile['services'];
		$locations  = (array) $profile['target_locations'];
		$industries = (array) $profile['target_industries'];
		$queries    = array();

		if ( ! empty( $services ) ) {
			foreach ( array_slice( $services, 0, 5 ) as $service ) {
				if ( ! empty( $locations ) ) {
					foreach ( array_slice( $locations, 0, 4 ) as $location ) {
						$queries[] = $service . ' in ' . $location;
					}
				} else {
					$queries[] = $service;
				}
			}
		} elseif ( ! empty( $industries ) ) {
			foreach ( array_slice( $industries, 0, 5 ) as $industry ) {
				$queries[] = $industry;
			}
		}

		$exclude = array_merge(
			(array) $profile['exclude_keywords'],
			(array) $profile['competitors']
		);
		if ( ! empty( $profile['exclude_agencies'] ) ) {
			$exclude[] = 'agency';
		}
		if ( ! empty( $profile['exclude_tech_companies'] ) ) {
			$exclude[] = 'tech company';
		}
		if ( ! empty( $profile['exclude_recruiters'] ) ) {
			$exclude[] = 'recruiter';
		}
		if ( ! empty( $profile['exclude_junior_roles'] ) ) {
			$exclude[] = 'junior';
		}

		return array(
			'queries'       => array_slice( array_values( array_unique( $queries ) ), 0, 20 ),
			'include_terms' => array_slice( array_values( array_unique( array_merge( $services, $industries, (array) $profile['include_keywords'] ) ) ), 0, 50 ),
			'exclude_terms' => array_slice( array_values( array_unique( $exclude ) ), 0, 50 ),
		);
	}

	/**
	 * Clear the request-scoped cache.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$cache        = null;
		self::$last_changed = array();
	}

	/**
	 * Audit a profile change.
	 *
	 * @param string $slug    Profile slug.
	 * @param array  $changed Changed keys.
	 * @param array  $profile Profile.
	 * @return void
	 */
	private static function audit( $slug, $changed, $profile ) {
		if ( ! class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
			return;
		}

		WP_MCP_AI_CRM_Audit::record(
			'business_profile_updated',
			'business_profile',
			$slug,
			array(
				'changed' => implode( ',', (array) $changed ),
				'fields'  => count( (array) $profile ),
			)
		);
	}
}
