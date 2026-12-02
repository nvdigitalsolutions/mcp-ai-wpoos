<?php
/**
 * CRM deal training-data provider.
 *
 * Builds a supervised win/loss dataset from closed CRM deals joined to their
 * source lead. The canonical link key differs by creation path, so the provider
 * resolves `_lead_id`, `lead_id`, and `_deal_lead_id` in that order; the same
 * applies to amount, stage, probability, and close-date keys.
 *
 * Only aggregate numeric features are returned; no name, email, phone, or free
 * text is read or exposed.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.1.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Domain\Contract\TrainingDataProviderInterface;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;

/**
 * CRM deal provider.
 */
class WP_MCP_AI_ML_CRM_Provider implements TrainingDataProviderInterface {

	/**
	 * Maximum rows returned per call.
	 */
	const MAX_ROWS = 5000;

	/**
	 * Stages that represent a won outcome.
	 */
	const WON_STAGES = array( 'closed_won', 'won' );

	/**
	 * Stages that represent a lost outcome.
	 */
	const LOST_STAGES = array( 'closed_lost', 'lost' );

	/**
	 * Feature specification.
	 *
	 * @return FeatureSpec
	 */
	public function getFeatureSpec(): FeatureSpec {
		$features = array(
			'deal_amount',
			'win_probability',
			'deal_age_days',
			'days_to_close',
			'lead_score',
			'lead_engagement',
		);

		return new FeatureSpec(
			$features,
			array_fill_keys( $features, 'numeric' ),
			array(),
			null,
			null,
			'is_won'
		);
	}

	/**
	 * Load closed-deal rows.
	 *
	 * @param int         $limit Row limit.
	 * @param string|null $since Optional ISO date lower bound.
	 * @return list<array<string,mixed>>
	 */
	public function getRows( int $limit = 10000, ?string $since = null ): array {
		$args = array(
			'post_type'      => 'mcp_ai_deal',
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, min( self::MAX_ROWS, $limit ) ),
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);

		if ( null !== $since && '' !== $since ) {
			$args['date_query'] = array(
				array(
					'after'     => sanitize_text_field( $since ),
					'inclusive' => true,
					'column'    => 'post_date_gmt',
				),
			);
		}

		/**
		 * Filter the CRM deal query used for ML training.
		 *
		 * @param array<string,mixed> $args Query arguments.
		 */
		$args  = apply_filters( 'wp_mcp_ai_ml_crm_deal_query', $args );
		$deals = get_posts( $args );
		$now   = time();
		$rows  = array();

		foreach ( $deals as $deal ) {
			if ( ! $deal instanceof WP_Post ) {
				continue;
			}

			$stage = sanitize_key( (string) $this->first_meta( $deal->ID, array( '_deal_stage', 'deal_stage', 'pipeline_stage' ) ) );
			$won   = in_array( $stage, self::WON_STAGES, true );
			$lost  = in_array( $stage, self::LOST_STAGES, true );

			// Open deals have no outcome yet and must not enter supervised data.
			if ( ! $won && ! $lost ) {
				continue;
			}

			$lead_id = absint( $this->first_meta( $deal->ID, array( '_lead_id', 'lead_id', '_deal_lead_id' ) ) );

			$amount      = (float) $this->first_meta( $deal->ID, array( '_deal_amount', 'deal_amount', 'amount' ) );
			$probability = (float) $this->first_meta( $deal->ID, array( '_deal_probability', 'deal_probability', 'win_probability' ) );
			$close_raw   = (string) $this->first_meta( $deal->ID, array( '_deal_close_date', 'expected_close_date' ) );

			$created    = strtotime( (string) $deal->post_date_gmt );
			$close_date = '' !== $close_raw ? strtotime( $close_raw ) : false;

			$days_to_close = 0.0;
			if ( false !== $created && false !== $close_date && $close_date >= $created ) {
				$days_to_close = round( ( $close_date - $created ) / DAY_IN_SECONDS, 2 );
			}

			$age_days = false !== $created ? round( ( $now - $created ) / DAY_IN_SECONDS, 2 ) : 0.0;

			$lead_score      = 0.0;
			$lead_engagement = 0.0;
			if ( $lead_id > 0 ) {
				$lead_score      = (float) get_post_meta( $lead_id, 'lead_score', true );
				$lead_engagement = (float) get_post_meta( $lead_id, '_engagement_score', true );
			}

			$rows[] = array(
				'deal_amount'     => max( 0.0, $amount ),
				'win_probability' => max( 0.0, min( 100.0, $probability ) ),
				'deal_age_days'   => max( 0.0, $age_days ),
				'days_to_close'   => max( 0.0, $days_to_close ),
				'lead_score'      => max( 0.0, min( 100.0, $lead_score ) ),
				'lead_engagement' => max( 0.0, min( 100.0, $lead_engagement ) ),
				'is_won'          => $won ? 1 : 0,
			);
		}

		return $rows;
	}

	/**
	 * Read the first populated meta key from a fallback list.
	 *
	 * @param int      $post_id Post id.
	 * @param string[] $keys    Candidate meta keys.
	 * @return mixed Meta value, or an empty string.
	 */
	private function first_meta( $post_id, array $keys ) {
		foreach ( $keys as $key ) {
			$value = get_post_meta( $post_id, $key, true );

			if ( '' !== $value && null !== $value && false !== $value ) {
				return $value;
			}
		}

		return '';
	}
}
