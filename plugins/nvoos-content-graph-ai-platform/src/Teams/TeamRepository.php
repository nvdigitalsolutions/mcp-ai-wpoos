<?php
/**
 * Team Repository.
 *
 * Data access layer for teams.
 * Handles all database queries and caching for team data.
 *
 * @package NvoosContentGraphAiPlatform
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

declare(strict_types=1);

namespace NvoosContentGraphAiPlatform\Teams;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles team data persistence and retrieval.
 */
class TeamRepository {
	/**
	 * Log an event through the base plugin's logger when present
	 * (monolith mode), falling back to error_log in standalone mode.
	 *
	 * @since 2.0.0
	 *
	 * @param string $level   Log level.
	 * @param string $message Log message.
	 */
	private static function log_event( $level, $message ) {
		if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
			\WP_MCP_AI_Logger::log_event( $level, $message );
			return;
		}
		error_log( sprintf( '[nvoos-content-graph-ai-platform] %s: %s', $level, $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Standalone fallback when the base logger is absent.
	}
	/**
	 * Cache group for teams.
	 */
	const CACHE_GROUP = 'wp_mcp_ai_teams';

	/**
	 * Cache expiration time (1 hour).
	 */
	const CACHE_EXPIRATION = HOUR_IN_SECONDS;

	/**
	 * Find all teams.
	 *
	 * @param array $args Query arguments.
	 * @return \WP_Post[] Array of team posts.
	 */
	public function find_all( $args = array() ) {
		$cache_key = 'all_teams_' . md5( wp_json_encode( $args ) );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( false !== $cached ) {
			return $cached;
		}

		$defaults = array(
			'post_type'      => TeamCpt::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		);

		$query_args = wp_parse_args( $args, $defaults );
		$query      = new \WP_Query( $query_args );
		$teams      = $query->posts;

		wp_cache_set( $cache_key, $teams, self::CACHE_GROUP, self::CACHE_EXPIRATION );

		return $teams;
	}

	/**
	 * Find one team by slug or ID.
	 *
	 * @param string|int $team Team slug or ID.
	 * @return \WP_Post|null Team post or null if not found.
	 */
	public function find_one( $team ) {
		if ( is_numeric( $team ) ) {
			$post = get_post( absint( $team ) );

			if ( $post && TeamCpt::POST_TYPE === $post->post_type && 'publish' === $post->post_status ) {
				return $post;
			}

			return null;
		}

		$cache_key = 'team_' . sanitize_key( $team );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( false !== $cached ) {
			return $cached;
		}

		$args = array(
			'post_type'      => TeamCpt::POST_TYPE,
			'post_status'    => 'publish',
			'name'           => sanitize_title( $team ),
			'posts_per_page' => 1,
			'no_found_rows'  => true,
		);

		$query = new \WP_Query( $args );

		if ( $query->have_posts() ) {
			$post = $query->posts[0];
			wp_cache_set( $cache_key, $post, self::CACHE_GROUP, self::CACHE_EXPIRATION );
			return $post;
		}

		return null;
	}

	/**
	 * Save a team.
	 *
	 * When no ID is supplied the repository resolves an existing team by its
	 * slug before inserting, so seeding cannot duplicate a team that is
	 * already present even if a caller forgets to look it up first.
	 *
	 * @param array $data Team data.
	 * @return int|\WP_Error Team ID on success, WP_Error on failure.
	 */
	public function save( $data ) {
		$team_id = isset( $data['id'] ) ? absint( $data['id'] ) : 0;

		/**
		 * Filters whether an insert resolves an existing team by slug first.
		 *
		 * @since 2.0.0
		 *
		 * @param bool  $upsert Whether to resolve by slug before inserting.
		 * @param array $data   Team data being saved.
		 */
		$upsert_by_slug = (bool) apply_filters( 'nvoos_content_graph_ai_platform_team_repository_upsert_by_slug', true, $data );

		if ( ! $team_id && $upsert_by_slug && ! empty( $data['slug'] ) ) {
			$team_id = $this->find_id_by_slug( $data['slug'] );
		}

		// Prepare post data.
		$post_data = array(
			'post_type'   => TeamCpt::POST_TYPE,
			'post_status' => 'publish',
		);

		if ( $team_id ) {
			$post_data['ID'] = $team_id;
		}

		if ( isset( $data['title'] ) ) {
			$post_data['post_title'] = sanitize_text_field( $data['title'] );
		}

		if ( isset( $data['slug'] ) ) {
			$post_data['post_name'] = sanitize_title( $data['slug'] );
		}

		if ( isset( $data['description'] ) ) {
			$post_data['post_content'] = wp_kses_post( $data['description'] );
		}

		// Insert or update the post.
		if ( $team_id ) {
			$result = wp_update_post( $post_data, true );
		} else {
			$result = wp_insert_post( $post_data, true );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$team_id = $result;

		// Update metadata.
		if ( isset( $data['members'] ) && is_array( $data['members'] ) ) {
			// Convert slugs to IDs if needed.
			$member_ids      = array();
			$missing_members = array();
			foreach ( $data['members'] as $member ) {
				if ( is_numeric( $member ) ) {
					$member_ids[] = absint( $member );
				} else {
					// Try to find profession by slug.
					$profession = get_posts(
						array(
							'post_type'      => 'mcp_ai_profession',
							'name'           => sanitize_title( $member ),
							'post_status'    => 'publish',
							'posts_per_page' => 1,
							'fields'         => 'ids',
						)
					);
					if ( ! empty( $profession ) ) {
						$member_ids[] = $profession[0];
					} else {
						// Log missing profession for debugging.
						$missing_members[] = $member;
						self::log_event(
							'warning',
							sprintf( 'Team %s references profession "%s" which does not exist in database.', $team_id, $member )
						);
					}
				}
			}

			// Log warning if some members couldn't be resolved.
			if ( ! empty( $missing_members ) ) {
				self::log_event(
					'warning',
					sprintf( 'Team ID %d saved with %d/%d members. Missing professions: %s', $team_id, count( $member_ids ), count( $data['members'] ), implode( ', ', $missing_members ) )
				);
			}

			update_post_meta( $team_id, TeamCpt::META_TEAM_MEMBERS, $member_ids );
		}

		if ( isset( $data['default_provider'] ) ) {
			update_post_meta( $team_id, TeamCpt::META_DEFAULT_PROVIDER, sanitize_key( $data['default_provider'] ) );
		}

		if ( isset( $data['default_model'] ) ) {
			update_post_meta( $team_id, TeamCpt::META_DEFAULT_MODEL, sanitize_text_field( $data['default_model'] ) );
		}

		if ( isset( $data['default_temperature'] ) ) {
			update_post_meta( $team_id, TeamCpt::META_DEFAULT_TEMPERATURE, floatval( $data['default_temperature'] ) );
		}

		// Clear cache.
		$this->clear_cache( $team_id );

		return $team_id;
	}

	/**
	 * Find a team post ID by slug, excluding trashed posts.
	 *
	 * Uses WP_Query rather than get_page_by_path() so every non-trash status
	 * participates and a draft team is not silently shadowed by an insert.
	 *
	 * @param string $slug Team slug.
	 * @return int Team ID, or 0 when not found.
	 */
	protected function find_id_by_slug( $slug ) {
		$slug = sanitize_title( $slug );

		if ( '' === $slug ) {
			return 0;
		}

		$query = new \WP_Query(
			array(
				'post_type'              => TeamCpt::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'name'                   => $slug,
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $query->posts ) ) {
			return 0;
		}

		return (int) $query->posts[0];
	}

	/**
	 * Whether a team exists for a slug in any non-trash status.
	 *
	 * Unlike find_one(), this includes drafts and pending posts, so a seeder
	 * does not resurrect (or duplicate) a team an operator parked in draft.
	 *
	 * @param string $slug Team slug.
	 * @return bool
	 */
	public function exists_by_slug( $slug ): bool {
		return $this->find_id_by_slug( $slug ) > 0;
	}

	/**
	 * Clear cache for teams.
	 *
	 * @param int $post_id Optional post ID to clear specific cache.
	 */
	public function clear_cache( $post_id = null ) {
		if ( $post_id ) {
			$post = get_post( $post_id );
			if ( $post && isset( $post->post_name ) ) {
				wp_cache_delete( 'team_' . $post->post_name, self::CACHE_GROUP );
			}
		}

		// Clear all teams cache.
		wp_cache_delete( 'all_teams_' . md5( wp_json_encode( array() ) ), self::CACHE_GROUP );
	}
}
