<?php
/**
 * Robotics tool: issue a certificate.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-tool-base.php';

/**
 * Issues a deterministic completion certificate (HTML + Markdown, no PDF/send).
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Issue_Certificate extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_issue_certificate';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Issue Certificate', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Issue a completion certificate when every required lesson has been passed or waived. Returns escaped HTML and Markdown; never sends or creates a PDF.', 'mcp-ai-wpoos-pro' );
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
	public function get_capability_flags() {
		return array( 'pro', 'write', 'local-only', 'database-write', 'requires-capability', 'state-changing' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'trainee_id'       => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Trainee ID.', 'mcp-ai-wpoos-pro' ),
				),
				'track_id'         => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Track ID: every published lesson in the track must be passed/waived.', 'mcp-ai-wpoos-pro' ),
				),
				'competency_codes' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Competency codes: every lesson carrying these codes must be passed/waived.', 'mcp-ai-wpoos-pro' ),
				),
				'title'            => array(
					'type'        => 'string',
					'description' => __( 'Optional certificate title.', 'mcp-ai-wpoos-pro' ),
				),
				'issued_on'        => array(
					'type'        => 'string',
					'description' => __( 'Optional issue date (Y-m-d, default today UTC).', 'mcp-ai-wpoos-pro' ),
				),
				'dry_run'          => array(
					'type'        => 'boolean',
					'description' => __( 'Check eligibility and build the certificate without storing it.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'trainee_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$error = $this->guard();
		if ( $error ) {
			return $error;
		}

		$trainee = WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( isset( $arguments['trainee_id'] ) ? absint( $arguments['trainee_id'] ) : 0 );
		if ( null === $trainee ) {
			return new WP_Error(
				'robotics_trainee_not_found',
				__( 'The requested trainee was not found.', 'mcp-ai-wpoos-pro' )
			);
		}

		$consent = $this->require_trainee_consent( (int) $trainee['id'] );
		if ( is_wp_error( $consent ) ) {
			return $consent;
		}

		$track_id = isset( $arguments['track_id'] ) ? absint( $arguments['track_id'] ) : 0;
		$codes    = array();
		if ( isset( $arguments['competency_codes'] ) && is_array( $arguments['competency_codes'] ) ) {
			foreach ( $arguments['competency_codes'] as $code ) {
				$clean = sanitize_text_field( (string) $code );
				if ( '' !== $clean ) {
					$codes[] = $clean;
				}
			}
			$codes = array_values( array_unique( $codes ) );
		}

		if ( $track_id <= 0 && empty( $codes ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Provide track_id or competency_codes.', 'mcp-ai-wpoos-pro' )
			);
		}

		$program_id = (int) $trainee['program_id'];
		$lessons    = WP_MCP_AI_Robotics_Training_Curriculum_Service::list_lessons( $program_id, array( 'status' => 'published' ) );

		$required_lessons = array();
		$track_title      = '';

		if ( $track_id > 0 ) {
			$track_post = get_post( $track_id );
			if ( ! ( $track_post instanceof WP_Post ) || WP_MCP_AI_Robotics_Training_Track_CPT::POST_TYPE !== $track_post->post_type ) {
				return new WP_Error(
					'robotics_invalid_argument',
					__( 'The requested track was not found.', 'mcp-ai-wpoos-pro' ),
					array( 'track_id' => $track_id )
				);
			}
			$track_title = (string) $track_post->post_title;
			foreach ( $lessons as $lesson ) {
				if ( (int) $lesson['track_id'] === $track_id ) {
					$required_lessons[] = $lesson;
				}
			}
		} else {
			foreach ( $lessons as $lesson ) {
				if ( ! empty( array_intersect( $lesson['competencies'], $codes ) ) ) {
					$required_lessons[] = $lesson;
				}
			}
		}

		if ( empty( $required_lessons ) ) {
			return new WP_Error(
				'robotics_certificate_not_eligible',
				__( 'No published lessons match the certificate scope.', 'mcp-ai-wpoos-pro' ),
				array( 'missing_lesson_ids' => array() )
			);
		}

		// Check passed/waived coverage.
		$checkoffs = WP_MCP_AI_Robotics_Training_Progress_Service::list_checkoffs( (int) $trainee['id'], $program_id );
		$passed    = array();
		$earned    = array();
		foreach ( $checkoffs as $checkoff ) {
			if ( in_array( $checkoff['status'], array( 'passed', 'waived' ), true ) ) {
				$passed[ (int) $checkoff['lesson_id'] ] = true;
				$earned[ (string) $checkoff['status'] ] = true;
			}
		}

		$missing_lesson_ids = array();
		$cert_competencies  = array();
		foreach ( $required_lessons as $lesson ) {
			if ( ! isset( $passed[ (int) $lesson['id'] ] ) ) {
				$missing_lesson_ids[] = (int) $lesson['id'];
			}
			foreach ( $lesson['competencies'] as $competency ) {
				$cert_competencies[ $competency ] = true;
			}
		}

		if ( ! empty( $missing_lesson_ids ) ) {
			return new WP_Error(
				'robotics_certificate_not_eligible',
				__( 'The trainee has not passed every required lesson.', 'mcp-ai-wpoos-pro' ),
				array( 'missing_lesson_ids' => $missing_lesson_ids )
			);
		}

		$cert_competencies = array_keys( $cert_competencies );
		if ( empty( $cert_competencies ) && ! empty( $codes ) ) {
			$cert_competencies = $codes;
		}
		sort( $cert_competencies );

		$issued_on = gmdate( 'Y-m-d' );
		if ( isset( $arguments['issued_on'] ) && '' !== trim( (string) $arguments['issued_on'] ) ) {
			try {
				$issued_on = ( new DateTimeImmutable( trim( (string) $arguments['issued_on'] ) ) )->format( 'Y-m-d' );
			} catch ( Exception $e ) {
				return new WP_Error(
					'robotics_invalid_argument',
					__( 'The issued_on date could not be parsed.', 'mcp-ai-wpoos-pro' )
				);
			}
		}

		$title = isset( $arguments['title'] ) && '' !== trim( (string) $arguments['title'] )
			? sanitize_text_field( (string) $arguments['title'] )
			: ( '' !== $track_title
				? sprintf( 'Certificate of Completion — %s', $track_title )
				: sprintf( 'Certificate of Completion — %s', implode( ', ', $cert_competencies ) ) );

		$cert_id = 'rtc-' . substr( sha1( $trainee['id'] . '|' . $track_id . '|' . implode( ',', $cert_competencies ) ), 0, 12 );

		$certificates = get_post_meta( (int) $trainee['id'], '_rt_trainee_certificates', true );
		$certificates = is_array( $certificates ) ? $certificates : array();

		foreach ( $certificates as $existing ) {
			if ( is_array( $existing ) && isset( $existing['id'] ) && $existing['id'] === $cert_id ) {
				$existing['html']     = $this->render_html( $existing, (string) $trainee['display_name'] );
				$existing['markdown'] = $this->render_markdown( $existing, (string) $trainee['display_name'], (string) $trainee['handle'] );
				return array(
					'success'     => true,
					'certificate' => $existing,
					'existing'    => true,
				);
			}
		}

		$certificate = array(
			'id'           => $cert_id,
			'trainee_id'   => (int) $trainee['id'],
			'track_id'     => $track_id,
			'competencies' => $cert_competencies,
			'title'        => $title,
			'issued_on'    => $issued_on,
			'issued_by'    => get_current_user_id(),
			'issued_at'    => gmdate( 'c' ),
		);

		if ( ! empty( $arguments['dry_run'] ) ) {
			$certificate['html']     = $this->render_html( $certificate, (string) $trainee['display_name'] );
			$certificate['markdown'] = $this->render_markdown( $certificate, (string) $trainee['display_name'], (string) $trainee['handle'] );
			return array(
				'success'     => true,
				'certificate' => $certificate,
				'dry_run'     => true,
			);
		}

		$certificates[] = $certificate;
		update_post_meta( (int) $trainee['id'], '_rt_trainee_certificates', $certificates );

		$this->audit(
			'certificate_issued',
			array(
				'trainee_id' => (int) $trainee['id'],
				'track_id'   => $track_id,
				'cert_id'    => $cert_id,
			)
		);

		$certificate['html']     = $this->render_html( $certificate, (string) $trainee['display_name'] );
		$certificate['markdown'] = $this->render_markdown( $certificate, (string) $trainee['display_name'], (string) $trainee['handle'] );

		return array(
			'success'     => true,
			'certificate' => $certificate,
		);
	}

	/**
	 * Render escaped HTML for a certificate.
	 *
	 * @param array  $certificate  Certificate data.
	 * @param string $display_name Trainee display name.
	 * @return string
	 */
	private function render_html( array $certificate, $display_name ) {
		$html         = '<div class="robotics-certificate">';
		$html        .= '<h2>' . esc_html( isset( $certificate['title'] ) ? (string) $certificate['title'] : '' ) . '</h2>';
		$html        .= '<p>' . esc_html__( 'Awarded to', 'mcp-ai-wpoos-pro' ) . ' <strong>' . esc_html( $display_name ) . '</strong></p>';
		$html        .= '<p>' . esc_html__( 'Issued', 'mcp-ai-wpoos-pro' ) . ': ' . esc_html( isset( $certificate['issued_on'] ) ? (string) $certificate['issued_on'] : '' ) . '</p>';
		$competencies = isset( $certificate['competencies'] ) && is_array( $certificate['competencies'] ) ? $certificate['competencies'] : array();
		if ( ! empty( $competencies ) ) {
			$html .= '<p>' . esc_html__( 'Competencies', 'mcp-ai-wpoos-pro' ) . ': ' . esc_html( implode( ', ', $competencies ) ) . '</p>';
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Render Markdown for a certificate.
	 *
	 * @param array  $certificate  Certificate data.
	 * @param string $display_name Trainee display name.
	 * @param string $handle       Trainee handle.
	 * @return string
	 */
	private function render_markdown( array $certificate, $display_name, $handle ) {
		$lines        = array();
		$lines[]      = '# ' . ( isset( $certificate['title'] ) ? (string) $certificate['title'] : '' );
		$lines[]      = '';
		$lines[]      = sprintf( 'Awarded to **%1$s** (%2$s)', $display_name, $handle );
		$lines[]      = '';
		$lines[]      = sprintf( 'Issued: %s', isset( $certificate['issued_on'] ) ? (string) $certificate['issued_on'] : '' );
		$lines[]      = '';
		$competencies = isset( $certificate['competencies'] ) && is_array( $certificate['competencies'] ) ? $certificate['competencies'] : array();
		if ( ! empty( $competencies ) ) {
			$lines[] = 'Competencies: ' . implode( ', ', $competencies );
		}

		return implode( "\n", $lines ) . "\n";
	}
}
