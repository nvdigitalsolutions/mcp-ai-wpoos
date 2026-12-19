<?php
/**
 * Unsloth Local API Backend
 *
 * Implements NV_oOS_Embedded_LLM_Backend for an already-running Unsloth
 * Studio / `unsloth run` OpenAI-compatible server. Delegates chat completions
 * to the base plugin's WP_MCP_AI_Unsloth_Client — the embedded addon never
 * downloads or bundles model files or binaries for Unsloth.
 *
 * Unsloth endpoint, API key and model are configured once under
 * Providers → Unsloth (Local AI); this backend reads the same settings and
 * never stores a second copy of the secret.
 *
 * @package NV_oOS_Embedded
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unsloth Local API backend (network backend, no host code execution).
 *
 * @since 0.2.0
 */
class NV_oOS_Embedded_Unsloth_Backend implements NV_oOS_Embedded_LLM_Backend {

	/**
	 * Base client model cache transient (shared with WP_MCP_AI_Unsloth_Client).
	 *
	 * @since 0.2.0
	 *
	 * @var string
	 */
	const MODEL_CACHE_TRANSIENT = 'wp_mcp_ai_unsloth_models';

	/**
	 * Base client connectivity cache transient.
	 *
	 * @since 0.2.0
	 *
	 * @var string
	 */
	const CONNECTIVITY_TRANSIENT = 'wp_mcp_ai_unsloth_connectivity';

	/**
	 * Get the base plugin Unsloth client when available.
	 *
	 * @since 0.2.0
	 *
	 * @return WP_MCP_AI_Unsloth_Client|null
	 */
	private function get_client() {
		if ( class_exists( 'WP_MCP_AI_Unsloth_Client' ) ) {
			return new WP_MCP_AI_Unsloth_Client();
		}
		return null;
	}

	/**
	 * Get the base plugin settings array.
	 *
	 * @since 0.2.0
	 *
	 * @return array
	 */
	private function get_settings() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Build a normalised model definition.
	 *
	 * @since 0.2.0
	 *
	 * @param string $model_id   Exact Unsloth model id.
	 * @param string $configured Configured unsloth_model value.
	 * @param bool   $loaded     Whether the server reported the model loaded.
	 * @return array
	 */
	private function build_model_definition( $model_id, $configured, $loaded = false ) {
		$label = ( 'default' === $model_id )
			? __( 'Unsloth default model', 'nvoos-embedded' )
			/* translators: %s: Unsloth model identifier. */
			: sprintf( __( '[Unsloth] %s', 'nvoos-embedded' ), $model_id );

		return array(
			'label'          => $label,
			'slug'           => $model_id,
			'size_mb'        => 0,
			'context_window' => 0,
			'recommended'    => ( '' !== $configured && $model_id === $configured ),
			'loaded'         => (bool) $loaded,
			'type'           => 'llm',
		);
	}

	/**
	 * Get the backend slug.
	 *
	 * @inheritDoc
	 */
	public function get_slug() {
		return 'unsloth';
	}

	/**
	 * Get the backend display label.
	 *
	 * @inheritDoc
	 */
	public function get_label() {
		return __( 'Unsloth Local API (Unsloth Studio / llama.cpp)', 'nvoos-embedded' );
	}

	/**
	 * Get the backend description.
	 *
	 * @inheritDoc
	 */
	public function get_description() {
		return __(
			'Runs GGUF models on an already-running Unsloth Studio / `unsloth run` OpenAI-compatible server configured under Providers → Unsloth (Local AI). Requires the Unsloth server and an API key; supports tools and vision; no model downloads on the WordPress host.',
			'nvoos-embedded'
		);
	}

	/**
	 * Check if the backend is available.
	 *
	 * Fast and side-effect-free: class present, endpoint configured and an API
	 * key resolving. Performs no network request — live reachability is
	 * reported from the cached connectivity transient in get_health_status().
	 *
	 * @inheritDoc
	 */
	public function is_available() {
		$client = $this->get_client();
		if ( ! $client ) {
			return false;
		}

		$settings = $this->get_settings();
		$endpoint = isset( $settings['unsloth_endpoint_url'] ) ? trim( (string) $settings['unsloth_endpoint_url'] ) : '';

		if ( '' === $endpoint ) {
			return false;
		}

		return '' !== trim( (string) $client->get_api_key() );
	}

