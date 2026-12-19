<?php
/**
 * Robotics Training — Run parser contract.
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
 * Contract for exported telemetry parsers.
 *
 * @since 1.0.0
 */
interface WP_MCP_AI_Robotics_Training_Run_Parser {

	/**
	 * Parse a payload into the normalised channel model.
	 *
	 * @param array|string $payload Raw export payload.
	 * @return array|WP_Error
	 */
	public function parse( $payload );
}
