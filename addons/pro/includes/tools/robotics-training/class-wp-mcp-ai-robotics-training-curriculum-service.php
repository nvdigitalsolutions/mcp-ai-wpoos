<?php
/**
 * Robotics Training — Curriculum Service.
 *
 * Validates and imports curriculum catalogs into the track and lesson CPTs
 * idempotently, lists lessons, resolves prerequisites and computes the
 * deterministic coverage matrix.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-settings.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-standards.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-program-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-track-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-lesson-cpt.php';

/**
 * Curriculum catalog validation, import and coverage.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Curriculum_Service {

	/**
	 * Load the bundled seed catalog.
	 *
	 * @return array|WP_Error
	 */
	public static function seed_catalog() {
		$path = __DIR__ . '/data/controls-foundations-2027.json';

		if ( ! is_readable( $path ) ) {
			return new WP_Error(
				'robotics_invalid_catalog',
				__( 'The bundled seed curriculum file is missing.', 'mcp-ai-wpoos-pro' )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local bundled file, not a remote URL.
		$raw = file_get_contents( $path );
		if ( false === $raw ) {
			return new WP_Error(
				'robotics_invalid_catalog',
				__( 'The bundled seed curriculum file could not be read.', 'mcp-ai-wpoos-pro' )
			);
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'robotics_invalid_catalog',
				__( 'The bundled seed curriculum file is not valid JSON.', 'mcp-ai-wpoos-pro' )
			);
		}

		return $decoded;
	}

	/**
	 * Validate a curriculum catalog.
	 *
	 * @param array $catalog Catalog payload.
	 * @return true|WP_Error
	 */
	public static function validate_catalog( $catalog ) {
		$prepared = self::prepare_catalog( $catalog );

		return is_wp_error( $prepared ) ? $prepared : true;
	}

	/**
	 * Validate and normalise a curriculum catalog.
	 *
	 * @param mixed $catalog Raw catalog payload.
	 * @return array|WP_Error
	 */
	public static function prepare_catalog( $catalog ) {
		if ( ! is_array( $catalog ) || empty( $catalog['tracks'] ) || ! is_array( $catalog['tracks'] ) ) {
			return new WP_Error(
				'robotics_invalid_catalog',
				__( 'The curriculum catalog must include a non-empty tracks array.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( empty( $catalog['version'] ) || ! is_string( $catalog['version'] ) ) {
			return new WP_Error(
				'robotics_invalid_catalog',
				__( 'The curriculum catalog must include a version string.', 'mcp-ai-wpoos-pro' )
			);
		}

		$track_slugs  = array();
		$lesson_slugs = array();
		$tracks       = array();

		foreach ( $catalog['tracks'] as $track_index => $track ) {
			if ( ! is_array( $track ) || empty( $track['slug'] ) || empty( $track['title'] ) ) {
				return new WP_Error(
					'robotics_invalid_catalog',
					__( 'Every track requires a slug and a title.', 'mcp-ai-wpoos-pro' )
				);
			}

			$track_slug = sanitize_title( (string) $track['slug'] );
			if ( '' === $track_slug || isset( $track_slugs[ $track_slug ] ) ) {
				return new WP_Error(
					'robotics_invalid_catalog',
					/* translators: %s: track slug */
					sprintf( __( 'Track slug "%s" is invalid or duplicated.', 'mcp-ai-wpoos-pro' ), (string) $track['slug'] )
				);
			}
			$track_slugs[ $track_slug ] = true;

			$audience = isset( $track['audience'] ) ? sanitize_key( (string) $track['audience'] ) : 'basic';
			if ( ! in_array( $audience, WP_MCP_AI_Robotics_Training_Standards::track_audience(), true ) ) {
				$audience = 'basic';
			}

			$track_prereqs = array();
			if ( isset( $track['prerequisites'] ) && is_array( $track['prerequisites'] ) ) {
				foreach ( $track['prerequisites'] as $prereq ) {
					$clean = sanitize_title( (string) $prereq );
					if ( '' !== $clean ) {
						$track_prereqs[] = $clean;
					}
				}
			}

			$lessons        = array();
			$raw_lessons    = isset( $track['lessons'] ) && is_array( $track['lessons'] ) ? $track['lessons'] : array();
			$lesson_counter = 0;

			foreach ( $raw_lessons as $lesson ) {
				if ( ! is_array( $lesson ) || empty( $lesson['slug'] ) || empty( $lesson['title'] ) ) {
					return new WP_Error(
						'robotics_invalid_catalog',
						__( 'Every lesson requires a slug and a title.', 'mcp-ai-wpoos-pro' )
					);
				}

				$lesson_slug = sanitize_title( (string) $lesson['slug'] );
				if ( '' === $lesson_slug || isset( $lesson_slugs[ $lesson_slug ] ) ) {
					return new WP_Error(
						'robotics_invalid_catalog',
						/* translators: %s: lesson slug */
						sprintf( __( 'Lesson slug "%s" is invalid or duplicated.', 'mcp-ai-wpoos-pro' ), (string) $lesson['slug'] )
					);
				}
				$lesson_slugs[ $lesson_slug ] = true;

				$delivery = isset( $lesson['delivery'] ) ? sanitize_key( (string) $lesson['delivery'] ) : 'live';
				if ( ! in_array( $delivery, WP_MCP_AI_Robotics_Training_Standards::lesson_delivery(), true ) ) {
					$delivery = 'live';
				}

				$status = isset( $lesson['status'] ) ? sanitize_key( (string) $lesson['status'] ) : 'published';
				if ( ! in_array( $status, WP_MCP_AI_Robotics_Training_Standards::lesson_status(), true ) ) {
					$status = 'published';
				}

				$objectives = self::sanitize_string_list( isset( $lesson['objectives'] ) ? $lesson['objectives'] : array(), 'sanitize_text_field' );
				$standards  = self::sanitize_string_list( isset( $lesson['standards'] ) ? $lesson['standards'] : array(), 'sanitize_text_field' );
				$compets    = self::sanitize_string_list( isset( $lesson['competencies'] ) ? $lesson['competencies'] : array(), 'sanitize_text_field' );

				$source_urls = array();
				if ( isset( $lesson['source_urls'] ) && is_array( $lesson['source_urls'] ) ) {
					foreach ( $lesson['source_urls'] as $url ) {
						$clean = esc_url_raw( (string) $url );
						if ( '' !== $clean ) {
							$source_urls[] = $clean;
						}
					}
				}

				$prereqs = array();
				if ( isset( $lesson['prerequisites'] ) && is_array( $lesson['prerequisites'] ) ) {
					foreach ( $lesson['prerequisites'] as $prereq ) {
						$clean = sanitize_title( (string) $prereq );
						if ( '' !== $clean ) {
							$prereqs[] = $clean;
						}
					}
				}

				$criteria = self::sanitize_criteria( isset( $lesson['checkoff_criteria'] ) ? $lesson['checkoff_criteria'] : array() );

				$lessons[] = array(
					'slug'              => $lesson_slug,
					'title'             => sanitize_text_field( (string) $lesson['title'] ),
					'order'             => isset( $lesson['order'] ) ? absint( $lesson['order'] ) : $lesson_counter,
					'status'            => $status,
					'delivery'          => $delivery,
					'duration_minutes'  => isset( $lesson['duration_minutes'] ) ? absint( $lesson['duration_minutes'] ) : 0,
					'objectives'        => $objectives,
					'prerequisites'     => $prereqs,
					'source_urls'       => $source_urls,
					'standards'         => $standards,
					'competencies'      => $compets,
					'sim_task'          => isset( $lesson['sim_task'] ) ? sanitize_textarea_field( (string) $lesson['sim_task'] ) : '',
					'repo_task'         => isset( $lesson['repo_task'] ) ? sanitize_textarea_field( (string) $lesson['repo_task'] ) : '',
					'checkoff_criteria' => $criteria,
					'okf_concept'       => isset( $lesson['okf_concept'] ) ? sanitize_text_field( (string) $lesson['okf_concept'] ) : '',
				);

				++$lesson_counter;
			}

			$tracks[] = array(
				'slug'              => $track_slug,
				'title'             => sanitize_text_field( (string) $track['title'] ),
				'description'       => isset( $track['description'] ) ? sanitize_textarea_field( (string) $track['description'] ) : '',
				'order'             => isset( $track['order'] ) ? absint( $track['order'] ) : (int) $track_index,
				'audience'          => $audience,
				'estimated_minutes' => isset( $track['estimated_minutes'] ) ? absint( $track['estimated_minutes'] ) : 0,
				'prerequisites'     => $track_prereqs,
				'lessons'           => $lessons,
			);
		}

		// Prerequisite references must exist within the catalog.
		foreach ( $tracks as $track ) {
			foreach ( $track['lessons'] as $lesson ) {
				foreach ( $lesson['prerequisites'] as $prereq ) {
					if ( ! isset( $lesson_slugs[ $prereq ] ) ) {
						return new WP_Error(
							'robotics_unknown_prerequisite',
							/* translators: 1: lesson slug, 2: prerequisite slug */
							sprintf( __( 'Lesson "%1$s" references unknown prerequisite "%2$s".', 'mcp-ai-wpoos-pro' ), $lesson['slug'], $prereq ),
							array(
								'lesson'       => $lesson['slug'],
								'prerequisite' => $prereq,
							)
						);
					}
				}
			}
		}

		$cycle = self::detect_cycle( $tracks );
		if ( null !== $cycle ) {
			return new WP_Error(
				'robotics_curriculum_cycle',
				__( 'The curriculum catalog contains a prerequisite cycle.', 'mcp-ai-wpoos-pro' ),
				array( 'cycle' => $cycle )
			);
		}

		$catalog['tracks'] = $tracks;

		return $catalog;
	}

	/**
	 * Detect a prerequisite cycle among lessons across all tracks.
	 *
	 * @param array $tracks Normalised tracks.
	 * @return array|null Cycle path (slugs) or null when acyclic.
	 */
	private static function detect_cycle( array $tracks ) {
		$graph = array();
		foreach ( $tracks as $track ) {
			foreach ( $track['lessons'] as $lesson ) {
				$graph[ $lesson['slug'] ] = $lesson['prerequisites'];
			}
		}

		$state = array(); // 0 or unset = unvisited, 1 = visiting, 2 = done.
		$stack = array();

		$visit = function ( $node ) use ( &$visit, &$state, &$stack, $graph ) {
			if ( isset( $state[ $node ] ) && 1 === $state[ $node ] ) {
				$position = array_search( $node, $stack, true );
				$cycle    = false === $position ? array( $node ) : array_slice( $stack, $position );
				$cycle[]  = $node;
				return $cycle;
			}
			if ( isset( $state[ $node ] ) && 2 === $state[ $node ] ) {
				return null;
			}

			$state[ $node ] = 1;
			$stack[]        = $node;

			$prereqs = isset( $graph[ $node ] ) ? $graph[ $node ] : array();
			foreach ( $prereqs as $prereq ) {
				if ( ! isset( $graph[ $prereq ] ) ) {
					continue;
				}
				$found = $visit( $prereq );
				if ( null !== $found ) {
					return $found;
				}
			}

			array_pop( $stack );
			$state[ $node ] = 2;

			return null;
		};

		foreach ( array_keys( $graph ) as $node ) {
			if ( isset( $state[ $node ] ) ) {
				continue;
			}
			$found = $visit( $node );
			if ( null !== $found ) {
				return $found;
			}
		}

		return null;
	}

	/**
	 * Sanitise a list of strings.
	 *
	 * @param mixed    $values    Candidate list.
	 * @param callable $sanitizer Sanitiser callback.
	 * @return string[]
	 */
	private static function sanitize_string_list( $values, $sanitizer ) {
		$out = array();
		if ( ! is_array( $values ) ) {
			return $out;
		}
		foreach ( $values as $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$clean = call_user_func( $sanitizer, (string) $value );
			if ( '' !== $clean ) {
				$out[] = $clean;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Normalise checkoff criteria.
	 *
	 * @param mixed $criteria Raw criteria list.
	 * @return array<int,array<string,mixed>>
	 */
	private static function sanitize_criteria( $criteria ) {
		$out = array();
		if ( ! is_array( $criteria ) ) {
			return $out;
		}

		$seen = array();
		foreach ( $criteria as $criterion ) {
			if ( ! is_array( $criterion ) || empty( $criterion['id'] ) ) {
				continue;
			}
			$id = sanitize_key( (string) $criterion['id'] );
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;

			$type = isset( $criterion['type'] ) ? sanitize_key( (string) $criterion['type'] ) : 'custom';
			if ( ! in_array( $type, WP_MCP_AI_Robotics_Training_Standards::criteria_types(), true ) ) {
				$type = 'custom';
			}

			$out[] = array(
				'id'       => $id,
				'label'    => isset( $criterion['label'] ) ? sanitize_text_field( (string) $criterion['label'] ) : $id,
				'type'     => $type,
				'required' => ! empty( $criterion['required'] ),
				'weight'   => isset( $criterion['weight'] ) ? (float) $criterion['weight'] : 1.0,
			);
		}

		return $out;
	}

	/**
	 * Import a catalog into a program's track and lesson records.
	 *
	 * Idempotent: records are matched on (program_id, slug). A second import
	 * of unchanged content reports `skipped` and creates no duplicates.
	 *
	 * @param int   $program_id Program post ID.
	 * @param array $catalog    Catalog payload.
	 * @param bool  $dry_run    Validate and report without writing.
	 * @return array|WP_Error
	 */
	public static function import( $program_id, $catalog, $dry_run = false ) {
		$program_id = absint( $program_id );
		if ( $program_id <= 0 || ! self::program_exists( $program_id ) ) {
			return new WP_Error(
				'robotics_program_not_found',
				__( 'The requested training program was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'program_id' => $program_id )
			);
		}

		$prepared = self::prepare_catalog( $catalog );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$result = array(
			'created'  => array(
				'tracks'  => 0,
				'lessons' => 0,
			),
			'updated'  => 0,
			'skipped'  => 0,
			'warnings' => array(),
			'dry_run'  => (bool) $dry_run,
		);

		// Existing maps.
		$existing_tracks  = self::existing_meta_map( WP_MCP_AI_Robotics_Training_Track_CPT::POST_TYPE, '_rt_track_program_id', $program_id, '_rt_track_slug' );
		$existing_lessons = self::existing_meta_map( WP_MCP_AI_Robotics_Training_Lesson_CPT::POST_TYPE, '_rt_lesson_program_id', $program_id, '_rt_lesson_slug' );

		// Slug => ID maps. New records get negative placeholders in dry-run so
		// comparisons stay deterministic without writing anything.
		$track_id_map = $existing_tracks;
		$lesson_ids   = $existing_lessons;
		$placeholder  = -1;

		// Pass 1: upsert tracks and create missing lessons so every lesson
		// slug resolves to an ID before prerequisites are written.
		$lesson_plan = array();
		foreach ( $prepared['tracks'] as $track ) {
			$track_key = $track['slug'];
			$track_id  = isset( $track_id_map[ $track_key ] ) ? (int) $track_id_map[ $track_key ] : 0;

			$desired_track = array(
				'_rt_track_program_id'        => $program_id,
				'_rt_track_slug'              => $track['slug'],
				'_rt_track_order'             => $track['order'],
				'_rt_track_audience'          => $track['audience'],
				'_rt_track_estimated_minutes' => $track['estimated_minutes'],
				'_rt_track_prerequisites'     => $track['prerequisites'],
			);

			if ( 0 === $track_id ) {
				if ( $dry_run ) {
					$track_id = $placeholder--;
				} else {
					$track_id = wp_insert_post(
						array(
							'post_type'    => WP_MCP_AI_Robotics_Training_Track_CPT::POST_TYPE,
							'post_title'   => $track['title'],
							'post_content' => $track['description'],
							'post_status'  => 'publish',
						)
					);
					if ( is_wp_error( $track_id ) || 0 === (int) $track_id ) {
						return new WP_Error(
							'robotics_invalid_catalog',
							__( 'Could not create a training track.', 'mcp-ai-wpoos-pro' )
						);
					}
					$track_id                   = (int) $track_id;
					$track_id_map[ $track_key ] = $track_id;
					self::write_meta( $track_id, $desired_track );
				}
				++$result['created']['tracks'];
			} else {
				$unchanged = self::meta_matches( $track_id, $desired_track )
					&& get_post_field( 'post_title', $track_id ) === $track['title'];

				if ( $unchanged ) {
					++$result['skipped'];
				} else {
					++$result['updated'];
					if ( ! $dry_run && $track_id > 0 ) {
						wp_update_post(
							array(
								'ID'           => $track_id,
								'post_title'   => $track['title'],
								'post_content' => $track['description'],
							)
						);
						self::write_meta( $track_id, $desired_track );
					}
				}
			}

			foreach ( $track['lessons'] as $lesson ) {
				$lesson_slug = $lesson['slug'];
				$lesson_id   = isset( $lesson_ids[ $lesson_slug ] ) ? (int) $lesson_ids[ $lesson_slug ] : 0;

				if ( 0 === $lesson_id ) {
					if ( $dry_run ) {
						$lesson_id = $placeholder--;
					} else {
						$lesson_id = wp_insert_post(
							array(
								'post_type'   => WP_MCP_AI_Robotics_Training_Lesson_CPT::POST_TYPE,
								'post_title'  => $lesson['title'],
								'post_status' => 'publish',
							)
						);
						if ( is_wp_error( $lesson_id ) || 0 === (int) $lesson_id ) {
							return new WP_Error(
								'robotics_invalid_catalog',
								__( 'Could not create a training lesson.', 'mcp-ai-wpoos-pro' )
							);
						}
						$lesson_id = (int) $lesson_id;
					}
					$lesson_ids[ $lesson_slug ] = $lesson_id;
					++$result['created']['lessons'];
				}

				$lesson_plan[] = array(
					'lesson'    => $lesson,
					'lesson_id' => $lesson_id,
					'track_id'  => $track_id,
					'created'   => $lesson_id < 0 || ( ! isset( $existing_lessons[ $lesson_slug ] ) ),
				);

				if ( empty( $lesson['objectives'] ) ) {
					$result['warnings'][] = sprintf(
						/* translators: %s: lesson slug */
						__( 'Lesson "%s" has no objectives.', 'mcp-ai-wpoos-pro' ),
						$lesson_slug
					);
				}
			}
		}

		// Pass 2: write lesson meta now that every prerequisite slug resolves
		// to an ID, and count updated/skipped existing records.
		foreach ( $lesson_plan as $plan ) {
			$lesson      = $plan['lesson'];
			$lesson_id   = $plan['lesson_id'];
			$lesson_slug = $lesson['slug'];

			$resolved_prereqs = array();
			foreach ( $lesson['prerequisites'] as $prereq_slug ) {
				if ( isset( $lesson_ids[ $prereq_slug ] ) ) {
					$resolved_prereqs[] = (int) $lesson_ids[ $prereq_slug ];
				}
			}

			$desired_lesson = array(
				'_rt_lesson_program_id'        => $program_id,
				'_rt_lesson_track_id'          => (int) $plan['track_id'],
				'_rt_lesson_slug'              => $lesson_slug,
				'_rt_lesson_order'             => $lesson['order'],
				'_rt_lesson_status'            => $lesson['status'],
				'_rt_lesson_delivery'          => $lesson['delivery'],
				'_rt_lesson_duration_minutes'  => $lesson['duration_minutes'],
				'_rt_lesson_objectives'        => $lesson['objectives'],
				'_rt_lesson_prerequisites'     => $resolved_prereqs,
				'_rt_lesson_source_urls'       => $lesson['source_urls'],
				'_rt_lesson_standards'         => $lesson['standards'],
				'_rt_lesson_competencies'      => $lesson['competencies'],
				'_rt_lesson_sim_task'          => $lesson['sim_task'],
				'_rt_lesson_repo_task'         => $lesson['repo_task'],
				'_rt_lesson_checkoff_criteria' => $lesson['checkoff_criteria'],
				'_rt_lesson_okf_concept'       => $lesson['okf_concept'],
			);

			if ( $plan['created'] ) {
				if ( ! $dry_run && $lesson_id > 0 ) {
					self::write_meta( $lesson_id, $desired_lesson );
				}
				continue;
			}

			$unchanged = self::meta_matches( $lesson_id, $desired_lesson )
				&& get_post_field( 'post_title', $lesson_id ) === $lesson['title'];

			if ( $unchanged ) {
				++$result['skipped'];
			} else {
				++$result['updated'];
				if ( ! $dry_run && $lesson_id > 0 ) {
					wp_update_post(
						array(
							'ID'         => $lesson_id,
							'post_title' => $lesson['title'],
						)
					);
					self::write_meta( $lesson_id, $desired_lesson );
				}
			}
		}

		return $result;
	}

	/**
	 * Quick program existence check.
	 *
	 * @param int $program_id Program post ID.
	 * @return bool
	 */
	public static function program_exists( $program_id ) {
		$post = get_post( absint( $program_id ) );

		return ( $post instanceof WP_Post ) && WP_MCP_AI_Robotics_Training_Program_CPT::POST_TYPE === $post->post_type;
	}

	/**
	 * Build a slug => post ID map for existing child records.
	 *
	 * @param string $post_type   Post type.
	 * @param string $program_key Program meta key.
	 * @param int    $program_id  Program ID.
	 * @param string $slug_key    Slug meta key.
	 * @return array<string,int>
	 */
	private static function existing_meta_map( $post_type, $program_key, $program_id, $slug_key ) {
		$ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded curriculum import lookup.
					array(
						'key'     => $program_key,
						'value'   => (int) $program_id,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$map = array();
		foreach ( $ids as $id ) {
			$slug = (string) get_post_meta( $id, $slug_key, true );
			if ( '' !== $slug && ! isset( $map[ $slug ] ) ) {
				$map[ $slug ] = (int) $id;
			}
		}

		return $map;
	}

	/**
	 * Compare stored meta against desired values.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $desired Desired meta key => value map.
	 * @return bool
	 */
	private static function meta_matches( $post_id, array $desired ) {
		foreach ( $desired as $key => $value ) {
			$current = get_post_meta( $post_id, $key, true );
			if ( ! self::values_equal( $current, $value ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Loose structural comparison tolerant of scalar string/int storage.
	 *
	 * @param mixed $a Stored value.
	 * @param mixed $b Desired value.
	 * @return bool
	 */
	private static function values_equal( $a, $b ) {
		return self::normalize_for_compare( $a ) === self::normalize_for_compare( $b );
	}

	/**
	 * Recursively normalise a value for structural comparison.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function normalize_for_compare( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ $key ] = self::normalize_for_compare( $item );
			}
			return $out;
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}
		if ( null === $value ) {
			return '';
		}
		if ( is_float( $value ) ) {
			return sprintf( '%.6F', $value );
		}

		return (string) $value;
	}

	/**
	 * Write meta values with slash handling.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $meta    Meta key => value map.
	 * @return void
	 */
	private static function write_meta( $post_id, array $meta ) {
		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, $key, $value );
		}
	}

	/**
	 * List lessons for a program.
	 *
	 * @param int   $program_id Program ID.
	 * @param array $filters    Optional track_id, status (published|draft|retired|any), limit.
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_lessons( $program_id, $filters = array() ) {
		$program_id = absint( $program_id );
		if ( $program_id <= 0 ) {
			return array();
		}

		$status  = isset( $filters['status'] ) ? sanitize_key( (string) $filters['status'] ) : 'published';
		$track   = isset( $filters['track_id'] ) ? absint( $filters['track_id'] ) : 0;
		$limit   = isset( $filters['limit'] ) ? absint( $filters['limit'] ) : 0;
		$allowed = array_merge( WP_MCP_AI_Robotics_Training_Standards::lesson_status(), array( 'any' ) );
		if ( ! in_array( $status, $allowed, true ) ) {
			$status = 'published';
		}

		$ids = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Robotics_Training_Lesson_CPT::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by program.
					array(
						'key'     => '_rt_lesson_program_id',
						'value'   => $program_id,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$lessons = array();
		foreach ( $ids as $id ) {
			$lesson = self::format_lesson( (int) $id );
			if ( null === $lesson ) {
				continue;
			}
			if ( 'any' !== $status && $lesson['status'] !== $status ) {
				continue;
			}
			if ( $track > 0 && (int) $lesson['track_id'] !== $track ) {
				continue;
			}
			$lessons[] = $lesson;
		}

		usort(
			$lessons,
			function ( $a, $b ) {
				if ( $a['order'] === $b['order'] ) {
					return $a['id'] <=> $b['id'];
				}
				return $a['order'] <=> $b['order'];
			}
		);

		if ( $limit > 0 ) {
			$lessons = array_slice( $lessons, 0, $limit );
		}

		return $lessons;
	}

	/**
	 * Get a lesson by post ID.
	 *
	 * @param int $lesson_id Lesson post ID.
	 * @return array|null
	 */
	public static function get_lesson( $lesson_id ) {
		$lesson_id = absint( $lesson_id );
		if ( $lesson_id <= 0 ) {
			return null;
		}

		$post = get_post( $lesson_id );
		if ( ! ( $post instanceof WP_Post ) || WP_MCP_AI_Robotics_Training_Lesson_CPT::POST_TYPE !== $post->post_type ) {
			return null;
		}

		return self::format_lesson( $lesson_id );
	}

	/**
	 * Find a lesson by slug within a program.
	 *
	 * @param int    $program_id Program ID.
	 * @param string $slug       Lesson slug.
	 * @return array|null
	 */
	public static function get_lesson_by_slug( $program_id, $slug ) {
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return null;
		}

		$ids = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Robotics_Training_Lesson_CPT::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded lookup.
					array(
						'key'     => '_rt_lesson_program_id',
						'value'   => absint( $program_id ),
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
					array(
						'key'   => '_rt_lesson_slug',
						'value' => $slug,
					),
				),
			)
		);

		if ( empty( $ids ) ) {
			return null;
		}

		return self::format_lesson( (int) $ids[0] );
	}

	/**
	 * Format a lesson post into the canonical array shape.
	 *
	 * @param int $lesson_id Lesson post ID.
	 * @return array<string,mixed>|null
	 */
	public static function format_lesson( $lesson_id ) {
		$lesson_id = absint( $lesson_id );
		$post      = get_post( $lesson_id );
		if ( ! ( $post instanceof WP_Post ) ) {
			return null;
		}

		$to_int_list = static function ( $value ) {
			if ( ! is_array( $value ) ) {
				return array();
			}
			return array_values( array_map( 'intval', $value ) );
		};

		return array(
			'id'                => $lesson_id,
			'program_id'        => absint( get_post_meta( $lesson_id, '_rt_lesson_program_id', true ) ),
			'track_id'          => absint( get_post_meta( $lesson_id, '_rt_lesson_track_id', true ) ),
			'slug'              => (string) get_post_meta( $lesson_id, '_rt_lesson_slug', true ),
			'title'             => (string) $post->post_title,
			'order'             => absint( get_post_meta( $lesson_id, '_rt_lesson_order', true ) ),
			'status'            => (string) get_post_meta( $lesson_id, '_rt_lesson_status', true ),
			'delivery'          => (string) get_post_meta( $lesson_id, '_rt_lesson_delivery', true ),
			'duration_minutes'  => absint( get_post_meta( $lesson_id, '_rt_lesson_duration_minutes', true ) ),
			'objectives'        => self::as_string_list( get_post_meta( $lesson_id, '_rt_lesson_objectives', true ) ),
			'prerequisites'     => $to_int_list( get_post_meta( $lesson_id, '_rt_lesson_prerequisites', true ) ),
			'source_urls'       => self::as_string_list( get_post_meta( $lesson_id, '_rt_lesson_source_urls', true ) ),
			'standards'         => self::as_string_list( get_post_meta( $lesson_id, '_rt_lesson_standards', true ) ),
			'competencies'      => self::as_string_list( get_post_meta( $lesson_id, '_rt_lesson_competencies', true ) ),
			'sim_task'          => (string) get_post_meta( $lesson_id, '_rt_lesson_sim_task', true ),
			'repo_task'         => (string) get_post_meta( $lesson_id, '_rt_lesson_repo_task', true ),
			'checkoff_criteria' => self::as_criteria( get_post_meta( $lesson_id, '_rt_lesson_checkoff_criteria', true ) ),
			'quiz_id'           => absint( get_post_meta( $lesson_id, '_rt_lesson_quiz_id', true ) ),
			'okf_concept'       => (string) get_post_meta( $lesson_id, '_rt_lesson_okf_concept', true ),
		);
	}

	/**
	 * Coerce a stored value into a string list.
	 *
	 * @param mixed $value Stored meta.
	 * @return string[]
	 */
	private static function as_string_list( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();
		foreach ( $value as $item ) {
			if ( is_scalar( $item ) ) {
				$out[] = (string) $item;
			}
		}

		return $out;
	}

	/**
	 * Coerce stored criteria into the canonical array shape.
	 *
	 * @param mixed $value Stored meta.
	 * @return array<int,array<string,mixed>>
	 */
	private static function as_criteria( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();
		foreach ( $value as $criterion ) {
			if ( ! is_array( $criterion ) || empty( $criterion['id'] ) ) {
				continue;
			}
			$out[] = array(
				'id'       => (string) $criterion['id'],
				'label'    => isset( $criterion['label'] ) ? (string) $criterion['label'] : (string) $criterion['id'],
				'type'     => isset( $criterion['type'] ) ? (string) $criterion['type'] : 'custom',
				'required' => ! empty( $criterion['required'] ),
				'weight'   => isset( $criterion['weight'] ) ? (float) $criterion['weight'] : 1.0,
			);
		}

		return $out;
	}

	/**
	 * Compute the curriculum coverage matrix and gaps.
	 *
	 * @param int $program_id Program ID.
	 * @return array<string,mixed>
	 */
	public static function coverage( $program_id ) {
		$lessons = self::list_lessons( $program_id, array( 'status' => 'any' ) );

		$competencies = array();
		$standards    = array();
		$matrix       = array();
		$gaps         = array(
			'no_competencies'  => array(),
			'no_standards'     => array(),
			'no_criteria'      => array(),
			'no_objectives'    => array(),
			'missing_criteria' => array(),
			'retired_lessons'  => array(),
		);

		foreach ( $lessons as $lesson ) {
			$slug      = $lesson['slug'];
			$lesson_id = $lesson['id'];

			if ( 'retired' === $lesson['status'] ) {
				$gaps['retired_lessons'][] = $slug;
			}

			$matrix[ $lesson_id ] = array(
				'slug'         => $slug,
				'title'        => $lesson['title'],
				'status'       => $lesson['status'],
				'competencies' => $lesson['competencies'],
				'standards'    => $lesson['standards'],
			);

			if ( empty( $lesson['competencies'] ) ) {
				$gaps['no_competencies'][] = $slug;
			} else {
				foreach ( $lesson['competencies'] as $code ) {
					if ( ! isset( $competencies[ $code ] ) ) {
						$competencies[ $code ] = array();
					}
					if ( ! in_array( $lesson_id, $competencies[ $code ], true ) ) {
						$competencies[ $code ][] = $lesson_id;
					}
				}
			}

			if ( empty( $lesson['standards'] ) ) {
				$gaps['no_standards'][] = $slug;
			} else {
				foreach ( $lesson['standards'] as $token ) {
					if ( ! isset( $standards[ $token ] ) ) {
						$standards[ $token ] = array();
					}
					if ( ! in_array( $lesson_id, $standards[ $token ], true ) ) {
						$standards[ $token ][] = $lesson_id;
					}
				}
			}

			if ( empty( $lesson['checkoff_criteria'] ) ) {
				$gaps['no_criteria'][] = $slug;
			} else {
				$present = array();
				foreach ( $lesson['checkoff_criteria'] as $criterion ) {
					$present[ $criterion['id'] ] = true;
				}
				if ( ! isset( $present['explain'] ) ) {
					$gaps['missing_criteria'][] = $slug;
				}
			}

			if ( empty( $lesson['objectives'] ) ) {
				$gaps['no_objectives'][] = $slug;
			}
		}

		ksort( $competencies );
		ksort( $standards );

		return array(
			'lessons_count' => count( $lessons ),
			'competencies'  => $competencies,
			'standards'     => $standards,
			'matrix'        => $matrix,
			'gaps'          => $gaps,
		);
	}

	/**
	 * Topologically order a program's lessons by prerequisites.
	 *
	 * @param int $program_id Program ID.
	 * @return int[]|WP_Error
	 */
	public static function topological_order( $program_id ) {
		$lessons = self::list_lessons( $program_id, array( 'status' => 'any' ) );
		if ( empty( $lessons ) ) {
			return array();
		}

		$by_id = array();
		$order = array();
		foreach ( $lessons as $lesson ) {
			$by_id[ $lesson['id'] ] = $lesson;
			$order[ $lesson['id'] ] = $lesson['order'];
		}

		$indegree = array();
		$adjacent = array();
		foreach ( $lessons as $lesson ) {
			$indegree[ $lesson['id'] ] = 0;
			$adjacent[ $lesson['id'] ] = array();
		}
		foreach ( $lessons as $lesson ) {
			foreach ( $lesson['prerequisites'] as $prereq ) {
				if ( isset( $by_id[ $prereq ] ) ) {
					$adjacent[ $prereq ][] = $lesson['id'];
					++$indegree[ $lesson['id'] ];
				}
			}
		}

		$queue = array();
		foreach ( $indegree as $id => $degree ) {
			if ( 0 === $degree ) {
				$queue[] = $id;
			}
		}
		usort(
			$queue,
			function ( $a, $b ) use ( $order ) {
				if ( $order[ $a ] === $order[ $b ] ) {
					return $a <=> $b;
				}
				return $order[ $a ] <=> $order[ $b ];
			}
		);

		$sorted = array();
		while ( ! empty( $queue ) ) {
			$current  = array_shift( $queue );
			$sorted[] = $current;
			foreach ( $adjacent[ $current ] as $next ) {
				--$indegree[ $next ];
				if ( 0 === $indegree[ $next ] ) {
					$queue[] = $next;
				}
			}
			usort(
				$queue,
				function ( $a, $b ) use ( $order ) {
					if ( $order[ $a ] === $order[ $b ] ) {
						return $a <=> $b;
					}
					return $order[ $a ] <=> $order[ $b ];
				}
			);
		}

		if ( count( $sorted ) !== count( $lessons ) ) {
			return new WP_Error(
				'robotics_curriculum_cycle',
				__( 'The stored curriculum contains a prerequisite cycle.', 'mcp-ai-wpoos-pro' )
			);
		}

		return $sorted;
	}
}
