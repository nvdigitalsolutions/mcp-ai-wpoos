<?php
	/**
	 * Tool: okf_patch_concept — Merge a JSON patch into an OKF concept.
	 *
	 * Some concepts are too large for a safe read/write round-trip: a drop
	 * manifest carries one design per entry and runs to tens of kilobytes, so
	 * the body truncates inside a tool result. An agent that then rewrites the
	 * whole concept deletes the entries it never saw.
	 *
	 * This tool removes that failure mode. The caller sends only the keys that
	 * changed; the server reads the concept from disk, merges the patch into the
	 * fenced JSON block, and writes the result back. Nothing is echoed, so
	 * nothing can truncate.
	 *
	 * @package WP_MCP_AI
	 * @since   1.2.33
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
 * OKF — Patch Concept tool.
 */
class WP_MCP_AI_Tool_OKF_Patch_Concept implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {
	use WP_MCP_AI_Tool_Chat_Response;

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'okf_patch_concept';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'OKF — Patch Concept', 'mcp-ai-wpoos' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Merges a small JSON patch into the fenced JSON block of an OKF concept without rewriting the whole body. Use this instead of okf_write_concept whenever a concept is large — a drop manifest, a ledger, a long catalogue — because reading and re-writing a large body truncates in transit and silently deletes the entries the agent never saw. Pass design_index to patch one entry of a designs array, or omit it to patch the manifest root. A null value deletes that key.', 'mcp-ai-wpoos' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'bundle'       => array(
					'type'        => 'string',
					'description' => __( 'OKF bundle name or path (e.g. "site-knowledge").', 'mcp-ai-wpoos' ),
				),
				'concept_id'   => array(
					'type'        => 'string',
					'description' => __( 'Concept ID — the file path without .md suffix (e.g. "drops/2026-W50").', 'mcp-ai-wpoos' ),
				),
				'design_index' => array(
					'type'        => 'integer',
					'description' => __( 'Optional. Patch only the entry in the JSON "designs" array whose "index" matches this value.', 'mcp-ai-wpoos' ),
					'minimum'     => 1,
				),
				'patch'        => array(
					'type'                 => 'object',
					'description'          => __( 'Keys to merge. Objects merge recursively, arrays and scalars replace, and a null value removes the key.', 'mcp-ai-wpoos' ),
					'additionalProperties' => true,
				),
			),
			'required'   => array( 'bundle', 'concept_id', 'patch' ),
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
	public function get_usage_guidance() {
		return array(
			'when_to_use' => __( 'Recording state on a large concept: a design status, a product linkage, a quota counter.', 'mcp-ai-wpoos' ),
			'notes'       => __( 'Send only the changed keys. Omitting design_index patches the manifest root. The tool refuses a patch that would leave the concept without a JSON block.', 'mcp-ai-wpoos' ),
		);
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		// Gate 1 — Sanitize at entry.
		$bundle     = isset( $arguments['bundle'] ) ? sanitize_text_field( (string) $arguments['bundle'] ) : '';
		$concept_id = isset( $arguments['concept_id'] ) ? sanitize_text_field( (string) $arguments['concept_id'] ) : '';
		$patch      = isset( $arguments['patch'] ) && is_array( $arguments['patch'] ) ? $arguments['patch'] : array();
		$has_index  = isset( $arguments['design_index'] ) && '' !== $arguments['design_index'];
		$index      = $has_index ? absint( $arguments['design_index'] ) : 0;

		if ( '' === $bundle || '' === $concept_id ) {
			return new WP_Error( 'missing_params', __( 'Bundle and concept_id are required.', 'mcp-ai-wpoos' ) );
		}

		if ( empty( $patch ) ) {
			return new WP_Error( 'empty_patch', __( 'The patch is empty; nothing to merge.', 'mcp-ai-wpoos' ) );
		}

		if ( $has_index && $index < 1 ) {
			return new WP_Error( 'invalid_design_index', __( 'design_index must be a positive integer.', 'mcp-ai-wpoos' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos' ) );
		}

		$manager     = new WP_MCP_AI_OKF_Bundle_Manager();
		$bundle_root = $manager->resolve_bundle_root( $bundle );
		if ( is_wp_error( $bundle_root ) ) {
			return $bundle_root;
		}

		$reader  = new WP_MCP_AI_OKF_Reader( $bundle_root );
		$concept = $reader->get_concept( $concept_id );

		if ( is_wp_error( $concept ) ) {
			return $concept;
		}

		$body        = isset( $concept['body'] ) ? (string) $concept['body'] : '';
		$frontmatter = isset( $concept['frontmatter'] ) && is_array( $concept['frontmatter'] ) ? $concept['frontmatter'] : array();

		if ( empty( $frontmatter['type'] ) ) {
			return new WP_Error( 'okf_missing_type', __( 'The concept has no type in its frontmatter; patch it with okf_write_concept instead.', 'mcp-ai-wpoos' ) );
		}

		if ( ! preg_match( '/```json\s*\{.*?\}\s*```/s', $body, $match, PREG_OFFSET_CAPTURE ) ) {
			return new WP_Error( 'okf_no_json_block', __( 'The concept body has no fenced JSON block to patch.', 'mcp-ai-wpoos' ) );
		}

		$block_text = $match[0][0];
		$block_at   = $match[0][1];
		$block_len  = strlen( $block_text );

		if ( ! preg_match( '/^```json\s*(\{.*\})\s*```$/s', $block_text, $inner ) ) {
			return new WP_Error( 'okf_bad_json_block', __( 'The fenced block could not be isolated.', 'mcp-ai-wpoos' ) );
		}

		$data = json_decode( $inner[1], true );

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'okf_bad_json', __( 'The fenced JSON did not decode.', 'mcp-ai-wpoos' ) );
		}

		$target_keys = array_keys( $patch );

		if ( $has_index ) {
			if ( empty( $data['designs'] ) || ! is_array( $data['designs'] ) ) {
				return new WP_Error( 'okf_no_designs', __( 'This concept has no designs array.', 'mcp-ai-wpoos' ) );
			}

			$slot = null;
			foreach ( $data['designs'] as $i => $design ) {
				if ( isset( $design['index'] ) && (int) $design['index'] === $index ) {
					$slot = $i;
					break;
				}
			}

			if ( null === $slot ) {
				return new WP_Error(
					'okf_design_not_found',
					sprintf(
						/* translators: %d: design index */
						__( 'No design with index %d in this concept.', 'mcp-ai-wpoos' ),
						$index
					)
				);
			}

			$data['designs'][ $slot ] = $this->deep_merge( $data['designs'][ $slot ], $patch );
			$patched                  = $data['designs'][ $slot ];
		} else {
			$data    = $this->deep_merge( $data, $patch );
			$patched = $data;
		}

		$json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( false === $json ) {
			return new WP_Error( 'okf_encode_failed', __( 'The patched manifest could not be encoded.', 'mcp-ai-wpoos' ) );
		}

		$new_body = substr_replace( $body, "```json\n" . $json . "\n```", $block_at, $block_len );

		$writer = new WP_MCP_AI_OKF_Writer( $bundle_root );
		$result = $writer->write_concept( $concept_id, $frontmatter, $new_body );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Gate 2 — Escape at exit.
		return $this->format_success_response(
			sprintf(
				/* translators: 1: concept ID, 2: number of keys patched */
				__( 'Patched %1$s (%2$d key(s)).', 'mcp-ai-wpoos' ),
				$concept_id,
				count( $target_keys )
			),
			array(
				'bundle'       => esc_html( $bundle ),
				'concept_id'   => esc_html( $concept_id ),
				'design_index' => $has_index ? $index : null,
				'patched_keys' => array_map( 'esc_html', array_map( 'strval', $target_keys ) ),
				'result'       => $patched,
			)
		);
	}

	/**
	 * Merge a patch into a value, preserving untouched keys.
	 *
	 * Associative arrays merge recursively; sequential arrays and scalars
	 * replace. A null value removes the key.
	 *
	 * @param array $base  Stored value.
	 * @param array $patch Incoming value.
	 * @return array
	 */
	private function deep_merge( array $base, array $patch ) {
		foreach ( $patch as $key => $value ) {
			if ( null === $value ) {
				unset( $base[ $key ] );
				continue;
			}

			if (
				is_array( $value )
				&& isset( $base[ $key ] )
				&& is_array( $base[ $key ] )
				&& $this->is_assoc( $value )
				&& $this->is_assoc( $base[ $key ] )
			) {
				$base[ $key ] = $this->deep_merge( $base[ $key ], $value );
				continue;
			}

			$base[ $key ] = $value;
		}

		return $base;
	}

	/**
	 * Whether an array is associative.
	 *
	 * @param array $value Array to test.
	 * @return bool
	 */
	private function is_assoc( array $value ) {
		if ( array() === $value ) {
			return false;
		}

		return array_keys( $value ) !== range( 0, count( $value ) - 1 );
	}
}
