<?php
/**
 * Deterministic CRM import gate.
 *
 * Classifies an inbound row as store, review or skip before a lead is
 * created. The decision is transparent: a fit status, a 0–100 score, a
 * confidence and stable codes. No model is called and no user-supplied
 * regular expression is compiled.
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

require_once __DIR__ . '/class-wp-mcp-ai-crm-business-profile.php';
require_once __DIR__ . '/class-wp-mcp-ai-crm-lineage.php';

/**
 * Import gate.
 *
 * @since 3.4.0
 */
class WP_MCP_AI_CRM_Import_Gate {

	/**
	 * Store the row as a lead.
	 *
	 * @var string
	 */
	const DISPOSITION_STORE = 'store';

	/**
	 * Store the row but flag it for review.
	 *
	 * @var string
	 */
	const DISPOSITION_REVIEW = 'review';

	/**
	 * Skip a non-buyer row.
	 *
	 * @var string
	 */
	const DISPOSITION_SKIP_NON_BUYER = 'skip_non_buyer';

	/**
	 * Skip an excluded row.
	 *
	 * @var string
	 */
	const DISPOSITION_SKIP_EXCLUDED = 'skip_excluded';

	/**
	 * Skip a duplicate row.
	 *
	 * @var string
	 */
	const DISPOSITION_SKIP_DUPLICATE = 'skip_duplicate';

	/**
	 * Skip a suppressed row.
	 *
	 * @var string
	 */
	const DISPOSITION_SKIP_SUPPRESSED = 'skip_suppressed';

	/**
	 * Fit status: fit.
	 *
	 * @var string
	 */
	const STATUS_FIT = 'fit';

	/**
	 * Fit status: marginal.
	 *
	 * @var string
	 */
	const STATUS_MARGINAL = 'marginal';

	/**
	 * Fit status: unfit.
	 *
	 * @var string
	 */
	const STATUS_UNFIT = 'unfit';

	/**
	 * Fit status: unknown.
	 *
	 * @var string
	 */
	const STATUS_UNKNOWN = 'unknown';

	/**
	 * Confidence: verified.
	 *
	 * @var string
	 */
	const CONFIDENCE_VERIFIED = 'verified';

	/**
	 * Confidence: inferred.
	 *
	 * @var string
	 */
	const CONFIDENCE_INFERRED = 'inferred';

	/**
	 * Confidence: unknown.
	 *
	 * @var string
	 */
	const CONFIDENCE_UNKNOWN = 'unknown';

	/**
	 * Last-run option.
	 *
	 * @var string
	 */
	const OPTION_LAST_RUN = 'wp_mcp_ai_crm_last_import_run';

	/**
	 * Run-history option.
	 *
	 * @var string
	 */
	const OPTION_HISTORY = 'wp_mcp_ai_crm_import_run_history';

	/**
	 * Maximum stored run summaries.
	 *
	 * @var int
	 */
	const HISTORY_LIMIT = 20;

