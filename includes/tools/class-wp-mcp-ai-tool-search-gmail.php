<?php
/**
 * Tool that searches Gmail messages using stored OAuth credentials.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WP_MCP_AI_PATH . 'includes/interfaces/interface-wp-mcp-ai-tool.php';
require_once WP_MCP_AI_PATH . 'includes/admin/class-wp-mcp-ai-admin-settings.php';
require_once WP_MCP_AI_PATH . 'includes/google/class-wp-mcp-ai-gmail-search-query.php';
require_once WP_MCP_AI_PATH . 'includes/tools/trait-wp-mcp-ai-tool-chat-response.php';

/**
 * Provides an assistant tool for searching Gmail messages via the Gmail REST API.
 */
class WP_MCP_AI_Tool_Search_Gmail implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {
	use WP_MCP_AI_Tool_Chat_Response;

	const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
	const GMAIL_API_BASE = 'https://gmail.googleapis.com/gmail/v1';

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'search_gmail';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Search Gmail Messages', 'mcp-ai-wpoos' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Searches the configured Gmail inbox and returns recent matches, including sender, subject, and snippets. Promotional noise (the Promotions, Social and Forums categories) is excluded by default; use noise_filter "strict" for a cleaner inbox digest or "off" to search promotions and newsletters.', 'mcp-ai-wpoos' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Locating recent Gmail messages with web-interface query syntax, optional label filters, and structured date bounds.', 'mcp-ai-wpoos' ),
			'when_not_to_use' => __( 'File storage search; use search_drive for Drive files and search_attachments to list message attachments.', 'mcp-ai-wpoos' ),
			'related_tools'   => array( 'search_drive', 'send_group_email' ),
			'notes'           => __( 'Cap output with max_results. scope defaults to "inbox" so archived mail and settled threads do not pad the page; pass scope="all" when retrieving from the archive. noise_filter defaults to "standard" (excludes Promotions/Social/Forums); set it to "off" when deliberately searching promotional mail. Prefer date_from/date_to (or today-7d / yesterday) over hand-written after:/before: so the inclusive window is not off by a day.', 'mcp-ai-wpoos' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'connection_id'   => array(
					'type'        => 'string',
					'description' => __( 'Optional Gmail connection ID from Remote Sites. If not provided, uses settings-based credentials.', 'mcp-ai-wpoos' ),
				),
				'query'           => array(
					'type'        => 'string',
					'description' => __( 'Gmail search query string. Supports the same syntax as the Gmail web interface. May be empty when scope, date_from/date_to or the domain filters already describe the search — an empty query with the default scope returns recent inbox mail.', 'mcp-ai-wpoos' ),
				),
				'noise_filter'    => array(
					'type'        => 'string',
					'enum'        => array( 'standard', 'strict', 'off' ),
					'description' => __( 'Promotional-noise suppression applied to the query. "standard" (default) excludes the Promotions, Social and Forums Gmail categories; "strict" also excludes Updates, spam/trash, bulk senders and messages with an unsubscribe footer; "off" sends the query unchanged. Use "off" when the user explicitly wants promotional mail or newsletters.', 'mcp-ai-wpoos' ),
					'default'     => 'standard',
				),
				'scope'           => array(
					'type'        => 'string',
					'enum'        => array( 'inbox', 'unread', 'important', 'sent', 'inbox_and_sent', 'all' ),
					'description' => __( 'Mailbox scope. "inbox" (default) restricts to in:inbox so archived mail and settled threads do not pad the result page; "unread" adds is:unread; "important" adds is:important; "sent" searches in:sent; "inbox_and_sent" searches (in:inbox OR in:sent) for reply/chase-up questions; "all" searches the whole mailbox (Gmail default). An explicit in: operator in query is never overridden.', 'mcp-ai-wpoos' ),
					'default'     => 'inbox',
				),
				'date_from'       => array(
					'type'        => 'string',
					'description' => __( 'Inclusive lower bound for the received date. Accepts YYYY-MM-DD or a relative token: today, yesterday, today-7d, -7d. Translated to Gmail after:; do not also write after:/before: in query.', 'mcp-ai-wpoos' ),
				),
				'date_to'         => array(
					'type'        => 'string',
					'description' => __( 'Inclusive upper bound for the received date. Accepts YYYY-MM-DD or a relative token: today, yesterday, today-7d, -7d. Translated to before:<date_to + 1 day> because Gmail before: excludes the named day; for "past 7 days, not including today" pass date_to=yesterday.', 'mcp-ai-wpoos' ),
				),
				'exclude_domains' => array(
					'type'        => 'array',
					'description' => __( 'Sender domains to exclude (max 20), appended as -from:<domain>. Accepts a bare domain, @domain, or full email address. Use it for a deterministic newsletter/marketing denylist instead of rewriting the query.', 'mcp-ai-wpoos' ),
					'items'       => array(
						'type' => 'string',
					),
				),
				'include_domains' => array(
					'type'        => 'array',
					'description' => __( 'Sender domains to restrict to (max 10), appended as from:(a OR b). Accepts a bare domain, @domain, or full email address. Use it to watch a known supplier/bank list in one pass.', 'mcp-ai-wpoos' ),
					'items'       => array(
						'type' => 'string',
					),
				),
				'has_attachment'  => array(
					'type'        => 'boolean',
					'description' => __( 'When true, only messages with attachments (has:attachment). Use it to enumerate the attachment queue in one pass.', 'mcp-ai-wpoos' ),
					'default'     => false,
				),
				'max_results'     => array(
					'type'        => 'integer',
					'description' => __( 'Maximum number of messages to return (1-50).', 'mcp-ai-wpoos' ),
					'minimum'     => 1,
					'maximum'     => 50,
					'default'     => 5,
				),
				'label_ids'       => array(
					'type'        => 'array',
					'description' => __( 'Optional Gmail label IDs to filter the results (for example INBOX or CATEGORY_PROMOTIONS).', 'mcp-ai-wpoos' ),
					'items'       => array(
						'type' => 'string',
					),
				),
				'page_token'      => array(
					'type'        => 'string',
					'description' => __( 'Page token returned by a previous Gmail search response to fetch the next page of results.', 'mcp-ai-wpoos' ),
				),
			),
			'required'             => array(),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context including user_id.
	 * @return array|WP_Error Tool results or error.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$user_id = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();