	/**
	 * Get backend requirements list.
	 *
	 * @inheritDoc
	 */
	public function get_requirements() {
		$settings = $this->get_settings();
		$client   = $this->get_client();
		$endpoint = isset( $settings['unsloth_endpoint_url'] ) ? trim( (string) $settings['unsloth_endpoint_url'] ) : '';
		$model    = isset( $settings['unsloth_model'] ) ? trim( (string) $settings['unsloth_model'] ) : '';
		$has_key  = $client ? ( '' !== trim( (string) $client->get_api_key() ) ) : false;

		return array(
			'client'   => array(
				'label'  => __( 'Unsloth provider client available', 'nvoos-embedded' ),
				'status' => null !== $client,
				'note'   => null !== $client
					? __( 'The base plugin Unsloth client is loaded.', 'nvoos-embedded' )
					: __( 'The base plugin does not expose WP_MCP_AI_Unsloth_Client. Update NV oOS.', 'nvoos-embedded' ),
			),
			'endpoint' => array(
				'label'  => __( 'Unsloth endpoint URL configured', 'nvoos-embedded' ),
				'status' => '' !== $endpoint,
				'note'   => '' !== $endpoint
					? sprintf(
						/* translators: %s: configured Unsloth endpoint URL. */
						__( 'Endpoint: %s', 'nvoos-embedded' ),
						$endpoint
					)
					: __( 'Configure the endpoint URL under Providers → Unsloth (Local AI), e.g. http://127.0.0.1:8888.', 'nvoos-embedded' ),
			),
			'api_key'  => array(
				'label'  => __( 'Unsloth API key configured', 'nvoos-embedded' ),
				'status' => $has_key,
				'note'   => $has_key
					? __( 'An API key resolves from settings or the UNSLOTH_API_KEY environment variable/constant.', 'nvoos-embedded' )
					: __( 'Create a key (sk-unsloth-…) in Unsloth → Settings → API and save it under Providers → Unsloth (Local AI), or set UNSLOTH_API_KEY.', 'nvoos-embedded' ),
			),
			'model'    => array(
				'label'  => __( 'Unsloth model configured (optional)', 'nvoos-embedded' ),
				'status' => true,
				'note'   => '' !== $model
					? sprintf(
						/* translators: %s: configured Unsloth model id. */
						__( 'Configured model: %s', 'nvoos-embedded' ),
						$model
					)
					: __( 'No model configured; the server default model (default) is used.', 'nvoos-embedded' ),
			),
		);
	}

	/**
	 * Execute a chat completion via the base plugin Unsloth client.
	 *
	 * @inheritDoc
	 *
	 * @param array $messages Chat messages.
	 * @param array $options  Request options.
	 * @return array|WP_Error
	 */
	public function create_chat_completion( array $messages, array $options ) {
		$client = $this->get_client();
		if ( ! $client ) {
			return new WP_Error(
				'embedded_unsloth_unavailable',
				__( 'Unsloth client is not available.', 'nvoos-embedded' )
			);
		}

		return $client->create_chat_completion( $messages, $options );
	}

	/**
	 * Get available models for this backend.
	 *
	 * Combines the configured model, `default`, and the cached Unsloth model
	 * list populated by Test Connection / Fetch Models. Does not perform
	 * blocking network calls unless an operator opts in via the
	 * `nvoos_embedded_unsloth_live_model_refresh` filter.
	 *
	 * @inheritDoc
	 */
	public function get_available_models() {
		/**
		 * Allow a short-timeout live model refresh when listing models.
		 *
		 * Default false: get_available_models() reads the cached transient only
		 * so page loads and abilities never block on a network request.
		 *
		 * @since 0.2.0
		 *
		 * @param bool $refresh Whether to refresh the cached model list.
		 */
		if ( apply_filters( 'nvoos_embedded_unsloth_live_model_refresh', false ) ) {
			$client = $this->get_client();
			if ( $client ) {
				$client->list_models( true );
			}
		}

		$settings   = $this->get_settings();
		$configured = isset( $settings['unsloth_model'] ) ? trim( (string) $settings['unsloth_model'] ) : '';
		$models     = array();

		if ( '' !== $configured ) {
			$models[ $configured ] = $this->build_model_definition( $configured, $configured, false );
		}

		$cached  = get_transient( self::MODEL_CACHE_TRANSIENT );
		$entries = array();

		if ( is_array( $cached ) ) {
			if ( isset( $cached['models'] ) && is_array( $cached['models'] ) ) {
				$entries = $cached['models'];
			} elseif ( array_values( $cached ) === $cached ) {
				$entries = $cached;
			}
		}

		foreach ( $entries as $entry ) {
			if ( is_string( $entry ) && '' !== trim( $entry ) ) {
				$id     = trim( $entry );
				$loaded = false;
			} elseif ( is_array( $entry ) && isset( $entry['id'] ) && is_string( $entry['id'] ) && '' !== trim( $entry['id'] ) ) {
				$id     = trim( $entry['id'] );
				$loaded = ! empty( $entry['loaded'] );
			} else {
				continue;
			}

			$definition = $this->build_model_definition( $id, $configured, $loaded );

			if ( isset( $models[ $id ] ) ) {
				$models[ $id ]['loaded'] = $definition['loaded'];
				continue;
			}

			$models[ $id ] = $definition;
		}

		if ( ! isset( $models['default'] ) ) {
			$models['default'] = $this->build_model_definition( 'default', $configured, false );
		}

		return $models;
	}