	/**
	 * Decide what to do with one row.
	 *
	 * @param array $row     Row (email, phone, company, first_name, last_name, job_title, role, industry, location, website, company_size, recipient_type, source_url, source_row_id).
	 * @param array $context Context (`profile_slug`, `source`, `source_run_id`, `source_url`, `source_actor`, `source_dataset_id`, `source_row_id`).
	 * @return array {
	 *     @type string $disposition store|review|skip_non_buyer|skip_excluded|skip_duplicate|skip_suppressed.
	 *     @type string $fit_status  fit|marginal|unfit|unknown.
	 *     @type int    $fit_score   0–100.
	 *     @type string $fit_reason  Human-readable reason.
	 *     @type string $confidence  verified|inferred|unknown.
	 *     @type array  $codes       Stable codes.
	 *     @type int    $existing_id Existing lead ID when deduplicated.
	 * }
	 */
	public static function decide( array $row, array $context = array() ) {
		$row  = self::normalize_row( $row );
		$slug = isset( $context['profile_slug'] ) ? sanitize_key( $context['profile_slug'] ) : 'default';
		if ( '' === $slug ) {
			$slug = 'default';
		}

		$decision = array(
			'disposition' => self::DISPOSITION_REVIEW,
			'fit_status'  => self::STATUS_UNKNOWN,
			'fit_score'   => 0,
			'fit_reason'  => 'Insufficient data.',
			'confidence'  => self::CONFIDENCE_UNKNOWN,
			'codes'       => array(),
			'existing_id' => 0,
		);

		// 1. Dedupe first: never create a second copy of a known contact.
		$exclude_lead_id = isset( $context['exclude_lead_id'] ) ? absint( $context['exclude_lead_id'] ) : 0;
		$existing        = self::find_duplicate( $row['email'], $row['phone'], $exclude_lead_id );
		if ( $existing ) {
			$decision['existing_id'] = $existing;
			$decision['disposition'] = self::DISPOSITION_SKIP_DUPLICATE;
			$decision['codes'][]     = 'duplicate';
			$decision['fit_reason']  = 'Duplicate of an existing lead.';

			return $decision;
		}

		// 2. Suppression is a hard stop, even when the row fits.
		if ( self::is_suppressed( $row['email'], $row['phone'] ) ) {
			$decision['disposition'] = self::DISPOSITION_SKIP_SUPPRESSED;
			$decision['codes'][]     = 'suppressed';
			$decision['fit_reason']  = 'Recipient is on a suppression list.';

			return $decision;
		}

		// 3. Profile checks can be switched off by the caller, but dedupe and
		// suppression still apply above.
		$use_profile = ! isset( $context['use_profile'] ) || ! empty( $context['use_profile'] );
		if ( ! $use_profile ) {
			$decision['disposition'] = self::DISPOSITION_STORE;
			$decision['codes'][]     = 'profile_skipped';
			$decision['fit_reason']  = 'Profile gate disabled for this import.';

			return $decision;
		}

		if ( ! class_exists( 'WP_MCP_AI_CRM_Business_Profile' ) ) {
			$decision['disposition'] = self::DISPOSITION_STORE;
			$decision['codes'][]     = 'profile_unavailable';
			$decision['fit_reason']  = 'Business profile module is unavailable.';

			return $decision;
		}

		if ( ! WP_MCP_AI_CRM_Business_Profile::has( $slug ) ) {
			$decision['disposition'] = self::DISPOSITION_STORE;
			$decision['codes'][]     = 'profile_missing';
			$decision['fit_reason']  = 'No business profile is configured.';

			return $decision;
		}

		$profile = WP_MCP_AI_CRM_Business_Profile::get( $slug );

		// 4. Confirmed negative exclusions.
		$exclusions = self::evaluate_exclusions( $row, $profile );
		if ( ! empty( $exclusions ) ) {
			$decision['disposition'] = self::DISPOSITION_SKIP_EXCLUDED;
			$decision['fit_status']  = self::STATUS_UNFIT;
			$decision['fit_score']   = 0;
			$decision['confidence']  = self::CONFIDENCE_VERIFIED;
			$decision['codes']       = $exclusions;
			$decision['fit_reason']  = 'Excluded: ' . implode( ', ', $exclusions );

			return $decision;
		}

		// 5. Transparent dimension score.
		$score                  = self::score_dimensions( $row, $profile );
		$decision['fit_score']  = $score['score'];
		$decision['codes']      = $score['codes'];
		$decision['confidence'] = self::confidence( $row, $score['evaluated'] );
		$decision['fit_status'] = self::status( $score['score'], $decision['confidence'] );
		$decision['fit_reason'] = self::reason( $score['codes'], $decision['fit_status'] );

		// 6. Non-buyer signals. Two signals skip; one reviews.
		$signals = self::non_buyer_signals( $row );
		if ( count( $signals ) >= 2 ) {
			$decision['disposition'] = self::DISPOSITION_SKIP_NON_BUYER;
			$decision['codes']       = array_values( array_unique( array_merge( $decision['codes'], $signals ) ) );
			$decision['fit_reason']  = 'Not a buyer: ' . implode( ', ', $signals );

			return $decision;
		}

		if ( 1 === count( $signals ) ) {
			$decision['disposition'] = self::DISPOSITION_REVIEW;
			$decision['codes']       = array_values( array_unique( array_merge( $decision['codes'], $signals ) ) );
			$decision['fit_reason']  = 'Needs review: ' . $signals[0];

			return $decision;
		}

		// 7. Default disposition.
		$decision['disposition'] = ( self::STATUS_UNKNOWN === $decision['fit_status'] )
			? self::DISPOSITION_REVIEW
			: self::DISPOSITION_STORE;

		return $decision;
	}

