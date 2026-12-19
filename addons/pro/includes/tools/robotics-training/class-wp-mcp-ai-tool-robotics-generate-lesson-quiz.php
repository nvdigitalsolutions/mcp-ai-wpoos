<?php
/**
 * Robotics tool: generate a draft lesson quiz.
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
 * Creates one draft quiz per lesson from deterministic question stubs.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Generate_Lesson_Quiz extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_generate_lesson_quiz';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Generate Lesson Quiz', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Generate a draft quiz for a lesson from its objectives and checkoff criteria (delegates to the Quiz System when enabled). Idempotent per lesson unless regenerate is true.', 'mcp-ai-wpoos-pro' );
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
				'lesson_id'      => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Lesson ID.', 'mcp-ai-wpoos-pro' ),
				),
				'question_count' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 20,
					'description' => __( 'Number of questions to generate (default 5).', 'mcp-ai-wpoos-pro' ),
				),
				'passing_score'  => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'maximum'     => 100,
					'description' => __( 'Passing score percentage (default from settings).', 'mcp-ai-wpoos-pro' ),
				),
				'dry_run'        => array(
					'type'        => 'boolean',
					'description' => __( 'Build the questions without creating the quiz.', 'mcp-ai-wpoos-pro' ),
				),
				'regenerate'     => array(
					'type'        => 'boolean',
					'description' => __( 'Replace an existing linked quiz.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'lesson_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Whether the Quiz System is available.
	 *
	 * @return bool
	 */
	private function quiz_system_ready() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		$enabled  = is_array( $settings ) && ! empty( $settings['enable_quiz_system'] );

		if ( ! $enabled ) {
			return false;
		}

		if ( ! class_exists( 'WP_MCP_AI_Tool_Create_Quiz' ) ) {
			return false;
		}

		return post_type_exists( 'mcp_ai_quiz' ) || class_exists( 'WP_MCP_AI_Quiz_CPT' ) || class_exists( 'WP_MCP_AI_Quiz_Management' );
	}

	/**
	 * Build deterministic question stubs.
	 *
	 * @param array $lesson         Lesson array.
	 * @param int   $question_count Number of questions.
	 * @return array<int,array<string,mixed>>
	 */
	private function build_questions( array $lesson, $question_count ) {
		$items = array();
		foreach ( $lesson['objectives'] as $objective ) {
			$items[] = (string) $objective;
		}
		foreach ( $lesson['checkoff_criteria'] as $criterion ) {
			if ( ! empty( $criterion['label'] ) ) {
				$items[] = (string) $criterion['label'];
			}
		}
		if ( empty( $items ) ) {
			$items[] = $lesson['title'];
		}

		$questions = array();
		$count     = count( $items );
		for ( $i = 0; $i < $question_count; $i++ ) {
			$item        = $items[ $i % $count ];
			$questions[] = array(
				'question' => sprintf( 'Explain: %s', $item ),
				'type'     => 'short_answer',
				'points'   => 1,
			);
		}

		return $questions;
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

		$lesson = WP_MCP_AI_Robotics_Training_Curriculum_Service::get_lesson( isset( $arguments['lesson_id'] ) ? absint( $arguments['lesson_id'] ) : 0 );
		if ( null === $lesson ) {
			return new WP_Error(
				'robotics_lesson_not_found',
				__( 'The requested lesson was not found.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( ! $this->quiz_system_ready() ) {
			return new WP_Error(
				'robotics_quiz_system_disabled',
				__( 'The Quiz System is disabled or unavailable. Enable enable_quiz_system to generate lesson quizzes.', 'mcp-ai-wpoos-pro' )
			);
		}

		$question_count = isset( $arguments['question_count'] ) ? max( 1, min( 20, absint( $arguments['question_count'] ) ) ) : 5;
		$passing_score  = isset( $arguments['passing_score'] )
			? max( 0, min( 100, absint( $arguments['passing_score'] ) ) )
			: max( 0, min( 100, absint( WP_MCP_AI_Robotics_Training_Settings::get( 'default_quiz_pass_threshold', 80 ) ) ) );
		$dry_run        = ! empty( $arguments['dry_run'] );
		$regenerate     = ! empty( $arguments['regenerate'] );

		$existing_id = (int) $lesson['quiz_id'];
		if ( $existing_id > 0 && ! $regenerate ) {
			$existing_post = get_post( $existing_id );
			if ( $existing_post instanceof WP_Post && 'mcp_ai_quiz' === $existing_post->post_type ) {
				return array(
					'success'           => true,
					'quiz_id'           => $existing_id,
					'lesson_id'         => (int) $lesson['id'],
					'questions_created' => 0,
					'linked'            => true,
					'existing'          => true,
				);
			}
		}

		$questions = $this->build_questions( $lesson, $question_count );

		if ( $dry_run ) {
			return array(
				'success'           => true,
				'quiz_id'           => 0,
				'lesson_id'         => (int) $lesson['id'],
				'questions_created' => count( $questions ),
				'linked'            => false,
				'dry_run'           => true,
				'questions'         => $questions,
			);
		}

		$quiz_tool = new WP_MCP_AI_Tool_Create_Quiz();
		$result    = $quiz_tool->execute(
			array(
				'title'         => sprintf( 'Quiz: %s', $lesson['title'] ),
				'description'   => sprintf( 'Draft quiz generated for lesson %s.', $lesson['slug'] ),
				'passing_score' => $passing_score,
				'questions'     => $questions,
			),
			$context
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$quiz_id = isset( $result['quiz_id'] ) ? absint( $result['quiz_id'] ) : 0;
		if ( $quiz_id <= 0 ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'The Quiz System did not return a quiz ID.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Drafts-only: the create_quiz tool publishes by default; force draft.
		wp_update_post(
			array(
				'ID'          => $quiz_id,
				'post_status' => 'draft',
			)
		);

		update_post_meta( (int) $lesson['id'], '_rt_lesson_quiz_id', $quiz_id );

		return array(
			'success'           => true,
			'quiz_id'           => $quiz_id,
			'lesson_id'         => (int) $lesson['id'],
			'questions_created' => count( $questions ),
			'linked'            => true,
		);
	}
}