	/**
	 * Get health status for WordPress Site Health integration.
	 *
	 * Evaluates static configuration and the last cached connectivity result;
	 * never performs HTTP, so it is safe to call on Site Health screens.
	 *
	 * @inheritDoc
	 */
	public function get_health_status() {
		$requirements = $this->get_requirements();
		$all_ok       = true;

		foreach ( $requirements as $requirement ) {
			if ( empty( $requirement['status'] ) ) {
				$all_ok = false;
				break;
			}
		}

		$connectivity      = get_transient( self::CONNECTIVITY_TRANSIENT );
		$connectivity_note = '';

		if ( is_array( $connectivity ) ) {
			if ( ! empty( $connectivity['ok'] ) ) {
				$count             = isset( $connectivity['model_count'] ) ? (int) $connectivity['model_count'] : 0;
				$connectivity_note = sprintf(
					/* translators: %d: number of models reported by the last successful connection test. */
					__( 'Last connection test succeeded with %d model(s) available.', 'nvoos-embedded' ),
					$count
				);
			} else {
				$error_code        = isset( $connectivity['error_code'] ) ? (string) $connectivity['error_code'] : '';
				$connectivity_note = '' !== $error_code
					? sprintf(
						/* translators: %s: error code from the last failed connection test. */
						__( 'Last connection test failed (%s). Run Test Connection under Providers → Unsloth (Local AI).', 'nvoos-embedded' ),
						$error_code
					)
					: __( 'Last connection test failed. Run Test Connection under Providers → Unsloth (Local AI).', 'nvoos-embedded' );
			}
		} elseif ( $all_ok ) {
			$connectivity_note = __( 'Run Test Connection under Providers → Unsloth (Local AI) to verify live reachability.', 'nvoos-embedded' );
		}

		$notes = array();
		foreach ( $requirements as $requirement ) {
			$notes[] = esc_html( $requirement['note'] );
		}
		if ( '' !== $connectivity_note ) {
			$notes[] = esc_html( $connectivity_note );
		}

		$status = $all_ok ? 'good' : 'critical';

		return array(
			'status'      => $status,
			'label'       => __( 'Unsloth Local API Backend', 'nvoos-embedded' ),
			'description' => $all_ok
				? __( 'Unsloth Local API is configured. Live reachability is reported from the last cached connection test.', 'nvoos-embedded' )
				: __( 'Unsloth Local API is not fully configured. Set the endpoint URL and API key under Providers → Unsloth (Local AI).', 'nvoos-embedded' ),
			'actions'     => sprintf(
				/* translators: %s: link to the Unsloth provider settings screen. */
				__( 'Configure the Unsloth endpoint, API key and model under <a href="%s">Providers → Unsloth (Local AI)</a>. When Unsloth is reachable beyond localhost, start it with <code>unsloth run --disable-tools</code>.', 'nvoos-embedded' ),
				esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=unsloth' ) )
			),
			'test'        => array(
				'label'       => __( 'Unsloth Local API backend configuration', 'nvoos-embedded' ),
				'status'      => $status,
				'badge'       => $all_ok ? array(
					'label' => __( 'Configured', 'nvoos-embedded' ),
					'color' => 'green',
				) : array(
					'label' => __( 'Not configured', 'nvoos-embedded' ),
					'color' => 'red',
				),
				'description' => '<ul><li>' . implode( '</li><li>', $notes ) . '</li></ul>',
				'test'        => 'nvoos_embedded_unsloth',
			),
		);
	}
}