	/**
	 * Label an already-created lead. Never skips.
	 *
	 * @param int   $lead_id Lead ID.
	 * @param array $row     Row.
	 * @param array $context Context.
	 * @return array|WP_Error
	 */
	public static function label_existing_lead( $lead_id, array $row, array $context = array() ) {
		$lead_id = absint( $lead_id );
		if ( ! $lead_id ) {
			return new WP_Error( 'wp_mcp_ai_invalid_lead', __( 'Invalid lead ID.', 'mcp-ai-wpoos-pro' ) );
		}

		$row                        = self::normalize_row( $row );
		$context['exclude_lead_id'] = $lead_id;
		$decision                   = self::decide( $row, $context );

		self::write_fit_meta( $lead_id, $row, $decision, $context );

		return $decision;
	}

	/**
	 * Normalise the row shape.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	public static function normalize_row( array $row ) {
		$company = '';
		foreach ( array( 'company', 'company_name', 'organisation', 'organization' ) as $key ) {
			if ( ! empty( $row[ $key ] ) ) {
				$company = (string) $row[ $key ];
				break;
			}
		}

		$location = '';
		foreach ( array( 'location', 'city', 'country' ) as $key ) {
			if ( ! empty( $row[ $key ] ) ) {
				$location = (string) $row[ $key ];
				break;
			}
		}

		$website = '';
		foreach ( array( 'website', 'domain', 'url' ) as $key ) {
			if ( ! empty( $row[ $key ] ) ) {
				$website = (string) $row[ $key ];
				break;
			}
		}

		$size = 0;
		foreach ( array( 'company_size', 'employees', 'employee_count' ) as $key ) {
			if ( isset( $row[ $key ] ) && is_numeric( $row[ $key ] ) ) {
				$size = absint( $row[ $key ] );
				break;
			}
		}

		return array(
			'email'          => isset( $row['email'] ) ? sanitize_email( (string) $row['email'] ) : '',
			'phone'          => isset( $row['phone'] ) ? sanitize_text_field( (string) $row['phone'] ) : '',
			'first_name'     => isset( $row['first_name'] ) ? sanitize_text_field( (string) $row['first_name'] ) : '',
			'last_name'      => isset( $row['last_name'] ) ? sanitize_text_field( (string) $row['last_name'] ) : '',
			'company'        => sanitize_text_field( $company ),
			'job_title'      => isset( $row['job_title'] ) ? sanitize_text_field( (string) $row['job_title'] ) : '',
			'role'           => isset( $row['role'] ) ? sanitize_text_field( (string) $row['role'] ) : '',
			'industry'       => isset( $row['industry'] ) ? sanitize_text_field( (string) $row['industry'] ) : '',
			'location'       => sanitize_text_field( $location ),
			'website'        => esc_url_raw( $website ),
			'company_size'   => $size,
			'recipient_type' => isset( $row['recipient_type'] ) ? sanitize_key( (string) $row['recipient_type'] ) : '',
			'source_url'     => isset( $row['source_url'] ) ? esc_url_raw( (string) $row['source_url'] ) : '',
			'source_row_id'  => isset( $row['source_row_id'] ) ? sanitize_text_field( (string) $row['source_row_id'] ) : '',
			'notes'          => isset( $row['notes'] ) ? sanitize_textarea_field( (string) $row['notes'] ) : '',
		);
	}

	/**
	 * Confirmed exclusions.
	 *
	 * @param array $row     Row.
	 * @param array $profile Profile.
	 * @return array Codes.
	 */
	private static function evaluate_exclusions( array $row, array $profile ) {
		$codes = array();
		$text  = $row['company'] . ' ' . $row['job_title'] . ' ' . $row['role'] . ' ' . $row['industry'];

		if ( self::match_terms( $text, (array) $profile['competitors'] ) ) {
			$codes[] = 'competitor';
		}

		if ( self::match_terms( $text, (array) $profile['exclude_keywords'] ) ) {
			$codes[] = 'excluded_keyword';
		}

		if ( ! empty( $profile['exclude_agencies'] ) && self::match_terms( $text, self::agency_terms() ) ) {
			$codes[] = 'excluded_agency';
		}

		if ( ! empty( $profile['exclude_tech_companies'] ) && self::match_terms( $text, self::tech_terms() ) ) {
			$codes[] = 'excluded_tech_company';
		}

		if ( ! empty( $profile['exclude_recruiters'] ) && self::match_terms( $text, self::recruiter_terms() ) ) {
			$codes[] = 'excluded_recruiter';
		}

		if ( ! empty( $profile['exclude_junior_roles'] ) && self::match_terms( $row['job_title'] . ' ' . $row['role'], self::junior_terms() ) ) {
			$codes[] = 'excluded_junior_role';
		}

		return array_values( array_unique( $codes ) );
	}

