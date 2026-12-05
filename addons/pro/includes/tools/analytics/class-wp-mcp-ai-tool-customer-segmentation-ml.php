<?php
/**
 * Customer Segmentation ML Tool
 *
 * ML-based customer segmentation using clustering algorithms
 * to identify distinct customer groups.
 *
 * @package WP_MCP_AI_Pro
 * @since 1.1.0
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
 * Tool for ML-based customer segmentation.
 *
 * Supports:
 * - K-means clustering
 * - RFM-based segmentation
 * - Behavioral clustering
 * - Segment profiling
 * - Actionable insights
 *
 * @since 1.1.0
 */
class WP_MCP_AI_Tool_Customer_Segmentation_ML implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Diagnostics from the last clustering run.
	 *
	 * @var array<string,mixed>
	 */
	private $last_diagnostics = array();

	/**
	 * Check if this tool is available.
	 *
	 * @since 1.1.0
	 *
	 * @return bool True if analytics toolkit is enabled.
	 */
	public static function is_available() {
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return false;
		}

		$settings = get_option( 'wp_mcp_ai_settings', array() );
		return ! empty( $settings['enable_analytics_toolkit'] );
	}

	/**
	 * Get the reason why this tool is unavailable.
	 *
	 * @since 1.1.0
	 *
	 * @return string Reason message.
	 */
	public static function get_unavailable_reason() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		if ( empty( $settings['enable_analytics_toolkit'] ) ) {
			return __( 'Advanced Analytics toolkit is not enabled. Please enable it in plugin settings.', 'mcp-ai-wpoos-pro' );
		}

		return __( 'Customer segmentation ML tool is not available.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool slug.
	 *
	 * @since 1.1.0
	 *
	 * @return string Tool slug.
	 */
	public function get_slug() {
		return 'customer_segmentation_ml';
	}

	/**
	 * Get the tool name.
	 *
	 * @since 1.1.0
	 *
	 * @return string Tool name.
	 */
	public function get_name() {
		return __( 'ML Customer Segmentation', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @since 1.1.0
	 *
	 * @return string Tool description.
	 */
	public function get_description() {
		return __( 'ML-based customer segmentation using clustering algorithms. Identifies distinct customer groups based on RFM analysis, purchase behavior, and engagement patterns.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Clustering customers into distinct segments for profiling, targeting, and campaign planning.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Predicting which individual customers will leave; use churn_prediction instead.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'churn_prediction', 'cohort_analysis', 'attribution_modeling' ),
			'notes'           => __( 'Method defaults to rfm with 5 segments over 365 days; min_orders=2 keeps low-activity customers out.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Get the parameters schema.
	 *
	 * @since 1.1.0
	 *
	 * @return array Parameters schema.
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'num_segments'  => array(
					'type'        => 'integer',
					'description' => 'Number of customer segments to create',
					'minimum'     => 2,
					'maximum'     => 10,
					'default'     => 5,
				),
				'method'        => array(
					'type'        => 'string',
					'description' => 'Segmentation method: rfm, behavioral, hybrid',
					'enum'        => array( 'rfm', 'behavioral', 'hybrid' ),
					'default'     => 'rfm',
				),
				'min_orders'    => array(
					'type'        => 'integer',
					'description' => 'Minimum orders for customer inclusion',
					'minimum'     => 1,
					'maximum'     => 100,
					'default'     => 2,
				),
				'lookback_days' => array(
					'type'        => 'integer',
					'description' => 'Days of data to analyze',
					'minimum'     => 30,
					'maximum'     => 730,
					'default'     => 365,
				),
				'seed'          => array(
					'type'        => 'integer',
					'description' => 'Random seed for reproducible clustering (default 0)',
					'default'     => 0,
				),
			),
			'required'   => array(),
		);
	}

	/**
	 * Get the required capability.
	 *
	 * @since 1.1.0
	 *
	 * @return string Required capability.
	 */
	public function get_required_capability() {
		return 'manage_options';
	}

	/**
	 * Get capability flags.
	 *
	 * @since 1.1.0
	 *
	 * @return array Capability flags.
	 */
	public function get_capability_flags() {
		return array(
			'analytics'  => true,
			'predictive' => true,
			'customers'  => true,
		);
	}

	/**
	 * Execute the tool.
	 *
	 * @since 1.1.0
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error Segmentation results or error.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$num_segments  = isset( $arguments['num_segments'] ) ? absint( $arguments['num_segments'] ) : 5;
		$method        = ! empty( $arguments['method'] ) ? sanitize_text_field( $arguments['method'] ) : 'rfm';
		$min_orders    = isset( $arguments['min_orders'] ) ? absint( $arguments['min_orders'] ) : 2;
		$lookback_days = isset( $arguments['lookback_days'] ) ? absint( $arguments['lookback_days'] ) : 365;
		$seed          = isset( $arguments['seed'] ) ? absint( $arguments['seed'] ) : 0;

		if ( $num_segments < 2 || $num_segments > 10 ) {
			return new WP_Error( 'invalid_segments', __( 'Number of segments must be between 2 and 10.', 'mcp-ai-wpoos-pro' ) );
		}

		// Collect customer data.
		$customers = $this->collect_customer_data( $lookback_days, $min_orders );

		if ( empty( $customers ) ) {
			return new WP_Error( 'insufficient_data', __( 'Insufficient customer data for segmentation.', 'mcp-ai-wpoos-pro' ) );
		}

		// Calculate features based on method.
		$features = $this->calculate_features( $customers, $method );

		// Perform clustering.
		$segments = $this->perform_clustering( $features, $num_segments, $method, $seed );

		// Profile segments.
		$segment_profiles = $this->profile_segments( $segments, $customers );

		return array(
			'success'      => true,
			'segments'     => $segment_profiles,
			'summary'      => array(
				'total_customers' => count( $customers ),
				'num_segments'    => $num_segments,
				'method'          => $method,
				'lookback_days'   => $lookback_days,
				'algorithm'       => $this->last_diagnostics['algorithm'] ?? 'kmeans',
				'seed'            => $this->last_diagnostics['seed'] ?? $seed,
				'inertia'         => $this->last_diagnostics['inertia'] ?? null,
				'silhouette'      => $this->last_diagnostics['silhouette'] ?? null,
			),
			'generated_at' => current_time( 'mysql' ),
			'message'      => sprintf(
				/* translators: 1: segment count, 2: customer count */
				__( 'Created %1$d customer segments from %2$d customers.', 'mcp-ai-wpoos-pro' ),
				$num_segments,
				count( $customers )
			),
		);
	}

	/**
	 * Collect customer data for segmentation.
	 *
	 * @since 1.1.0
	 *
	 * @param int $lookback_days Number of days to look back.
	 * @param int $min_orders    Minimum number of orders required.
	 * @return array Customer data.
	 */
	private function collect_customer_data( $lookback_days, $min_orders ) {
		global $wpdb;

		$cutoff_date = gmdate( 'Y-m-d', strtotime( "-{$lookback_days} days" ) );

		$query = "
			SELECT 
				p.post_author as user_id,
				COUNT(DISTINCT p.ID) as order_count,
				MAX(p.post_date) as last_order_date,
				SUM(CAST(pm.meta_value AS DECIMAL(10,2))) as total_spent,
				AVG(CAST(pm.meta_value AS DECIMAL(10,2))) as avg_order_value,
				MIN(p.post_date) as first_order_date
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
			WHERE p.post_type = 'shop_order'
				AND p.post_status IN ('wc-completed', 'wc-processing')
				AND pm.meta_key = '_order_total'
				AND p.post_author > 0
				AND p.post_date >= %s
			GROUP BY user_id
			HAVING order_count >= %d
			ORDER BY total_spent DESC
		";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results( $wpdb->prepare( $query, $cutoff_date, $min_orders ), ARRAY_A );
	}

	/**
	 * Calculate features for clustering.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $customers Customer data.
	 * @param string $method    Segmentation method.
	 * @return array Features for each customer.
	 */
	private function calculate_features( $customers, $method ) {
		$features = array();

		foreach ( $customers as $customer ) {
			$recency   = ( time() - strtotime( $customer['last_order_date'] ) ) / DAY_IN_SECONDS;
			$frequency = intval( $customer['order_count'] );
			$monetary  = floatval( $customer['total_spent'] );

			if ( 'rfm' === $method ) {
				$features[ $customer['user_id'] ] = array( $recency, $frequency, $monetary );
			} elseif ( 'behavioral' === $method ) {
				$avg_days_between                 = ( strtotime( $customer['last_order_date'] ) - strtotime( $customer['first_order_date'] ) ) / DAY_IN_SECONDS / max( 1, $frequency - 1 );
				$features[ $customer['user_id'] ] = array( $recency, $frequency, $avg_days_between, $monetary );
			} else {
				$avg_order_value                  = floatval( $customer['avg_order_value'] );
				$features[ $customer['user_id'] ] = array( $recency, $frequency, $monetary, $avg_order_value );
			}
		}

		// Normalize features.
		return $this->normalize_features( $features );
	}

	/**
	 * Normalize features for clustering.
	 *
	 * @since 1.1.0
	 *
	 * @param array $features Feature vectors.
	 * @return array Normalized features.
	 */
	private function normalize_features( $features ) {
		if ( empty( $features ) ) {
			return array();
		}

		$num_features = count( reset( $features ) );
		$normalized   = array();

		for ( $i = 0; $i < $num_features; $i++ ) {
			$column = array_column( $features, $i );
			$min    = min( $column );
			$max    = max( $column );
			$range  = $max - $min;

			foreach ( $features as $user_id => $feature_vector ) {
				$normalized[ $user_id ][ $i ] = $range > 0 ? ( $feature_vector[ $i ] - $min ) / $range : 0;
			}
		}

		return $normalized;
	}

	/**
	 * Perform clustering, preferring the shared ML engine.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $features Feature vectors keyed by user ID.
	 * @param int    $k        Number of clusters.
	 * @param string $method   Segmentation method.
	 * @param int    $seed     Random seed.
	 * @return array Cluster assignments keyed by user ID.
	 */
	private function perform_clustering( $features, $k, $method = 'rfm', $seed = 0 ) {
		if ( empty( $features ) || $k < 2 ) {
			return array();
		}

		$this->last_diagnostics = array(
			'algorithm'  => 'kmeans',
			'seed'       => (int) $seed,
			'inertia'    => null,
			'silhouette' => null,
		);

		if ( class_exists( '\\Nvoos\\Core\\Infrastructure\\Ml\\Algorithm\\KMeans' )
			&& class_exists( '\\Nvoos\\Core\\Domain\\Ml\\Service\\ClusteringMetrics' ) ) {
			return $this->perform_engine_clustering( $features, $k, $method, $seed );
		}

		return $this->perform_legacy_clustering( $features, $k );
	}

	/**
	 * Engine-backed k-means with k-means++ seeding and validation diagnostics.
	 *
	 * @param array  $features Feature vectors keyed by user ID.
	 * @param int    $k        Number of clusters.
	 * @param string $method   Segmentation method.
	 * @param int    $seed     Random seed.
	 * @return array
	 */
	private function perform_engine_clustering( $features, $k, $method, $seed ) {
		$user_ids = array_keys( $features );
		$width    = count( reset( $features ) );
		$names    = $this->feature_names_for_method( $method, $width );
		$samples  = array();

		foreach ( $features as $vector ) {
			$row = array();
			foreach ( $names as $index => $name ) {
				$row[ $name ] = (float) ( $vector[ $index ] ?? 0.0 );
			}
			$samples[] = $row;
		}

		$samples = $this->normalize_named_features( $samples );
		$model   = new \Nvoos\Core\Infrastructure\Ml\Algorithm\KMeans(
			array(
				'k'         => (int) $k,
				'init'      => 'kmeans++',
				'n_init'    => 10,
				'max_iter'  => 300,
				'tolerance' => 1.0e-4,
				'seed'      => (int) $seed,
			)
		);
		$model->fit( $samples );
		$assignments = $model->predict( $samples );

		$result = array();
		foreach ( $user_ids as $index => $user_id ) {
			$result[ $user_id ] = $assignments[ $index ];
		}

		$this->last_diagnostics = array(
			'algorithm'  => 'kmeans++',
			'seed'       => (int) $seed,
			'inertia'    => round( $model->getInertia(), 6 ),
			'silhouette' => \Nvoos\Core\Domain\Ml\Service\ClusteringMetrics::silhouette( $samples, $assignments ),
		);

		return $result;
	}

	/**
	 * Feature names for a method and vector width.
	 *
	 * @param string $method Method.
	 * @param int    $width  Vector width.
	 * @return array
	 */
	private function feature_names_for_method( $method, $width ) {
		$names = match ( $method ) {
			'behavioral' => array( 'recency', 'frequency', 'avg_days_between', 'monetary' ),
			'hybrid'     => array( 'recency', 'frequency', 'monetary', 'avg_order_value' ),
			default      => array( 'recency', 'frequency', 'monetary' ),
		};

		$name_count = count( $names );
		for ( $index = $name_count; $index < $width; $index++ ) {
			$names[] = 'feature_' . $index;
		}

		return array_slice( $names, 0, $width );
	}

	/**
	 * Min-max normalise named feature samples.
	 *
	 * @param array $samples Samples.
	 * @return array
	 */
	private function normalize_named_features( $samples ) {
		if ( empty( $samples ) ) {
			return array();
		}

		$names  = array_keys( $samples[0] );
		$ranges = array();
		foreach ( $names as $name ) {
			$values = array();
			foreach ( $samples as $sample ) {
				$values[] = (float) $sample[ $name ];
			}
			$min             = min( $values );
			$max             = max( $values );
			$ranges[ $name ] = array( $min, $max - $min );
		}

		$normalized = array();
		foreach ( $samples as $sample ) {
			$row = array();
			foreach ( $names as $name ) {
				list( $min, $range ) = $ranges[ $name ];
				$row[ $name ]        = $range > 0.0 ? ( ( (float) $sample[ $name ] - $min ) / $range ) : 0.0;
			}
			$normalized[] = $row;
		}

		return $normalized;
	}

	/**
	 * Legacy K-means path used when the engine is unavailable (PHP < 8.2).
	 *
	 * @since 1.1.0
	 *
	 * @param array $features Feature vectors.
	 * @param int   $k        Number of clusters.
	 * @return array Cluster assignments.
	 */
	private function perform_legacy_clustering( $features, $k ) {
		if ( empty( $features ) || $k < 2 ) {
			return array();
		}

		$user_ids = array_keys( $features );
		$data     = array_values( $features );

		// Initialize centroids randomly.
		$centroid_indices = array_rand( $data, min( $k, count( $data ) ) );
		if ( ! is_array( $centroid_indices ) ) {
			$centroid_indices = array( $centroid_indices );
		}

		$centroids = array();
		foreach ( $centroid_indices as $idx ) {
			$centroids[] = $data[ $idx ];
		}

		$assignments    = array();
		$max_iterations = 100;

		// K-means algorithm.
		for ( $iter = 0; $iter < $max_iterations; $iter++ ) {
			$new_assignments = array();

			// Assign points to nearest centroid.
			foreach ( $data as $idx => $point ) {
				$min_distance    = PHP_FLOAT_MAX;
				$nearest_cluster = 0;

				foreach ( $centroids as $cluster_id => $centroid ) {
					$distance = $this->euclidean_distance( $point, $centroid );
					if ( $distance < $min_distance ) {
						$min_distance    = $distance;
						$nearest_cluster = $cluster_id;
					}
				}

				$new_assignments[ $user_ids[ $idx ] ] = $nearest_cluster;
			}

			// Check convergence.
			if ( $new_assignments === $assignments ) {
				break;
			}

			$assignments = $new_assignments;

			// Update centroids.
			for ( $cluster_id = 0; $cluster_id < $k; $cluster_id++ ) {
				$cluster_points = array();
				foreach ( $assignments as $user_id => $assigned_cluster ) {
					if ( $assigned_cluster === $cluster_id ) {
						$user_idx = array_search( $user_id, $user_ids, true );
						if ( false !== $user_idx ) {
							$cluster_points[] = $data[ $user_idx ];
						}
					}
				}

				if ( ! empty( $cluster_points ) ) {
					$centroids[ $cluster_id ] = $this->calculate_centroid( $cluster_points );
				}
			}
		}

		return $assignments;
	}

	/**
	 * Calculate Euclidean distance between two points.
	 *
	 * @since 1.1.0
	 *
	 * @param array $point1 First point.
	 * @param array $point2 Second point.
	 * @return float Distance.
	 */
	private function euclidean_distance( $point1, $point2 ) {
		$sum        = 0;
		$point_size = count( $point1 );
		for ( $i = 0; $i < $point_size; $i++ ) {
			$sum += pow( $point1[ $i ] - $point2[ $i ], 2 );
		}
		return sqrt( $sum );
	}

	/**
	 * Calculate centroid of a cluster.
	 *
	 * @since 1.1.0
	 *
	 * @param array $points Points in the cluster.
	 * @return array Centroid coordinates.
	 */
	private function calculate_centroid( $points ) {
		$num_features = count( $points[0] );
		$centroid     = array_fill( 0, $num_features, 0 );

		foreach ( $points as $point ) {
			for ( $i = 0; $i < $num_features; $i++ ) {
				$centroid[ $i ] += $point[ $i ];
			}
		}

		$count = count( $points );
		for ( $i = 0; $i < $num_features; $i++ ) {
			$centroid[ $i ] /= $count;
		}

		return $centroid;
	}

	/**
	 * Profile customer segments.
	 *
	 * @since 1.1.0
	 *
	 * @param array $segments  Segment assignments.
	 * @param array $customers Customer data.
	 * @return array Segment profiles.
	 */
	private function profile_segments( $segments, $customers ) {
		$customer_map = array();
		foreach ( $customers as $customer ) {
			$customer_map[ $customer['user_id'] ] = $customer;
		}

		$profiles      = array();
		$segment_stats = array();

		// Group by segment.
		foreach ( $segments as $user_id => $segment_id ) {
			if ( ! isset( $segment_stats[ $segment_id ] ) ) {
				$segment_stats[ $segment_id ] = array(
					'customers'    => array(),
					'total_spent'  => 0,
					'total_orders' => 0,
				);
			}

			$customer                                      = $customer_map[ $user_id ];
			$segment_stats[ $segment_id ]['customers'][]   = $user_id;
			$segment_stats[ $segment_id ]['total_spent']  += floatval( $customer['total_spent'] );
			$segment_stats[ $segment_id ]['total_orders'] += intval( $customer['order_count'] );
		}

		// Create profiles.
		foreach ( $segment_stats as $segment_id => $stats ) {
			$count      = count( $stats['customers'] );
			$avg_spent  = $count > 0 ? $stats['total_spent'] / $count : 0;
			$avg_orders = $count > 0 ? $stats['total_orders'] / $count : 0;

			$label = $this->generate_segment_label( $avg_spent, $avg_orders );

			$profiles[] = array(
				'segment_id'     => $segment_id,
				'label'          => $label,
				'customer_count' => $count,
				'avg_spent'      => round( $avg_spent, 2 ),
				'avg_orders'     => round( $avg_orders, 2 ),
				'total_value'    => round( $stats['total_spent'], 2 ),
				'percentage'     => round( ( $count / count( $customers ) ) * 100, 2 ),
			);
		}

		// Sort by value.
		usort( $profiles, fn( $a, $b ) => $b['total_value'] - $a['total_value'] );

		return $profiles;
	}

	/**
	 * Generate human-readable segment label.
	 *
	 * @since 1.1.0
	 *
	 * @param float $avg_spent  Average spend per customer.
	 * @param float $avg_orders Average orders per customer.
	 * @return string Segment label.
	 */
	private function generate_segment_label( $avg_spent, $avg_orders ) {
		if ( $avg_spent > 500 && $avg_orders > 5 ) {
			return 'VIP Champions';
		} elseif ( $avg_spent > 300 && $avg_orders > 3 ) {
			return 'Loyal Customers';
		} elseif ( $avg_spent > 200 ) {
			return 'Big Spenders';
		} elseif ( $avg_orders > 5 ) {
			return 'Frequent Buyers';
		} elseif ( $avg_orders < 3 ) {
			return 'New/Occasional';
		} else {
			return 'Regular Customers';
		}
	}
}
