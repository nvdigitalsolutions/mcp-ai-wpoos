<?php
/**
 * Robotics Training Pro Toolkit — Vocabulary Standards.
 *
 * Single source of truth for every enumerated value used by the toolkit's
 * tool schemas, validation and storage. All getters return plain, string
 * value lists so JSON Schema enums are always built from `array_values()`.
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

/**
 * Enumerated vocabularies for the Robotics Training toolkit.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Standards {

	/**
	 * Program lifecycle statuses.
	 *
	 * @var string[]
	 */
	const PROGRAM_STATUS = array( 'draft', 'active', 'archived' );

	/**
	 * Lesson lifecycle statuses.
	 *
	 * @var string[]
	 */
	const LESSON_STATUS = array( 'draft', 'published', 'retired' );

	/**
	 * Lesson delivery modes.
	 *
	 * @var string[]
	 */
	const LESSON_DELIVERY = array( 'live', 'async', 'both' );

	/**
	 * Track audience levels.
	 *
	 * @var string[]
	 */
	const TRACK_AUDIENCE = array( 'basic', 'intermediate', 'advanced' );

	/**
	 * Trainee roles.
	 *
	 * @var string[]
	 */
	const TRAINEE_ROLE = array( 'student', 'mentor' );

	/**
	 * Trainee statuses.
	 *
	 * @var string[]
	 */
	const TRAINEE_STATUS = array( 'active', 'inactive', 'graduated' );

	/**
	 * Accepted guardian consent methods.
	 *
	 * @var string[]
	 */
	const CONSENT_METHODS = array( 'written', 'electronic', 'in_person' );

	/**
	 * Checkoff state-machine statuses.
	 *
	 * @var string[]
	 */
	const CHECKOFF_STATUS = array( 'assigned', 'in_progress', 'submitted', 'passed', 'returned', 'waived' );

	/**
	 * Attendance statuses.
	 *
	 * @var string[]
	 */
	const ATTENDANCE_STATUS = array( 'present', 'late', 'absent', 'excused' );

	/**
	 * Session statuses.
	 *
	 * @var string[]
	 */
	const SESSION_STATUS = array( 'scheduled', 'completed', 'cancelled' );

	/**
	 * Session delivery modes.
	 *
	 * @var string[]
	 */
	const SESSION_MODE = array( 'online', 'in_person', 'hybrid' );

	/**
	 * Code review outcomes.
	 *
	 * @var string[]
	 */
	const REVIEW_OUTCOME = array( 'approved', 'changes_requested', 'commented' );

	/**
	 * Code review checklist items.
	 *
	 * @var string[]
	 */
	const REVIEW_CHECKLIST_ITEMS = array( 'naming', 'formatting', 'docs', 'units', 'constants', 'tests', 'safety', 'attribution', 'custom' );

	/**
	 * Evidence item types.
	 *
	 * @var string[]
	 */
	const EVIDENCE_TYPES = array( 'pr', 'commit', 'sim_log', 'run', 'video', 'doc', 'url' );

	/**
	 * Accepted run export formats.
	 *
	 * @var string[]
	 */
	const RUN_FORMATS = array( 'advantagescope_csv', 'advantagescope_json', 'sysid_report', 'generic_json' );

	/**
	 * Checkoff rubric criterion types.
	 *
	 * @var string[]
	 */
	const CRITERIA_TYPES = array( 'explain', 'sim_task', 'repo_task', 'quiz', 'custom' );

	/**
	 * Model providers offered for the pit assistant.
	 *
	 * @var string[]
	 */
	const PIT_MODEL_PROVIDERS = array( 'ollama', 'lm_studio', 'nvoos' );

	/**
	 * Program statuses.
	 *
	 * @return string[]
	 */
	public static function program_status() {
		return array_values( self::PROGRAM_STATUS );
	}

	/**
	 * Lesson statuses.
	 *
	 * @return string[]
	 */
	public static function lesson_status() {
		return array_values( self::LESSON_STATUS );
	}

	/**
	 * Lesson delivery modes.
	 *
	 * @return string[]
	 */
	public static function lesson_delivery() {
		return array_values( self::LESSON_DELIVERY );
	}

	/**
	 * Track audience levels.
	 *
	 * @return string[]
	 */
	public static function track_audience() {
		return array_values( self::TRACK_AUDIENCE );
	}

	/**
	 * Trainee roles.
	 *
	 * @return string[]
	 */
	public static function trainee_role() {
		return array_values( self::TRAINEE_ROLE );
	}

	/**
	 * Trainee statuses.
	 *
	 * @return string[]
	 */
	public static function trainee_status() {
		return array_values( self::TRAINEE_STATUS );
	}

	/**
	 * Consent methods.
	 *
	 * @return string[]
	 */
	public static function consent_methods() {
		return array_values( self::CONSENT_METHODS );
	}

	/**
	 * Checkoff statuses.
	 *
	 * @return string[]
	 */
	public static function checkoff_status() {
		return array_values( self::CHECKOFF_STATUS );
	}

	/**
	 * Attendance statuses.
	 *
	 * @return string[]
	 */
	public static function attendance_status() {
		return array_values( self::ATTENDANCE_STATUS );
	}

	/**
	 * Session statuses.
	 *
	 * @return string[]
	 */
	public static function session_status() {
		return array_values( self::SESSION_STATUS );
	}

	/**
	 * Session modes.
	 *
	 * @return string[]
	 */
	public static function session_mode() {
		return array_values( self::SESSION_MODE );
	}

	/**
	 * Review outcomes.
	 *
	 * @return string[]
	 */
	public static function review_outcome() {
		return array_values( self::REVIEW_OUTCOME );
	}

	/**
	 * Review checklist items.
	 *
	 * @return string[]
	 */
	public static function review_checklist_items() {
		return array_values( self::REVIEW_CHECKLIST_ITEMS );
	}

	/**
	 * Evidence types.
	 *
	 * @return string[]
	 */
	public static function evidence_types() {
		return array_values( self::EVIDENCE_TYPES );
	}

	/**
	 * Run formats.
	 *
	 * @return string[]
	 */
	public static function run_formats() {
		return array_values( self::RUN_FORMATS );
	}

	/**
	 * Criteria types.
	 *
	 * @return string[]
	 */
	public static function criteria_types() {
		return array_values( self::CRITERIA_TYPES );
	}

	/**
	 * Pit model providers.
	 *
	 * @return string[]
	 */
	public static function pit_model_providers() {
		return array_values( self::PIT_MODEL_PROVIDERS );
	}
}