	/**
	 * Transparent dimension score.
	 *
	 * @param array $row     Row.
	 * @param array $profile Profile.
	 * @return array{score:int,codes:array,evaluated:int}
	 */
	private static function score_dimensions( array $row, array $profile ) {
		$score     = 0;
		$codes     = array();
		$evaluated = 0;

		if ( '' !== $row['industry'] ) {
			++$evaluated;
			if ( self::match_terms( $row['industry'], (array) $profile['target_industries'] ) ) {
				$score  += 30;
				$codes[] = 'industry_match';
			}
		}

		if ( '' !== $row['location'] ) {
			++$evaluated;
			if ( self::match_terms( $row['location'], (array) $profile['target_locations'] ) ) {
				$score  += 20;
				$codes[] = 'location_match';
			}
		}

		$role_text = trim( $row['role'] . ' ' . $row['job_title'] );
		if ( '' !== $role_text ) {
			++$evaluated;
			if ( self::match_terms( $role_text, (array) $profile['target_roles'] ) ) {
				$score  += 20;
				$codes[] = 'role_match';
			}
		}

		$min = absint( $profile['company_size_min'] );
		$max = absint( $profile['company_size_max'] );
		if ( $row['company_size'] > 0 && ( $min > 0 || $max > 0 ) ) {
			++$evaluated;
			$above_min = ( $min <= 0 || $row['company_size'] >= $min );
			$below_max = ( $max <= 0 || $row['company_size'] <= $max );
			if ( $above_min && $below_max ) {
				$score  += 15;
				$codes[] = 'size_match';
			}
		}

		if ( '' !== $row['website'] && false !== wp_parse_url( $row['website'], PHP_URL_HOST ) ) {
			++$evaluated;
			$score  += 10;
			$codes[] = 'website_present';
		}

		if ( '' !== $row['email'] && is_email( $row['email'] ) && ! self::is_generic_email( $row['email'] ) ) {
			++$evaluated;
			$score  += 5;
			$codes[] = 'email_present';
		}

		return array(
			'score'     => max( 0, min( 100, $score ) ),
			'codes'     => array_values( array_unique( $codes ) ),
			'evaluated' => $evaluated,
		);
	}

	/**
	 * Confidence from evaluated dimensions and contactability.
	 *
	 * @param array $row       Row.
	 * @param int   $evaluated Evaluated dimensions.
	 * @return string
	 */
	private static function confidence( array $row, $evaluated ) {
		$has_contact = ( '' !== $row['email'] && is_email( $row['email'] ) && ! self::is_generic_email( $row['email'] ) );

		if ( $evaluated >= 3 && $has_contact ) {
			return self::CONFIDENCE_VERIFIED;
		}

		if ( $evaluated >= 2 ) {
			return self::CONFIDENCE_INFERRED;
		}

		return self::CONFIDENCE_UNKNOWN;
	}

	/**
	 * Status thresholds. A low score without a confirmed negative is unknown,
	 * not unfit.
	 *
	 * @param int    $score      Score.
	 * @param string $confidence Confidence.
	 * @return string
	 */
	private static function status( $score, $confidence ) {
		if ( self::CONFIDENCE_UNKNOWN === $confidence ) {
			return self::STATUS_UNKNOWN;
		}

		if ( $score >= 70 ) {
			return self::STATUS_FIT;
		}

		if ( $score >= 40 ) {
			return self::STATUS_MARGINAL;
		}

		return self::STATUS_UNKNOWN;
	}

