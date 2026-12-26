<?php
/**
 * CRM Workspace REST Controller
 *
 * Exposes the P2-A workspace snapshot surface to the Pro admin SPA:
 *
 *   GET  /mcp-ai-pro/v1/crm/workspace/sections   — sections this host can export, with counts
 *   GET  /mcp-ai-pro/v1/crm/workspace/export     — a schema-1 bundle for the selected sections
 *   GET  /mcp-ai-pro/v1/crm/workspace/snapshot   — the stored snapshot summary for a workspace
 *   POST /mcp-ai-pro/v1/crm/workspace/preview    — dry run; writes nothing
 *   POST /mcp-ai-pro/v1/crm/workspace/import     — apply; requires an explicit confirm
 *
 * The bundle rules, redaction and conflict policy live in `lib/core`; this
 * controller only gathers the live sections this host can honestly export and
 * turns the core exceptions into REST errors.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Application\Crm\WorkspaceImportPlanner;
use Nvoos\Core\Application\Crm\WorkspaceImportService;
use Nvoos\Core\Domain\Crm\WorkspaceSnapshot;

/**
 * Workspace snapshot REST surface.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_CRM_Workspace_REST_Controller {

	/**
	 * REST namespace — matches the CRM controller.
	 */
	const REST_NAMESPACE = 'mcp-ai-pro/v1';

	/**
	 * Default workspace id used when the caller omits one.
	 */
	const DEFAULT_WORKSPACE = 'default';

	/**
	 * Singleton.
	 *
	 * @var WP_MCP_AI_CRM_Workspace_REST_Controller|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return WP_MCP_AI_CRM_Workspace_REST_Controller
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Hook setup.
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Whether the lib/core workspace classes are available.
	 *
	 * The workspace snapshot surface is built on `Nvoos\Core` classes that
	 * ship only in the complete build (lib/core, PHP 8.2+). Base+Pro builds
	 * have no lib/, so routes must stay unregistered instead of fataling
	 * when rest_api_init runs write_args().
	 *
	 * @return bool
	 */
	private function core_available() {
		return class_exists( '\Nvoos\Core\Domain\Crm\WorkspaceSnapshot' )
			&& class_exists( '\Nvoos\Core\Application\Crm\WorkspaceImportPlanner' )
			&& class_exists( '\Nvoos\Core\Application\Crm\WorkspaceImportService' );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		if ( ! $this->core_available() ) {
			return;
		}

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/workspace/sections',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_sections' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/workspace/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_export' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'sections' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/workspace/snapshot',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_snapshot' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'workspace_id' => $this->workspace_arg(),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/workspace/preview',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'post_preview' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => $this->write_args(),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/workspace/import',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'post_import' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => $this->write_args( true ),
				),
			)
		);
	}

	/**
	 * Permission callback.
	 *
	 * @return true|WP_Error
	 */
	public function check_permission() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to manage CRM workspace snapshots.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$settings = get_option( 'wp_mcp_ai_settings', array() );

		if ( empty( $settings['enable_crm_toolkit'] ) ) {
			return new WP_Error(
				'rest_crm_disabled',
				__( 'The CRM Toolkit is not enabled on this site.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * List exportable sections with what this host can actually read.
	 *
	 * @return WP_REST_Response
	 */
	public function get_sections() {
		$sections = array();

		foreach ( $this->section_definitions() as $key => $definition ) {
			$supported = (bool) $definition['supported'];
			$count     = $supported ? $this->section_count( $key ) : 0;

			$sections[] = array(
				'key'       => $key,
				'label'     => $definition['label'],
				'supported' => $supported,
				'reason'    => $definition['reason'],
				'count'     => $count,
				'default'   => $supported && $count > 0,
			);
		}

		return rest_ensure_response(
			array(
				'workspace_id' => self::DEFAULT_WORKSPACE,
				'sections'     => $sections,
			)
		);
	}

	/**
	 * Build a bundle for the selected sections.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_export( WP_REST_Request $request ) {
		$selected = $this->selected_sections( $request );
		$raw      = $this->assemble( $selected );

		try {
			$snapshot = WorkspaceSnapshot::export( $raw );
		} catch ( InvalidArgumentException $exception ) {
			return new WP_Error(
				'rest_invalid_bundle',
				$exception->getMessage(),
				array( 'status' => 422 )
			);
		}

		return rest_ensure_response( $snapshot->toArray() );
	}

	/**
	 * Summarise the stored snapshot for one workspace.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_snapshot( WP_REST_Request $request ) {
		$workspace_id = $this->workspace_id( $request );
		$all          = WP_MCP_AI_CRM_Workspace_Snapshot_Store::all();
		$row          = isset( $all['workspaces'][ $workspace_id ] ) && is_array( $all['workspaces'][ $workspace_id ] )
			? $all['workspaces'][ $workspace_id ]
			: array();

		$stored   = isset( $row['sections'] ) && is_array( $row['sections'] ) ? $row['sections'] : array();
		$sections = array();

		foreach ( $stored as $key => $records ) {
			$sections[ (string) $key ] = is_array( $records ) ? count( $records ) : 0;
		}

		return rest_ensure_response(
			array(
				'workspace_id' => $workspace_id,
				'stored'       => array() !== $stored,
				'updated_at'   => isset( $row['updated_at'] ) ? (string) $row['updated_at'] : '',
				'sections'     => $sections,
				'unknown'      => isset( $row['unknown'] ) && is_array( $row['unknown'] ) ? array_keys( $row['unknown'] ) : array(),
			)
		);
	}

	/**
	 * Preview an import without writing.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function post_preview( WP_REST_Request $request ) {
		return $this->run_import( $request, true );
	}

	/**
	 * Apply an import after an explicit confirmation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function post_import( WP_REST_Request $request ) {
		if ( true !== $request->get_param( 'confirm' ) ) {
			return new WP_Error(
				'rest_confirm_required',
				__( 'Apply requires an explicit confirmation.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 400 )
			);
		}

		return $this->run_import( $request, false );
	}

	/**
	 * Shared preview/apply path.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param bool            $dry_run Preview when true.
	 * @return WP_REST_Response|WP_Error
	 */
	private function run_import( WP_REST_Request $request, $dry_run ) {
		$workspace_id = $this->workspace_id( $request );
		$bundle       = $request->get_param( 'bundle' );
		$policy       = (string) $request->get_param( 'policy' );

		if ( ! is_array( $bundle ) ) {
			return new WP_Error(
				'rest_invalid_bundle',
				__( 'A workspace bundle object is required.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 422 )
			);
		}

		try {
			$snapshot = WorkspaceSnapshot::fromArray( $bundle );
			$result   = ( new WorkspaceImportService( new WP_MCP_AI_CRM_Workspace_Snapshot_Store() ) )
				->import( $workspace_id, $snapshot, $policy, $dry_run );
		} catch ( InvalidArgumentException $exception ) {
			return new WP_Error(
				'rest_invalid_bundle',
				$exception->getMessage(),
				array( 'status' => 422 )
			);
		}

		if ( ! $dry_run && class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
			WP_MCP_AI_CRM_Audit::record(
				'workspace_imported',
				'workspace',
				$workspace_id,
				array(
					'policy'    => $policy,
					'counts'    => $result['counts'],
					'unknown'   => $result['unknown'],
					'conflicts' => $result['conflicts'],
				)
			);
		}

		return rest_ensure_response(
			array_merge(
				array( 'workspace_id' => $workspace_id ),
				$result
			)
		);
	}

	/**
	 * Section catalogue with host support and the reason when unsupported.
	 *
	 * @return array<string, array{label: string, supported: bool, reason: string}>
	 */
	private function section_definitions() {
		$segment_store  = class_exists( 'WP_MCP_AI_CRM_Segment_Store' );
		$campaign_store = class_exists( 'WP_MCP_AI_CRM_Campaign_Store' );
		$business       = class_exists( 'WP_MCP_AI_CRM_Business_Profile' );

		return array(
			'settings'         => array(
				'label'     => __( 'CRM settings', 'mcp-ai-wpoos-pro' ),
				'supported' => true,
				'reason'    => '',
			),
			'toggles'          => array(
				'label'     => __( 'Feature toggles', 'mcp-ai-wpoos-pro' ),
				'supported' => true,
				'reason'    => '',
			),
			'business_profile' => array(
				'label'     => __( 'Business profiles', 'mcp-ai-wpoos-pro' ),
				'supported' => $business,
				'reason'    => $business ? '' : __( 'The business profile store is not loaded.', 'mcp-ai-wpoos-pro' ),
			),
			'segments'         => array(
				'label'     => __( 'Saved segments', 'mcp-ai-wpoos-pro' ),
				'supported' => $segment_store,
				'reason'    => $segment_store ? '' : __( 'The segment store is not loaded.', 'mcp-ai-wpoos-pro' ),
			),
			'campaigns'        => array(
				'label'     => __( 'Campaign definitions', 'mcp-ai-wpoos-pro' ),
				'supported' => $campaign_store,
				'reason'    => $campaign_store ? '' : __( 'The campaign store is not loaded.', 'mcp-ai-wpoos-pro' ),
			),
			'icp_profiles'     => array(
				'label'     => __( 'ICP profiles', 'mcp-ai-wpoos-pro' ),
				'supported' => false,
				'reason'    => __( 'ICP profiles are not stored on this host yet.', 'mcp-ai-wpoos-pro' ),
			),
			'sequences'        => array(
				'label'     => __( 'Sequences', 'mcp-ai-wpoos-pro' ),
				'supported' => false,
				'reason'    => __( 'Sequence definitions are not exported by this host yet.', 'mcp-ai-wpoos-pro' ),
			),
			'workflows'        => array(
				'label'     => __( 'Workflows', 'mcp-ai-wpoos-pro' ),
				'supported' => false,
				'reason'    => __( 'Workflow definitions are not exported by this host yet.', 'mcp-ai-wpoos-pro' ),
			),
			'templates'        => array(
				'label'     => __( 'Templates', 'mcp-ai-wpoos-pro' ),
				'supported' => false,
				'reason'    => __( 'Template definitions are not exported by this host yet.', 'mcp-ai-wpoos-pro' ),
			),
			'schedules'        => array(
				'label'     => __( 'Schedules', 'mcp-ai-wpoos-pro' ),
				'supported' => false,
				'reason'    => __( 'Schedules are not exported by this host yet.', 'mcp-ai-wpoos-pro' ),
			),
			'presets'          => array(
				'label'     => __( 'Presets', 'mcp-ai-wpoos-pro' ),
				'supported' => false,
				'reason'    => __( 'Preset definitions are not exported by this host yet.', 'mcp-ai-wpoos-pro' ),
			),
			'tags'             => array(
				'label'     => __( 'Tag registry', 'mcp-ai-wpoos-pro' ),
				'supported' => false,
				'reason'    => __( 'The tag registry host store is not part of this release.', 'mcp-ai-wpoos-pro' ),
			),
		);
	}

	/**
	 * Count the records in one section.
	 *
	 * @param string $key Section key.
	 * @return int
	 */
	private function section_count( $key ) {
		$sections = $this->assemble( array( $key ) );

		if ( ! isset( $sections[ $key ] ) ) {
			return 0;
		}

		return is_array( $sections[ $key ] ) ? count( $sections[ $key ] ) : 1;
	}

	/**
	 * Assemble the live sections this host can read.
	 *
	 * A section outside the export allowlist is dropped by the snapshot core,
	 * so a filter cannot smuggle one in.
	 *
	 * @param array<int, string> $selected Selected section keys.
	 * @return array<string, mixed>
	 */
	private function assemble( array $selected ) {
		$sections = array();

		if ( in_array( 'settings', $selected, true ) ) {
			$sections['settings'] = $this->settings_section();
		}

		if ( in_array( 'toggles', $selected, true ) ) {
			$sections['toggles'] = $this->toggles_section();
		}

		if ( in_array( 'business_profile', $selected, true ) && class_exists( 'WP_MCP_AI_CRM_Business_Profile' ) ) {
			$sections['business_profile'] = WP_MCP_AI_CRM_Business_Profile::get_all();
		}

		if ( in_array( 'segments', $selected, true ) && class_exists( 'WP_MCP_AI_CRM_Segment_Store' ) ) {
			$sections['segments'] = WP_MCP_AI_CRM_Segment_Store::all()['segments'];
		}

		if ( in_array( 'campaigns', $selected, true ) && class_exists( 'WP_MCP_AI_CRM_Campaign_Store' ) ) {
			$sections['campaigns'] = $this->campaign_section();
		}

		/**
		 * Filter the live sections a workspace export may carry.
		 *
		 * A host plugin can add a section it now stores (for example tags)
		 * without forking this controller. The snapshot core still applies the
		 * allowlist and the secret scan.
		 *
		 * @since 3.5.0
		 *
		 * @param array<string, mixed> $sections Assembled sections.
		 * @param array<int, string>   $selected Selected section keys.
		 */
		return apply_filters( 'wp_mcp_ai_crm_workspace_export_sections', $sections, $selected );
	}

	/**
	 * Non-boolean CRM settings from the site settings option.
	 *
	 * @return array<string, mixed>
	 */
	private function settings_section() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		$out      = array();

		if ( ! is_array( $settings ) ) {
			return $out;
		}

		foreach ( $settings as $key => $value ) {
			$name = (string) $key;

			if ( 0 !== strpos( $name, 'crm_' ) && 0 !== strpos( $name, 'enable_crm_' ) ) {
				continue;
			}

			if ( is_bool( $value ) ) {
				continue;
			}

			$out[ $name ] = $value;
		}

		return $out;
	}

	/**
	 * CRM boolean toggles from the site settings option.
	 *
	 * @return array<string, bool>
	 */
	private function toggles_section() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		$out      = array();

		if ( ! is_array( $settings ) ) {
			return $out;
		}

		foreach ( $settings as $key => $value ) {
			$name = (string) $key;

			if ( 0 !== strpos( $name, 'enable_crm_' ) ) {
				continue;
			}

			$out[ $name ] = (bool) $value;
		}

		return $out;
	}

	/**
	 * Campaign definitions, without recipients or message bodies.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function campaign_section() {
		$store = new WP_MCP_AI_CRM_Campaign_Store();
		$rows  = $store->listCampaigns( 500, 0 );
		$out   = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$id = isset( $row['id'] ) ? (string) $row['id'] : '';

			if ( '' === $id ) {
				continue;
			}

			$channels = isset( $row['channels'] ) && is_array( $row['channels'] ) ? $row['channels'] : array();

			$out[ $id ] = array(
				'id'           => $id,
				'name'         => isset( $row['name'] ) ? (string) $row['name'] : $id,
				'segment_id'   => isset( $row['segment_id'] ) ? (string) $row['segment_id'] : '',
				'channels'     => array_values( array_map( 'strval', $channels ) ),
				'status'       => isset( $row['status'] ) ? (string) $row['status'] : '',
				'scheduled_at' => isset( $row['scheduled_at'] ) ? (string) $row['scheduled_at'] : '',
				'updated_at'   => isset( $row['post_id'] ) ? (string) get_post_time( 'Y-m-d H:i:s', true, (int) $row['post_id'] ) : '',
			);
		}

		return $out;
	}

	/**
	 * Selected section keys, intersected with the export allowlist.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<int, string>
	 */
	private function selected_sections( WP_REST_Request $request ) {
		$raw = $request->get_param( 'sections' );

		if ( ! is_array( $raw ) || array() === $raw ) {
			return WorkspaceSnapshot::INCLUDED_SECTIONS;
		}

		$selected = array();

		foreach ( $raw as $section ) {
			if ( is_string( $section ) ) {
				$selected[] = sanitize_key( $section );
			}
		}

		$selected = array_values( array_intersect( $selected, WorkspaceSnapshot::INCLUDED_SECTIONS ) );

		return array() === $selected ? WorkspaceSnapshot::INCLUDED_SECTIONS : $selected;
	}

	/**
	 * Workspace id from the request, normalised by the store.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private function workspace_id( WP_REST_Request $request ) {
		$raw = $request->get_param( 'workspace_id' );
		$id  = is_string( $raw ) ? trim( $raw ) : '';

		if ( '' === $id ) {
			return self::DEFAULT_WORKSPACE;
		}

		$key = WP_MCP_AI_CRM_Workspace_Snapshot_Store::workspace_key( $id );

		return '' === $key ? self::DEFAULT_WORKSPACE : $key;
	}

	/**
	 * Shared workspace argument.
	 *
	 * @return array
	 */
	private function workspace_arg() {
		return array(
			'type'              => 'string',
			'default'           => self::DEFAULT_WORKSPACE,
			'sanitize_callback' => 'sanitize_text_field',
			'validate_callback' => static function ( $value ) {
				return is_string( $value ) && strlen( $value ) <= 100;
			},
		);
	}

	/**
	 * Arguments for the preview and import routes.
	 *
	 * @param bool $with_confirm Whether to accept `confirm`.
	 * @return array
	 */
	private function write_args( $with_confirm = false ) {
		$args = array(
			'workspace_id' => $this->workspace_arg(),
			'bundle'       => array(
				'type'     => 'object',
				'required' => true,
			),
			'policy'       => array(
				'type'              => 'string',
				'default'           => WorkspaceImportPlanner::POLICY_SKIP,
				'validate_callback' => static function ( $value ) {
					return in_array( $value, WorkspaceImportPlanner::POLICIES, true );
				},
			),
		);

		if ( $with_confirm ) {
			$args['confirm'] = array(
				'type'    => 'boolean',
				'default' => false,
			);
		}

		return $args;
	}
}
