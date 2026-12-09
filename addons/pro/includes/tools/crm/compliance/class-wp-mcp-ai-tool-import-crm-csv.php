<?php
/**
 * Import CRM CSV — bulk lead import with field mapping, dedupe, and dry-run.
 *
 * @package   WP_MCP_AI_Pro
 * @since     2.3.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-crm-import-gate.php';

/**
 * Bulk imports leads from CSV data with field mapping and deduplication.
 *
 * @since 2.3.0
 */
class WP_MCP_AI_Tool_Import_CRM_Csv implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * {@inheritdoc}
	 */
	public static function is_available() {
		$s = get_option( 'wp_mcp_ai_settings', array() );
		return ! empty( $s['enable_crm_toolkit'] );
	}

	/**
	 * {@inheritdoc}
	 */
	public static function get_unavailable_reason() {
		return __( 'CRM Toolkit required.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'import_crm_csv';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Import CRM CSV', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Bulk import leads from CSV data with field mapping, a business-profile gate, deduplication by email/phone, and dry-run preview.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Bulk-creating leads from CSV text with field mapping, profile-based fit/exclusion decisions, deduplication, and a dry-run preview.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Importing from external CRM platforms or Gmail; use import_crm_blueprint or import_gmail_to_crm.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'import_crm_blueprint', 'import_gmail_to_crm', 'detect_duplicates', 'get_business_profile' ),
			'notes'           => __( 'dry_run defaults to true; caps at 500 rows; dedupe_by supports email or phone; skipped rows are reported but not created; apply_profile_gate defaults on when a business profile exists.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'csv_data'           => array(
					'type'        => 'string',
					'description' => __( 'CSV content as a string (first row = headers).', 'mcp-ai-wpoos-pro' ),
				),
				'field_map'          => array(
					'type'        => 'object',
					'description' => __( 'Mapping of CSV column → lead meta key. Default: auto-detect from headers.', 'mcp-ai-wpoos-pro' ),
				),
				'source'             => array(
					'type'        => 'string',
					'default'     => 'import_csv',
					'description' => __( 'Lead source label.', 'mcp-ai-wpoos-pro' ),
				),
				'dry_run'            => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Preview without creating leads.', 'mcp-ai-wpoos-pro' ),
				),
				'dedupe_by'          => array(
					'type'    => 'string',
					'enum'    => array( 'email', 'phone' ),
					'default' => 'email',
				),
				'apply_profile_gate' => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Apply the business-profile import gate. Dedupe and suppression still run when off.', 'mcp-ai-wpoos-pro' ),
				),
				'profile_slug'       => array(
					'type'        => 'string',
					'default'     => 'default',
					'description' => __( 'Business profile slug.', 'mcp-ai-wpoos-pro' ),
				),
				'source_run_id'      => array(
					'type'        => 'string',
					'description' => __( 'Optional caller-supplied run ID for lineage.', 'mcp-ai-wpoos-pro' ),
				),
				'source_url'         => array(
					'type'        => 'string',
					'description' => __( 'Optional source URL for lineage. It is stored, never fetched.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'   => array( 'csv_data' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * {@inheritdoc}
	 */
	public function requires_base_pro() {
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'database-write', 'requires-capability' );
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		if ( ! self::is_available() ) {
			return new WP_Error( 'unavailable', self::get_unavailable_reason() );
		}

		$uid = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $uid || ! user_can( $uid, 'edit_posts' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		$csv_data  = (string) $arguments['csv_data'];
		$dry_run   = ! empty( $arguments['dry_run'] );
		$source    = sanitize_key( $arguments['source'] ?? 'import_csv' );
		$dedupe_by = sanitize_key( $arguments['dedupe_by'] ?? 'email' );

		if ( '' === $source ) {
			$source = 'import_csv';
		}

		$profile_slug = sanitize_key( $arguments['profile_slug'] ?? 'default' );
		if ( '' === $profile_slug ) {
			$profile_slug = 'default';
		}

		$has_profile = class_exists( 'WP_MCP_AI_CRM_Business_Profile' ) && WP_MCP_AI_CRM_Business_Profile::has( $profile_slug );
		$apply_gate  = array_key_exists( 'apply_profile_gate', $arguments )
			? (bool) $arguments['apply_profile_gate']
			: $has_profile;

		$source_run_id = isset( $arguments['source_run_id'] ) ? sanitize_text_field( (string) $arguments['source_run_id'] ) : '';
		if ( '' === $source_run_id ) {
			$source_run_id = $source . '-' . gmdate( 'Ymd\THis\Z' ) . '-' . wp_generate_password( 6, false, false );
		}

		$source_url = isset( $arguments['source_url'] ) ? esc_url_raw( (string) $arguments['source_url'] ) : '';

		$gate_context = array(
			'source'        => $source,
			'source_url'    => $source_url,
			'source_actor'  => $uid,
			'source_run_id' => $source_run_id,
			'profile_slug'  => $profile_slug,
			'use_profile'   => $apply_gate,
			'started_at'    => gmdate( 'c' ),
		);

		// Parse CSV.
		$lines = explode( "\n", trim( $csv_data ) );
		if ( count( $lines ) < 2 ) {
			return new WP_Error( 'invalid_csv', __( 'CSV must contain at least a header row and one data row.', 'mcp-ai-wpoos-pro' ) );
		}

		$headers      = str_getcsv( array_shift( $lines ) );
		$created      = 0;
		$would_create = 0;
		$skipped      = 0;
		$reviews      = 0;
		$preview      = array();
		$decisions    = array();

		$known_fields = array( 'first_name', 'last_name', 'email', 'phone', 'company', 'company_name', 'job_title', 'role', 'industry', 'location', 'website', 'company_size', 'recipient_type', 'notes' );

		// Auto-map headers.
		$map = array();
		foreach ( $headers as $header ) {
			$hl             = strtolower( str_replace( ' ', '_', trim( $header ) ) );
			$map[ $header ] = $hl;
		}

		// Override with explicit map if provided.
		if ( ! empty( $arguments['field_map'] ) && is_array( $arguments['field_map'] ) ) {
			foreach ( $arguments['field_map'] as $key => $value ) {
				$map[ sanitize_text_field( (string) $key ) ] = sanitize_key( (string) $value );
			}
		}

		$max_rows = min( 500, count( $lines ) );

		for ( $i = 0; $i < $max_rows; $i++ ) {
			$cols = str_getcsv( $lines[ $i ] );
			$row  = array();
			foreach ( $headers as $j => $header ) {
				$key         = isset( $map[ $header ] ) ? $map[ $header ] : sanitize_key( $header );
				$row[ $key ] = isset( $cols[ $j ] ) ? trim( (string) $cols[ $j ] ) : '';
			}

			$email = sanitize_email( $row['email'] ?? '' );

			$canonical = array(
				'email'          => $email,
				'phone'          => $row['phone'] ?? '',
				'first_name'     => $row['first_name'] ?? '',
				'last_name'      => $row['last_name'] ?? '',
				'company'        => $row['company'] ?? ( $row['company_name'] ?? '' ),
				'job_title'      => $row['job_title'] ?? '',
				'role'           => $row['role'] ?? '',
				'industry'       => $row['industry'] ?? '',
				'location'       => $row['location'] ?? '',
				'website'        => $row['website'] ?? '',
				'company_size'   => $row['company_size'] ?? 0,
				'recipient_type' => $row['recipient_type'] ?? '',
				'source_url'     => '' !== $source_url ? $source_url : ( $row['source_url'] ?? '' ),
				'source_row_id'  => (string) ( $i + 1 ),
				'notes'          => $row['notes'] ?? '',
			);

			$decision        = WP_MCP_AI_CRM_Import_Gate::decide( $canonical, $gate_context );
			$decision['row'] = $i + 1;
			$decisions[]     = $decision;

			if ( in_array(
				$decision['disposition'],
				array(
					WP_MCP_AI_CRM_Import_Gate::DISPOSITION_SKIP_DUPLICATE,
					WP_MCP_AI_CRM_Import_Gate::DISPOSITION_SKIP_EXCLUDED,
					WP_MCP_AI_CRM_Import_Gate::DISPOSITION_SKIP_NON_BUYER,
					WP_MCP_AI_CRM_Import_Gate::DISPOSITION_SKIP_SUPPRESSED,
				),
				true
			) ) {
				$preview[] = array(
					'row'        => $i + 1,
					'email'      => $email,
					'status'     => $decision['disposition'],
					'fit_status' => $decision['fit_status'],
					'fit_score'  => $decision['fit_score'],
					'codes'      => $decision['codes'],
					'reason'     => $decision['fit_reason'],
				);
				++$skipped;
				continue;
			}

			if ( WP_MCP_AI_CRM_Import_Gate::DISPOSITION_REVIEW === $decision['disposition'] ) {
				++$reviews;
			}

			if ( $dry_run ) {
				$preview[] = array(
					'row'        => $i + 1,
					'email'      => $email,
					'status'     => 'would_create',
					'fit_status' => $decision['fit_status'],
					'fit_score'  => $decision['fit_score'],
					'codes'      => $decision['codes'],
				);
				++$would_create;
				continue;
			}

			$raw_title = trim( ( $row['first_name'] ?? '' ) . ' ' . ( $row['last_name'] ?? '' ) );
			$title     = $raw_title ? $raw_title : __( 'Imported Lead', 'mcp-ai-wpoos-pro' );
			$lead_id   = wp_insert_post(
				array(
					'post_type'   => 'mcp_ai_lead',
					'post_title'  => $title,
					'post_status' => 'publish',
				),
				true
			);

			if ( is_wp_error( $lead_id ) ) {
				$preview[] = array(
					'row'    => $i + 1,
					'status' => 'error',
					'error'  => $lead_id->get_error_message(),
				);
				continue;
			}

			foreach ( $row as $key => $value ) {
				if ( ! in_array( $key, $known_fields, true ) || '' === $value ) {
					continue;
				}

				if ( 'email' === $key ) {
					update_post_meta( $lead_id, $key, sanitize_email( $value ) );
				} elseif ( 'company_size' === $key ) {
					update_post_meta( $lead_id, $key, absint( $value ) );
				} else {
					update_post_meta( $lead_id, $key, sanitize_text_field( $value ) );
				}
			}

			update_post_meta( $lead_id, 'source', $source );
			update_post_meta( $lead_id, 'lead_status', 'new' );
			update_post_meta( $lead_id, 'lifecycle_stage', 'lead' );

			WP_MCP_AI_CRM_Import_Gate::write_fit_meta( $lead_id, $canonical, $decision, $gate_context );

			$preview[] = array(
				'row'        => $i + 1,
				'email'      => $email,
				'status'     => 'created',
				'lead_id'    => $lead_id,
				'fit_status' => $decision['fit_status'],
				'fit_score'  => $decision['fit_score'],
				'codes'      => $decision['codes'],
			);
			++$created;
		}

		$report               = WP_MCP_AI_CRM_Import_Gate::build_report( $decisions, $gate_context );
		$report['dry_run']    = $dry_run;
		$report['total_rows'] = $max_rows;

		if ( ! $dry_run ) {
			WP_MCP_AI_CRM_Import_Gate::record_run( $report );
		}

		$public_decisions = array();
		foreach ( array_slice( $decisions, 0, 500 ) as $decision ) {
			$public_decisions[] = array(
				'row'         => absint( $decision['row'] ),
				'disposition' => $decision['disposition'],
				'fit_status'  => $decision['fit_status'],
				'fit_score'   => (int) $decision['fit_score'],
				'confidence'  => $decision['confidence'],
				'codes'       => array_values( (array) $decision['codes'] ),
			);
		}

		return array(
			'success'      => true,
			'dry_run'      => $dry_run,
			'total_rows'   => $max_rows,
			'created'      => $created,
			'would_create' => $would_create,
			'reviews'      => $reviews,
			'skipped'      => $skipped,
			'preview'      => $preview,
			'decisions'    => $public_decisions,
			'report'       => $report,
			'message'      => $dry_run
				? sprintf(
					/* translators: 1: rows that would be created, 2: rows for review, 3: skipped count */
					__( 'Dry-run: %1$d rows would be imported, %2$d flagged for review, %3$d skipped.', 'mcp-ai-wpoos-pro' ),
					$would_create,
					$reviews,
					$skipped
				)
				: sprintf(
					/* translators: 1: created count, 2: review count, 3: skipped count */
					__( 'Import complete: %1$d created, %2$d flagged for review, %3$d skipped.', 'mcp-ai-wpoos-pro' ),
					$created,
					$reviews,
					$skipped
				),
		);
	}
}