	/**
	 * Human-readable reason from codes.
	 *
	 * @param array  $codes  Codes.
	 * @param string $status Status.
	 * @return string
	 */
	private static function reason( array $codes, $status ) {
		$labels = array(
			'industry_match'  => 'industry match',
			'location_match'  => 'location match',
			'role_match'      => 'role match',
			'size_match'      => 'company size match',
			'website_present' => 'website present',
			'email_present'   => 'contactable email',
		);

		$parts = array();
		foreach ( $codes as $code ) {
			if ( isset( $labels[ $code ] ) ) {
				$parts[] = $labels[ $code ];
			}
		}

		$prefix = ucfirst( $status ) . ': ';
		$text   = ! empty( $parts ) ? implode( ', ', $parts ) : 'insufficient data';

		return mb_substr( $prefix . $text, 0, 240 );
	}

	/**
	 * Non-buyer signals. Two skip, one reviews.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function non_buyer_signals( array $row ) {
		$signals = array();
		$email   = strtolower( $row['email'] );
		$domain  = '';
		$local   = '';

		if ( '' !== $email && false !== strpos( $email, '@' ) ) {
			$parts  = explode( '@', $email, 2 );
			$local  = $parts[0];
			$domain = $parts[1];
		}

		if ( '' !== $domain && in_array( $domain, self::job_board_domains(), true ) ) {
			$signals[] = 'job_board_domain';
		}

		if ( '' !== $local && in_array( $local, array( 'careers', 'jobs', 'recruitment', 'noreply', 'no-reply', 'postmaster', 'abuse' ), true ) ) {
			$signals[] = 'role_inbox';
		}

		if ( '' === $row['company'] && '' !== $domain && in_array( $domain, self::free_mail_domains(), true ) ) {
			$signals[] = 'free_mail_no_company';
		}

		if ( in_array( $row['recipient_type'], array( 'student', 'job_seeker' ), true ) ) {
			$signals[] = 'recipient_type_' . $row['recipient_type'];
		}

		if ( '' === $row['email'] && '' === $row['phone'] ) {
			$signals[] = 'not_contactable';
		}

		return array_values( array_unique( $signals ) );
	}

	/**
	 * Find an existing lead or contact by email/phone.
	 *
	 * @param string $email Email.
	 * @param string $phone Phone.
	 * @param int    $exclude_lead_id Lead ID to exclude from the duplicate check.
	 * @return int
	 */
	private static function find_duplicate( $email, $phone, $exclude_lead_id = 0 ) {
		$meta_query = array( 'relation' => 'OR' );

		if ( '' !== $email ) {
			$meta_query[] = array(
				'key'   => 'email',
				'value' => $email,
			);
		}

		if ( '' !== $phone ) {
			$meta_query[] = array(
				'key'   => 'phone',
				'value' => $phone,
			);
		}

		if ( count( $meta_query ) < 2 ) {
			return 0;
		}

		$query_args = array(
			'post_type'      => array( 'mcp_ai_lead', 'mcp_crm_contacts' ),
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Duplicate lookup by email/phone.
			'no_found_rows'  => true,
		);

		if ( $exclude_lead_id > 0 ) {
			$query_args['post__not_in'] = array( $exclude_lead_id );
		}

		$query = new WP_Query( $query_args );

		return $query->have_posts() ? absint( $query->posts[0] ) : 0;
	}