		// Get capability setting from admin configuration.
		$settings            = WP_MCP_AI_Admin_Settings::get_settings();
		$default_capability  = isset( $settings['search_gmail_capability'] ) ? $settings['search_gmail_capability'] : 'manage_options';
		$required_capability = apply_filters( 'wp_mcp_ai_search_gmail_capability', $default_capability, $context, $arguments, $this );

		if ( $required_capability && ( ! $user_id || ! user_can( $user_id, $required_capability ) ) ) {
			return new WP_Error( 'wp_mcp_ai_gmail_forbidden', __( 'You do not have permission to search Gmail.', 'mcp-ai-wpoos' ) );
		}

		if ( is_multisite() && $user_id && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
			return new WP_Error( 'wp_mcp_ai_gmail_wrong_site', __( 'You do not have access to this site.', 'mcp-ai-wpoos' ) );
		}

		// Check if connection_id is provided.
		$connection_id = isset( $arguments['connection_id'] ) ? sanitize_key( $arguments['connection_id'] ) : '';

		// The schema documents the fallback as "settings-based credentials";
		// assistants sometimes pass the literal string "settings" instead of
		// omitting the argument. Treat it as the settings fallback so the
		// call self-corrects instead of failing with connection_not_found.
		if ( 'settings' === $connection_id ) {
			$connection_id = '';
		}

		$client_id       = '';
		$client_secret   = '';
		$refresh_token   = '';
		$configured_user = '';

