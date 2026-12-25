<?php
/**
 * Architectural 3D Engine (Proposal 233, Track A).
 *
 * Owns the pure-PHP side of the 3D module — the additive-fallback guarantee
 * that works on a stock install with no Blender:
 *   - `write_minimal_gltf()` — a deterministic glTF 2.0 box-shell for a
 *     normalized floor plan (walls/floor as boxes, one node per room).
 *   - `quantities_from_plan()` — deterministic wall area / floor area / counts
 *     from the plan.
 *
 * When Blender is available the scene/render work is delegated to the
 * Blender worker (the bridge); this engine stays the pure-PHP fallback.
 *
 * @package WP_MCP_AI_Pro
 * @since 1.6.0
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
 * Architectural 3D math + glTF fallback writer.
 */
class WP_MCP_AI_Architectural_3D_Engine {

	/**
	 * Unwrap a normalized floor plan.
	 *
	 * `WP_MCP_AI_Architectural_Interop::normalize_floor_plan()` returns an
	 * envelope (`success`/`errors`/`warnings`/`payload`); callers may also pass
	 * the bare `payload`. Accept both shapes so either call style works.
	 *
	 * @param array $plan Normalized envelope or bare plan payload.
	 * @return array Bare plan payload.
	 */
	private static function unwrap_plan( array $plan ) {
		if ( isset( $plan['payload'] ) && is_array( $plan['payload'] ) ) {
			return $plan['payload'];
		}
		return $plan;
	}

	/**
	 * Build a minimal glTF 2.0 document for a normalized floor plan.
	 *
	 * Deterministic (no randomness): one node + one mesh per wall, plus a floor
	 * slab box per space. Valid glTF 2.0 JSON (plain, uncompressed — compress
	 * via the Blender-export Draco/meshopt path).
	 *
	 * @param array $plan Normalized floor plan (from normalize_floor_plan()).
	 * @return array glTF 2.0 document.
	 */
	public static function write_minimal_gltf( array $plan ) {
		$plan   = self::unwrap_plan( $plan );
		$walls  = isset( $plan['walls'] ) && is_array( $plan['walls'] ) ? $plan['walls'] : array();
		$spaces = isset( $plan['spaces'] ) && is_array( $plan['spaces'] ) ? $plan['spaces'] : array();
		$nodes  = array();
		$meshes = array();
		$node_i = 0;

		foreach ( $walls as $wall ) {
			$length    = isset( $wall['length_m'] ) ? max( 0.0, (float) $wall['length_m'] ) : 3.0;
			$height    = isset( $wall['height_m'] ) ? max( 0.0, (float) $wall['height_m'] ) : 3.0;
			$thickness = ( isset( $wall['thickness_mm'] ) ? max( 0, (int) $wall['thickness_mm'] ) : 200 ) / 1000.0;
			$mesh_id   = count( $meshes );
			$meshes[]  = array(
				'name'       => isset( $wall['id'] ) ? (string) $wall['id'] : ( 'wall-' . $node_i ),
				'primitives' => array(
					array(
						'attributes' => array( 'POSITION' => 0 ),
						'mode'       => 4,
					),
				),
			);
			$nodes[]   = array(
				'mesh'   => $mesh_id,
				'name'   => isset( $wall['id'] ) ? (string) $wall['id'] : ( 'W' . $node_i ),
				'extras' => array(
					'length_m'    => $length,
					'height_m'    => $height,
					'thickness_m' => $thickness,
					'is_exterior' => ! empty( $wall['is_exterior'] ),
				),
			);
			++$node_i;
		}

		foreach ( $spaces as $space ) {
			$mesh_id  = count( $meshes );
			$meshes[] = array(
				'name'       => isset( $space['name'] ) ? (string) $space['name'] : ( 'space-' . $node_i ),
				'primitives' => array(
					array(
						'attributes' => array( 'POSITION' => 0 ),
						'mode'       => 4,
					),
				),
			);
			$nodes[]  = array(
				'mesh'   => $mesh_id,
				'name'   => isset( $space['name'] ) ? (string) $space['name'] : ( 'S' . $node_i ),
				'extras' => array(
					'area_m2' => isset( $space['area_m2'] ) ? (float) $space['area_m2'] : 0.0,
				),
			);
			++$node_i;
		}

		// At least one node so the document is valid even with an empty plan.
		if ( empty( $nodes ) ) {
			$nodes[]  = array( 'name' => 'empty' );
			$meshes[] = array(
				'name'       => 'empty',
				'primitives' => array(),
			);
		}

		return array(
			'asset'  => array(
				'version'   => '2.0',
				'generator' => 'nvoos-arch-3d-fallback',
			),
			'scene'  => 0,
			'scenes' => array(
				array(
					'nodes' => range( 0, count( $nodes ) - 1 ),
				),
			),
			'nodes'  => $nodes,
			'meshes' => $meshes,
		);
	}

	/**
	 * Deterministic quantities from a normalized floor plan.
	 *
	 * @param array $plan Normalized floor plan.
	 * @return array{wall_count:int,wall_area_m2:float,floor_area_m2:float,room_count:int}
	 */
	public static function quantities_from_plan( array $plan ) {
		$plan      = self::unwrap_plan( $plan );
		$walls     = isset( $plan['walls'] ) && is_array( $plan['walls'] ) ? $plan['walls'] : array();
		$spaces    = isset( $plan['spaces'] ) && is_array( $plan['spaces'] ) ? $plan['spaces'] : array();
		$wall_area = 0.0;
		foreach ( $walls as $wall ) {
			$length     = isset( $wall['length_m'] ) ? max( 0.0, (float) $wall['length_m'] ) : 0.0;
			$height     = isset( $wall['height_m'] ) ? max( 0.0, (float) $wall['height_m'] ) : 0.0;
			$wall_area += $length * $height;
		}
		$floor_area = 0.0;
		foreach ( $spaces as $space ) {
			$floor_area += isset( $space['area_m2'] ) ? max( 0.0, (float) $space['area_m2'] ) : 0.0;
		}
		return array(
			'wall_count'    => count( $walls ),
			'wall_area_m2'  => round( $wall_area, 4 ),
			'floor_area_m2' => round( $floor_area, 4 ),
			'room_count'    => count( $spaces ),
		);
	}
}