	/**
	 * Whether the row is suppressed.
	 *
	 * @param string $email Email.
	 * @param string $phone Phone.
	 * @return bool
	 */
	private static function is_suppressed( $email, $phone ) {
		if ( class_exists( 'WP_MCP_AI_CRM_Suppression' ) ) {
			if ( '' !== $email && 'suppressed' === WP_MCP_AI_CRM_Suppression::status( $email, 'email' ) ) {
				return true;
			}
			if ( '' !== $phone && 'suppressed' === WP_MCP_AI_CRM_Suppression::status( $phone, 'sms' ) ) {
				return true;
			}
			return false;
		}

		if ( class_exists( 'WP_MCP_AI_CRM_Engine' ) ) {
			if ( '' !== $email && WP_MCP_AI_CRM_Engine::check_dnc( $email, 'email' ) ) {
				return true;
			}
			if ( '' !== $phone && WP_MCP_AI_CRM_Engine::check_dnc( $phone, 'sms' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Write fit and lineage meta for a lead.
	 *
	 * @param int   $lead_id  Lead ID.
	 * @param array $row      Row.
	 * @param array $decision Decision.
	 * @param array $context  Context.
	 * @return void
	 */
	public static function write_fit_meta( $lead_id, array $row, array $decision, array $context = array() ) {
		$lead_id = absint( $lead_id );
		if ( ! $lead_id ) {
			return;
		}

		$slug = isset( $context['profile_slug'] ) ? sanitize_key( $context['profile_slug'] ) : 'default';
		if ( '' === $slug ) {
			$slug = 'default';
		}

		$meta = array(
			WP_MCP_AI_CRM_Lineage::META_PROFILE_SLUG       => $slug,
			WP_MCP_AI_CRM_Lineage::META_FIT_STATUS         => $decision['fit_status'],
			WP_MCP_AI_CRM_Lineage::META_FIT_SCORE          => (int) $decision['fit_score'],
			WP_MCP_AI_CRM_Lineage::META_FIT_REASON         => mb_substr( (string) $decision['fit_reason'], 0, 240 ),
			WP_MCP_AI_CRM_Lineage::META_FIT_CONFIDENCE     => $decision['confidence'],
			WP_MCP_AI_CRM_Lineage::META_FIT_AT             => gmdate( 'c' ),
			WP_MCP_AI_CRM_Lineage::META_IMPORT_DISPOSITION => $decision['disposition'],
		);

		foreach ( $meta as $key => $value ) {
			update_post_meta( $lead_id, $key, $value );
		}

		if ( ! empty( $decision['existing_id'] ) ) {
			update_post_meta( $lead_id, WP_MCP_AI_CRM_Lineage::META_DUPLICATE_OF, absint( $decision['existing_id'] ) );
		}

		$lineage = WP_MCP_AI_CRM_Lineage::build( $row, $context );
		WP_MCP_AI_CRM_Lineage::write( $lead_id, $lineage, false );
	}

	/**
	 * Build a run report.
	 *
	 * @param array $decisions Decisions (each may carry `row`).
	 * @param array $context   Context.
	 * @return array
	 */
	public static function build_report( array $decisions, array $context = array() ) {
		$counts = array();
		$codes  = array();
		$rows   = array();

		foreach ( $decisions as $decision ) {
			$disposition            = isset( $decision['disposition'] ) ? $decision['disposition'] : self::DISPOSITION_REVIEW;
			$counts[ $disposition ] = isset( $counts[ $disposition ] ) ? $counts[ $disposition ] + 1 : 1;
			$decision_codes         = isset( $decision['codes'] ) ? (array) $decision['codes'] : array();
			foreach ( $decision_codes as $code ) {
				$codes[ $code ] = isset( $codes[ $code ] ) ? $codes[ $code ] + 1 : 1;
			}

			if ( count( $rows ) < 500 ) {
				$rows[] = array(
					'row'         => isset( $decision['row'] ) ? absint( $decision['row'] ) : 0,
					'disposition' => $disposition,
					'codes'       => array_values( $decision_codes ),
				);
			}
		}

		arsort( $codes );

		$source = isset( $context['source'] ) ? sanitize_key( $context['source'] ) : 'import';
		$run_id = isset( $context['source_run_id'] ) ? sanitize_text_field( (string) $context['source_run_id'] ) : '';
		if ( '' === $run_id ) {
			$run_id = $source . '-' . gmdate( 'Ymd\THis\Z' ) . '-' . wp_generate_password( 6, false, false );
		}

		return array(
			'run_id'      => $run_id,
			'source'      => $source,
			'profile'     => isset( $context['profile_slug'] ) ? sanitize_key( $context['profile_slug'] ) : 'default',
			'actor'       => isset( $context['source_actor'] ) ? absint( $context['source_actor'] ) : get_current_user_id(),
			'started_at'  => isset( $context['started_at'] ) ? sanitize_text_field( (string) $context['started_at'] ) : gmdate( 'c' ),
			'finished_at' => gmdate( 'c' ),
			'counts'      => $counts,
			'top_codes'   => array_slice( $codes, 0, 10, true ),
			'rows'        => $rows,
		);
	}

	/**
	 * Store the last run and append to the rolling history.
	 *
	 * @param array $report Report.
	 * @return void
	 */
	public static function record_run( array $report ) {
		update_option( self::OPTION_LAST_RUN, $report, false );

		$history = get_option( self::OPTION_HISTORY, array() );
		if ( ! is_array( $history ) ) {
			$history = array();
		}

		array_unshift( $history, $report );
		$history = array_slice( $history, 0, self::HISTORY_LIMIT );

		update_option( self::OPTION_HISTORY, $history, false );
	}

	/**
	 * Last run report.
	 *
	 * @return array
	 */
	public static function get_last_run() {
		$report = get_option( self::OPTION_LAST_RUN, array() );

		return is_array( $report ) ? $report : array();
	}

	/**
	 * Run history.
	 *
	 * @return array
	 */
	public static function get_history() {
		$history = get_option( self::OPTION_HISTORY, array() );

		return is_array( $history ) ? $history : array();
	}

	/**
	 * Whether a term appears in the text on a word boundary.
	 *
	 * @param string $text  Text.
	 * @param array  $terms Terms.
	 * @return bool
	 */
	private static function match_terms( $text, array $terms ) {
		$text = self::normalize_text( $text );
		if ( '' === $text ) {
			return false;
		}

		foreach ( $terms as $term ) {
			$term = self::normalize_text( (string) $term );
			if ( '' === $term ) {
				continue;
			}

			$pattern = '/(?<![\p{L}\p{N}])' . preg_quote( $term, '/' ) . '(?![\p{L}\p{N}])/iu';
			if ( preg_match( $pattern, $text ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Lowercase and collapse whitespace.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function normalize_text( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = mb_strtolower( $text );
		$text = preg_replace( '/\s+/u', ' ', $text );

		return trim( (string) $text );
	}

	/**
	 * Generic/role inbox check.
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	private static function is_generic_email( $email ) {
		$email = strtolower( (string) $email );
		if ( false === strpos( $email, '@' ) ) {
			return false;
		}

		$local = explode( '@', $email, 2 )[0];

		return in_array(
			$local,
			array( 'info', 'sales', 'hello', 'contact', 'support', 'admin', 'office', 'team', 'enquiries', 'enquiry', 'help', 'billing', 'accounts', 'marketing' ),
			true
		);
	}

	/**
	 * Agency terms.
	 *
	 * @return array
	 */
	private static function agency_terms() {
		return array( 'agency', 'agencies', 'advertising agency', 'marketing agency', 'creative agency', 'digital agency', 'pr agency', 'public relations', 'consultancy', 'consulting firm' );
	}

	/**
	 * Technology-company terms.
	 *
	 * @return array
	 */
	private static function tech_terms() {
		return array( 'software company', 'saas', 'technology company', 'tech company', 'it services', 'platform company', 'app development' );
	}

	/**
	 * Recruiter terms.
	 *
	 * @return array
	 */
	private static function recruiter_terms() {
		return array( 'recruiter', 'recruitment', 'staffing', 'headhunter', 'talent acquisition', 'employment agency' );
	}

	/**
	 * Junior-role terms.
	 *
	 * @return array
	 */
	private static function junior_terms() {
		return array( 'junior', 'intern', 'internship', 'student', 'graduate', 'entry level', 'assistant' );
	}

	/**
	 * Job-board domains.
	 *
	 * @return array
	 */
	private static function job_board_domains() {
		return array( 'indeed.com', 'glassdoor.com', 'monster.com', 'ziprecruiter.com', 'careerbuilder.com', 'simplyhired.com' );
	}

	/**
	 * Free-mail domains.
	 *
	 * @return array
	 */
	private static function free_mail_domains() {
		return array( 'gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'aol.com', 'icloud.com', 'protonmail.com', 'proton.me', 'mail.com', 'gmx.com', 'yandex.com' );
	}
}