		if ( ! empty( $connection_id ) ) {
			// Load credentials from Remote Sites connection.
			if ( ! class_exists( 'WP_MCP_AI_Pro_Remote_Site_Manager' ) ) {
				require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-pro-remote-site-manager.php';
			}

			$connection = WP_MCP_AI_Pro_Remote_Site_Manager::get_connection( $connection_id );
			if ( empty( $connection ) ) {
				return new WP_Error(
					'wp_mcp_ai_gmail_connection_not_found',
					sprintf(
						/* translators: %s: connection ID. */
						__( 'Gmail connection "%s" not found. Call list_gmail_connections to see available connection IDs, or omit connection_id to use settings-based credentials.', 'mcp-ai-wpoos' ),
						$connection_id
					)
				);
			}

			if ( ! empty( $connection['connection_type'] ) && ! in_array( sanitize_key( $connection['connection_type'] ), array( 'gmail', 'google_workspace', 'email_imap' ), true ) ) {
				return new WP_Error(
					'wp_mcp_ai_gmail_wrong_connection_type',
					sprintf(
						/* translators: %s: connection type. */
						__( 'Connection "%s" is not a Gmail connection. Please use a Gmail connection type.', 'mcp-ai-wpoos' ),
						$connection['connection_type']
					)
				);
			}

			$client_id       = isset( $connection['client_id'] ) ? trim( (string) $connection['client_id'] ) : '';
			$client_secret   = isset( $connection['client_secret'] ) ? trim( (string) $connection['client_secret'] ) : '';
			$refresh_token   = isset( $connection['refresh_token'] ) ? trim( (string) $connection['refresh_token'] ) : '';
			$configured_user = isset( $connection['user_email'] ) ? trim( (string) $connection['user_email'] ) : '';

			// Decrypt encrypted fields.
			if ( ! empty( $client_secret ) ) {
				$client_secret = WP_MCP_AI_Pro_Remote_Site_Manager::decrypt_value( $client_secret );
			}
			if ( ! empty( $refresh_token ) ) {
				$refresh_token = WP_MCP_AI_Pro_Remote_Site_Manager::decrypt_value( $refresh_token );
			}
		} else {
			// Fall back to settings-based credentials for backward compatibility.
			$settings = WP_MCP_AI_Admin_Settings::get_settings();

			$client_id       = isset( $settings['gmail_client_id'] ) ? trim( (string) $settings['gmail_client_id'] ) : '';
			$client_secret   = isset( $settings['gmail_client_secret'] ) ? trim( (string) $settings['gmail_client_secret'] ) : '';
			$refresh_token   = isset( $settings['gmail_refresh_token'] ) ? trim( (string) $settings['gmail_refresh_token'] ) : '';
			$configured_user = isset( $settings['gmail_user_email'] ) ? trim( (string) $settings['gmail_user_email'] ) : '';
		}

		if ( '' === $client_id || '' === $client_secret || '' === $refresh_token ) {
			return new WP_Error(
				'wp_mcp_ai_gmail_missing_credentials',
				__( 'Gmail API credentials are not configured. Add the client ID, client secret, and refresh token either in a Gmail connection (Remote Sites) or in the NV oOS settings.', 'mcp-ai-wpoos' )
			);
		}

		$query = isset( $arguments['query'] ) ? trim( (string) $arguments['query'] ) : '';

		// An empty query is valid: scope (default inbox), the date bounds and
		// the noise filter are enough to define a search. Requiring free text
		// here made "review emails for the past 7 days" fail at the tool call.

		// Load timeout from settings.
		$settings = WP_MCP_AI_Admin_Settings::get_settings();
		$timeout  = isset( $settings['request_timeout'] ) ? max( 5, absint( $settings['request_timeout'] ) ) : 30;

		$max_results       = isset( $arguments['max_results'] ) ? absint( $arguments['max_results'] ) : 5;
		$max_results_limit = isset( $settings['search_gmail_max_results'] ) ? absint( $settings['search_gmail_max_results'] ) : 50;
		if ( $max_results < 1 ) {
			$max_results = 1;
		}
		if ( $max_results > $max_results_limit ) {
			$max_results = $max_results_limit;
		}

