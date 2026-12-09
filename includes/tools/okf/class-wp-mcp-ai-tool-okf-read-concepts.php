<?php
/**
 * Tool: okf_read_concepts — Read several OKF concepts in one call.
 *
 * @package WP_MCP_AI
 * @since   1.2.32
 * @author  NV Digital Solutions
 * @copyright Copyright (c) 2026 NV Digital Solutions
 * @license  GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OKF — Read Concepts (batch) tool.
 *
 * An agentic loop charges one iteration per tool call, so loading a rule set
 * one concept at a time spends the run's whole step budget before any work
 * starts. A scheduled assistant hit its 10-step cap after reading six policy
 * concepts and never reached the task it was created for. This tool reads the
 * set in one call, leaving the budget for the work instead of the preamble.
 */
class WP_MCP_AI_Tool_OKF_Read_Concepts implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {
	use WP_MCP_AI_Tool_Chat_Response;

	/**
	 * Maximum concepts per call.
	 */
	const MAX_CONCEPTS = 10;

	/**
	 * Default body budget per concept, in characters.
	 */
	const DEFAULT_BODY_CHARS = 6000;

	/**
	 * Hard body budget per concept, in characters.
	 */
	const MAX_BODY_CHARS = 20000;

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'okf_read_concepts';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'OKF — Read Concepts (batch)', 'mcp-ai-wpoos' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Reads up to ten OKF concepts in a single call and returns each one\'s frontmatter (including OKF v0.2 trust signals) and markdown body. Use this instead of repeated okf_read_concept calls whenever a workflow must load a rule set — policies, procedures, schemas — before acting, because every tool call costs one agentic step. Concepts that cannot be read are reported in `missing` and do not fail the batch.', 'mcp-ai-wpoos' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Loading several known concepts at once — a policy set, a procedure plus its schema, or a bundle index and its references.', 'mcp-ai-wpoos' ),
			'when_not_to_use' => __( 'Discovering concepts; use okf_browse, okf_search, or okf_traverse. Reading exactly one concept; okf_read_concept is clearer.', 'mcp-ai-wpoos' ),
			'related_tools'   => array( 'okf_read_concept', 'okf_browse', 'okf_search', 'okf_traverse' ),
			'notes'           => __( 'Concept IDs are file paths without the .md suffix. Bodies are capped at body_max_chars each; a capped body sets body_truncated=true. Check trust_tier and stale before acting on the content.', 'mcp-ai-wpoos' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'bundle'         => array(
					'type'        => 'string',
					'description' => __( 'OKF bundle name or path (e.g. "site-knowledge").', 'mcp-ai-wpoos' ),
				),
				'concept_ids'    => array(
					'type'        => 'array',
					'description' => __( 'Concept IDs to read (file paths without .md). Maximum 10 per call.', 'mcp-ai-wpoos' ),
					'items'       => array( 'type' => 'string' ),
					'minItems'    => 1,
					'maxItems'    => self::MAX_CONCEPTS,
				),
				'body_max_chars' => array(
					'type'        => 'integer',
					'description' => __( 'Per-concept body cap in characters (default 6000, maximum 20000).', 'mcp-ai-wpoos' ),
					'minimum'     => 500,
					'maximum'     => self::MAX_BODY_CHARS,
				),
			),
			'required'   => array( 'bundle', 'concept_ids' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'read';
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		// Gate 1 — sanitize at entry.
		$bundle = isset( $arguments['bundle'] ) ? sanitize_text_field( $arguments['bundle'] ) : '';
		$raw    = isset( $arguments['concept_ids'] ) && is_array( $arguments['concept_ids'] ) ? $arguments['concept_ids'] : array();

		if ( '' === $bundle || empty( $raw ) ) {
			return new WP_Error( 'missing_params', __( 'Bundle and concept_ids are required.', 'mcp-ai-wpoos' ) );
		}

		if ( ! current_user_can( 'read' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos' ) );
		}

		$concept_ids = array();
		foreach ( $raw as $concept_id ) {
			if ( ! is_scalar( $concept_id ) ) {
				continue;
			}
			$concept_id = sanitize_text_field( (string) $concept_id );
			if ( '' !== $concept_id ) {
				$concept_ids[ $concept_id ] = true;
			}
		}
		$concept_ids = array_slice( array_keys( $concept_ids ), 0, self::MAX_CONCEPTS );

		if ( empty( $concept_ids ) ) {
			return new WP_Error( 'missing_params', __( 'No usable concept_ids were supplied.', 'mcp-ai-wpoos' ) );
		}

		$body_max = isset( $arguments['body_max_chars'] ) ? absint( $arguments['body_max_chars'] ) : self::DEFAULT_BODY_CHARS;
		$body_max = max( 500, min( self::MAX_BODY_CHARS, $body_max ) );

		$manager     = new WP_MCP_AI_OKF_Bundle_Manager();
		$bundle_root = $manager->resolve_bundle_root( $bundle );
		if ( is_wp_error( $bundle_root ) ) {
			return $bundle_root;
		}

		$reader   = new WP_MCP_AI_OKF_Reader( $bundle_root );
		$concepts = array();
		$missing  = array();

		foreach ( $concept_ids as $concept_id ) {
			$concept = $reader->get_concept( $concept_id );

			if ( is_wp_error( $concept ) ) {
				$missing[ $concept_id ] = $concept->get_error_code();
				continue;
			}

			$fm       = isset( $concept['frontmatter'] ) && is_array( $concept['frontmatter'] ) ? $concept['frontmatter'] : array();
			$body     = isset( $concept['body'] ) ? (string) $concept['body'] : '';
			$truncate = self::is_longer_than( $body, $body_max );

			// Gate 2 — escape at exit.
			$concepts[] = array(
				'concept_id'     => esc_html( (string) $concept['concept_id'] ),
				'type'           => isset( $fm['type'] ) ? esc_html( (string) $fm['type'] ) : '',
				'title'          => isset( $fm['title'] ) ? esc_html( (string) $fm['title'] ) : '',
				'description'    => isset( $fm['description'] ) ? esc_html( (string) $fm['description'] ) : '',
				'status'         => isset( $fm['status'] ) ? esc_html( (string) $fm['status'] ) : 'stable',
				'trust_tier'     => esc_html( $reader->get_trust_tier( $fm ) ),
				'stale'          => $reader->is_stale( $fm ),
				'stale_after'    => isset( $fm['stale_after'] ) ? esc_html( (string) $fm['stale_after'] ) : '',
				'frontmatter'    => $this->escape_frontmatter( $fm ),
				'body'           => wp_kses_post( self::truncate_to( $body, $body_max ) ),
				'body_truncated' => $truncate,
			);
		}

		return $this->format_success_response(
			sprintf(
				/* translators: 1: concepts read, 2: concepts requested. */
				__( 'Read %1$d of %2$d concepts.', 'mcp-ai-wpoos' ),
				count( $concepts ),
				count( $concept_ids )
			),
			array(
				'bundle'   => esc_html( $bundle ),
				'concepts' => $concepts,
				'missing'  => $missing,
			)
		);
	}

	/**
	 * Whether a string is longer than a character budget.
	 *
	 * @param string $value  Subject.
	 * @param int    $budget Character budget.
	 * @return bool
	 */
	private static function is_longer_than( $value, $budget ) {
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $value ) > $budget;
		}
		return strlen( $value ) > $budget;
	}

	/**
	 * Truncate to a character budget, honouring multibyte text.
	 *
	 * @param string $value  Subject.
	 * @param int    $budget Character budget.
	 * @return string
	 */
	private static function truncate_to( $value, $budget ) {
		if ( ! self::is_longer_than( $value, $budget ) ) {
			return $value;
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $budget ) : substr( $value, 0, $budget );
		return $cut . '…';
	}

	/**
	 * Escape frontmatter values for safe output, recursively.
	 *
	 * Frontmatter may nest: OKF v0.2 provenance records are lists of objects,
	 * so a one-level `array_map( 'strval' )` both warns ("Array to string
	 * conversion") and replaces the record with the literal string "Array".
	 *
	 * @param array $frontmatter Raw frontmatter.
	 * @return array
	 */
	private function escape_frontmatter( $frontmatter ) {
		$escaped = array();
		foreach ( $frontmatter as $key => $value ) {
			$escaped[ esc_html( (string) $key ) ] = $this->escape_frontmatter_value( $value );
		}
		return $escaped;
	}

	/**
	 * Escape one frontmatter value, preserving scalars and nesting.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	private function escape_frontmatter_value( $value ) {
		if ( is_array( $value ) ) {
			$escaped = array();
			foreach ( $value as $key => $item ) {
				$escaped[ is_int( $key ) ? $key : esc_html( (string) $key ) ] = $this->escape_frontmatter_value( $item );
			}
			return $escaped;
		}

		if ( null === $value || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}

		return esc_html( (string) $value );
	}
}