		$label_ids = array();
		if ( ! empty( $arguments['label_ids'] ) ) {
			if ( is_array( $arguments['label_ids'] ) ) {
				foreach ( $arguments['label_ids'] as $label ) {
					$label = trim( (string) $label );
					if ( '' !== $label ) {
						$label_ids[] = $label;
					}
				}
			} else {
				$label = trim( (string) $arguments['label_ids'] );
				if ( '' !== $label ) {
					$label_ids[] = $label;
				}
			}
		}

		// Structured filters are caller intent, not noise suppression, so they
		// apply even when noise_filter is "off".
		$date_bounds = WP_MCP_AI_Gmail_Search_Query::translate_date_bounds(
			isset( $arguments['date_from'] ) ? $arguments['date_from'] : '',
			isset( $arguments['date_to'] ) ? $arguments['date_to'] : ''
		);

		if ( '' !== $date_bounds['error'] ) {
			return new WP_Error( 'wp_mcp_ai_gmail_invalid_date', $date_bounds['error'] );
		}

		$query = trim( $query . ' ' . implode( ' ', $date_bounds['clauses'] ) );

		// Scope is intent too: Gmail searches All Mail by default, which pulls
		// archived newsletters and settled threads into every page.
		$scoped = WP_MCP_AI_Gmail_Search_Query::apply_scope(
			$query,
			isset( $arguments['scope'] ) ? $arguments['scope'] : ''
		);
		$query  = $scoped['query'];

		$query = WP_MCP_AI_Gmail_Search_Query::append_domain_exclusions(
			$query,
			isset( $arguments['exclude_domains'] ) ? $arguments['exclude_domains'] : array()
		);
		$query = WP_MCP_AI_Gmail_Search_Query::append_domain_inclusions(
			$query,
			isset( $arguments['include_domains'] ) ? $arguments['include_domains'] : array()
		);

		if ( ! empty( $arguments['has_attachment'] ) ) {
			$query = WP_MCP_AI_Gmail_Search_Query::append_clause( $query, 'has:attachment' );
		}

		// Suppress promotional noise at the server: category clauses keep the
		// excluded messages out of the result page (and out of the per-message
		// detail requests) instead of filtering them after the fact.
		$noise = WP_MCP_AI_Gmail_Search_Query::apply(
			$query,
			isset( $arguments['noise_filter'] ) ? $arguments['noise_filter'] : '',
			$label_ids
		);

		$effective_query = $noise['query'];

		$page_token = isset( $arguments['page_token'] ) ? trim( (string) $arguments['page_token'] ) : '';

		$access_token = $this->request_access_token( $client_id, $client_secret, $refresh_token, $timeout );
		if ( is_wp_error( $access_token ) ) {
			return $access_token;
		}

		$gmail_user = '' !== $configured_user ? $configured_user : 'me';

		$list_url = $this->build_messages_list_url( $gmail_user, $effective_query, $max_results, $label_ids, $page_token );

		$response = wp_remote_get(
			$list_url,
			array(
				'timeout' => $timeout,
				'headers' => array(
					'Accept'        => 'application/json',
					'Authorization' => 'Bearer ' . $access_token,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			WP_MCP_AI_Admin_Settings::log( 'Gmail search request failed.', array( 'error' => $response->get_error_message() ) );

			return new WP_Error( 'wp_mcp_ai_gmail_http_error', __( 'The Gmail search request failed.', 'mcp-ai-wpoos' ), $response );
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status_code ) {
			WP_MCP_AI_Admin_Settings::log( 'Gmail search returned unexpected status.', array( 'status' => $status_code ) );

			return new WP_Error(
				'wp_mcp_ai_gmail_http_status',
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'Gmail returned an unexpected HTTP status: %d.', 'mcp-ai-wpoos' ),
					$status_code
				),
				array(
					'status' => $status_code,
					'body'   => wp_remote_retrieve_body( $response ),
				)
			);
		}

		$body         = wp_remote_retrieve_body( $response );
		$list_payload = json_decode( $body, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $list_payload ) ) {
			WP_MCP_AI_Admin_Settings::log( 'Gmail search returned invalid JSON.', array( 'body' => $body ) );

			return new WP_Error( 'wp_mcp_ai_gmail_invalid_json', __( 'Gmail returned an invalid response.', 'mcp-ai-wpoos' ) );
		}

		$messages = array();
		if ( ! empty( $list_payload['messages'] ) && is_array( $list_payload['messages'] ) ) {
			foreach ( $list_payload['messages'] as $message_ref ) {
				if ( empty( $message_ref['id'] ) ) {
					continue;
				}

				$message_details = $this->fetch_message_details( $gmail_user, $message_ref['id'], $access_token, $timeout );
				if ( is_wp_error( $message_details ) ) {
					return $message_details;
				}

				if ( ! empty( $message_details ) ) {
					$messages[] = $message_details;
				}
			}
		}

		$result_size_estimate = isset( $list_payload['resultSizeEstimate'] ) ? absint( $list_payload['resultSizeEstimate'] ) : count( $messages );
		$next_page_token      = isset( $list_payload['nextPageToken'] ) ? (string) $list_payload['nextPageToken'] : '';

		$response = $this->format_collection_response(
			$messages,
			sprintf(
				/* translators: %d: number of matching Gmail messages. */
				_n( 'Found %d matching message.', 'Found %d matching messages.', count( $messages ), 'mcp-ai-wpoos' ),
				count( $messages )
			)
		);

		$response['result_size_estimate'] = $result_size_estimate;
		$response['next_page_token']      = $next_page_token;
		$response['has_more']             = '' !== $next_page_token;
		$response['effective_query']      = $effective_query;
		$response['scope']                = $scoped['scope'];
		$response['scope_clause']         = $scoped['clause'];
		$response['noise_filter']         = $noise['mode'];
		$response['noise_suppressed']     = $noise['suppressed'];

		if ( array() === $messages && $scoped['applied'] && WP_MCP_AI_Gmail_Search_Query::SCOPE_SENT !== $scoped['scope'] ) {
			$response['hint'] = __( 'No matches in the selected scope. Re-run with scope="all" to include archived and Sent mail before concluding the mailbox is empty.', 'mcp-ai-wpoos' );
		}

		return $response;
	}

	/**
	 * Request an access token from Google's OAuth endpoint using a stored refresh token.
	 *
	 * @param string $client_id     OAuth client ID.
	 * @param string $client_secret OAuth client secret.
	 * @param string $refresh_token Refresh token for the Gmail API.
	 * @param int    $timeout       Request timeout in seconds.
	 * @return string|WP_Error
	 */
	protected function request_access_token( $client_id, $client_secret, $refresh_token, $timeout ) {
		$response = wp_remote_post(
			self::TOKEN_ENDPOINT,
			array(
				'timeout' => $timeout,
				'body'    => array(
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
					'refresh_token' => $refresh_token,
					'grant_type'    => 'refresh_token',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			WP_MCP_AI_Admin_Settings::log( 'Gmail token request failed.', array( 'error' => $response->get_error_message() ) );

			return new WP_Error( 'wp_mcp_ai_gmail_token_error', __( 'Failed to refresh the Gmail access token.', 'mcp-ai-wpoos' ), $response );
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status_code ) {
			WP_MCP_AI_Admin_Settings::log( 'Gmail token request returned unexpected status.', array( 'status' => $status_code ) );

			return new WP_Error(
				'wp_mcp_ai_gmail_token_status',
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'The Gmail token endpoint returned an unexpected status: %d.', 'mcp-ai-wpoos' ),
					$status_code
				),
				array(
					'status' => $status_code,
					'body'   => wp_remote_retrieve_body( $response ),
				)
			);
		}

		$body    = wp_remote_retrieve_body( $response );
		$payload = json_decode( $body, true );
		if ( JSON_ERROR_NONE !== json_last_error() || empty( $payload['access_token'] ) ) {
			WP_MCP_AI_Admin_Settings::log( 'Gmail token response returned invalid JSON.', array( 'body' => $body ) );

			return new WP_Error( 'wp_mcp_ai_gmail_token_invalid', __( 'Gmail returned an invalid token response.', 'mcp-ai-wpoos' ) );
		}

		return (string) $payload['access_token'];
	}

	/**
	 * Fetch message metadata and snippets for a given Gmail message ID.
	 *
	 * @param string $user_id      Gmail user identifier (email address or "me").
	 * @param string $message_id   Gmail message ID.
	 * @param string $access_token OAuth access token.
	 * @param int    $timeout      Request timeout.
	 * @return array|WP_Error
	 */
	protected function fetch_message_details( $user_id, $message_id, $access_token, $timeout ) {
		$detail_url = sprintf( '%s/users/%s/messages/%s', self::GMAIL_API_BASE, rawurlencode( $user_id ), rawurlencode( $message_id ) );
		$detail_url = $this->append_query_string(
			$detail_url,
			array(
				'format'          => 'metadata',
				'metadataHeaders' => array( 'Subject', 'From', 'To', 'Date', 'Delivered-To' ),
				'fields'          => 'id,threadId,labelIds,snippet,internalDate,payload/headers',
			)
		);

		$response = wp_remote_get(
			$detail_url,
			array(
				'timeout' => $timeout,
				'headers' => array(
					'Accept'        => 'application/json',
					'Authorization' => 'Bearer ' . $access_token,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			WP_MCP_AI_Admin_Settings::log(
				'Gmail message detail request failed.',
				array(
					'id'    => $message_id,
					'error' => $response->get_error_message(),
				)
			);

			return new WP_Error( 'wp_mcp_ai_gmail_message_error', __( 'Failed to load Gmail message details.', 'mcp-ai-wpoos' ), $response );
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status_code ) {
			WP_MCP_AI_Admin_Settings::log(
				'Gmail message detail returned unexpected status.',
				array(
					'id'     => $message_id,
					'status' => $status_code,
				)
			);

			return new WP_Error(
				'wp_mcp_ai_gmail_message_status',
				sprintf(
					/* translators: %1$s: Gmail message ID, %2$d: HTTP status code. */
					__( 'Gmail returned an unexpected status (%2$d) while loading message %1$s.', 'mcp-ai-wpoos' ),
					$message_id,
					$status_code
				),
				array(
					'status' => $status_code,
					'body'   => wp_remote_retrieve_body( $response ),
				)
			);
		}

		$body    = wp_remote_retrieve_body( $response );
		$payload = json_decode( $body, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $payload ) ) {
			WP_MCP_AI_Admin_Settings::log(
				'Gmail message detail returned invalid JSON.',
				array(
					'id'   => $message_id,
					'body' => $body,
				)
			);

			return new WP_Error( 'wp_mcp_ai_gmail_message_invalid', __( 'Gmail returned an invalid message response.', 'mcp-ai-wpoos' ) );
		}

		$headers = isset( $payload['payload']['headers'] ) && is_array( $payload['payload']['headers'] ) ? $payload['payload']['headers'] : array();

		$subject      = $this->find_header_value( $headers, 'Subject' );
		$from         = $this->find_header_value( $headers, 'From' );
		$to           = $this->find_header_value( $headers, 'To' );
		$date         = $this->find_header_value( $headers, 'Date' );
		$delivered_to = $this->find_header_value( $headers, 'Delivered-To' );

		$timestamp = null;
		if ( isset( $payload['internalDate'] ) ) {
			$timestamp = (int) floor( absint( $payload['internalDate'] ) / 1000 );
		}

		return array(
			'id'           => isset( $payload['id'] ) ? (string) $payload['id'] : $message_id,
			'thread_id'    => isset( $payload['threadId'] ) ? (string) $payload['threadId'] : '',
			'labels'       => isset( $payload['labelIds'] ) && is_array( $payload['labelIds'] ) ? array_values( array_map( 'strval', $payload['labelIds'] ) ) : array(),
			'subject'      => (string) $subject,
			'from'         => (string) $from,
			'from_domain'  => $this->extract_from_domain( $from ),
			'to'           => (string) $to,
			'delivered_to' => (string) $delivered_to,
			'date'         => (string) $date,
			'timestamp'    => $timestamp,
			'snippet'      => isset( $payload['snippet'] ) ? (string) $payload['snippet'] : '',
			'permalink'    => sprintf( 'https://mail.google.com/mail/u/0/#all/%s', rawurlencode( isset( $payload['id'] ) ? $payload['id'] : $message_id ) ),
		);
	}

	/**
	 * Build the Gmail messages list endpoint URL with query parameters.
	 *
	 * @param string $user_id     Gmail user identifier.
	 * @param string $query       Search query.
	 * @param int    $max_results Maximum number of results to return.
	 * @param array  $label_ids   Optional label filters.
	 * @param string $page_token  Optional page token.
	 * @return string
	 */
	protected function build_messages_list_url( $user_id, $query, $max_results, $label_ids, $page_token ) {
		$base = sprintf( '%s/users/%s/messages', self::GMAIL_API_BASE, rawurlencode( $user_id ) );

		$params = array(
			'q'          => $query,
			'maxResults' => $max_results,
		);

		if ( '' !== $page_token ) {
			$params['pageToken'] = $page_token;
		}

		return $this->append_query_string( $base, array_merge( $params, array( 'labelIds' => (array) $label_ids ) ) );
	}

	/**
	 * Append query parameters to a URL, expanding list values into repeated parameters.
	 *
	 * @param string $url         Base URL.
	 * @param array  $parameters  Query parameters. Array values will be expanded into repeated keys.
	 * @return string
	 */
	protected function append_query_string( $url, $parameters ) {
		$parts = array();

		foreach ( $parameters as $key => $value ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $item ) {
					if ( null === $item || '' === $item ) {
						continue;
					}

					$parts[] = rawurlencode( $key ) . '=' . rawurlencode( $item );
				}
			} elseif ( null !== $value && '' !== $value ) {
				$parts[] = rawurlencode( $key ) . '=' . rawurlencode( $value );
			}
		}

		if ( empty( $parts ) ) {
			return $url;
		}

		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', $parts );
	}

	/**
	 * Extract the sender domain from a From header.
	 *
	 * Used as an entity signal so callers can compare the envelope sender with
	 * the vendor named in the body instead of inferring one from prose.
	 *
	 * @param string $from From header value.
	 * @return string Lower-case domain, or '' when none can be parsed.
	 */
	protected function extract_from_domain( $from ) {
		$from = trim( (string) $from );

		if ( '' === $from ) {
			return '';
		}

		if ( preg_match( '/@([A-Za-z0-9.-]+\.[A-Za-z]{2,})/', $from, $match ) ) {
			return strtolower( rtrim( $match[1], '.' ) );
		}

		return '';
	}

	/**
	 * Locate a header value within the Gmail message headers array.
	 *
	 * @param array  $headers List of header objects from the Gmail API response.
	 * @param string $name    Header name to find.
	 * @return string
	 */
	protected function find_header_value( $headers, $name ) {
		if ( empty( $headers ) || '' === $name ) {
			return '';
		}

		foreach ( $headers as $header ) {
			if ( ! is_array( $header ) ) {
				continue;
			}

			$header_name = isset( $header['name'] ) ? (string) $header['name'] : '';
			if ( 0 === strcasecmp( $header_name, $name ) ) {
				return isset( $header['value'] ) ? (string) $header['value'] : '';
			}
		}

		return '';
	}


	/**

	 * Get extended tool definition including toolkit metadata.
	 *
	 * @since 1.1.0
	 *
	 * @return array Tool definition with metadata.
	 */
	public function get_definition() {

		return array(

			'name'                  => $this->get_name(),

			'description'           => $this->get_description(),

			'toolkit'               => 'integration_external',

			'pattern_compatibility' => array( 'skill_router' ),

			'profession_tags'       => array( 'executive_assistant', 'customer_service_rep' ),

			'risk_level'            => 'info',

		);
	}


	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array(
			'pro',                  // Pro tier tool.
			'read-only',            // Only reads data, does not modify state.
			'external-api',         // Calls Gmail API.
			'network-dependent',    // Requires internet connectivity.
			'requires-capability',  // Requires user capabilities.
		);
	}
}
