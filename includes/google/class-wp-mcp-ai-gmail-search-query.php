<?php
/**
 * Promotional-noise suppression for Gmail search queries.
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

/**
 * Builds the effective Gmail `q` value used by the search_gmail tools.
 *
 * Gmail's tabbed-inbox categories are indexed server-side, so excluding a
 * category keeps those messages out of the result page entirely — they never
 * consume the caller's `maxResults` budget or the per-message detail requests.
 * That makes category exclusion the cheapest first line of defence against a
 * promotional-heavy inbox.
 *
 * The default `standard` profile drops the three classic noise tabs and keeps
 * `CATEGORY_UPDATES` because that tab carries receipts, security alerts and
 * calendar invites, which frequently contain actionable mail. `strict` is
 * opt-in and also drops Updates, spam/trash, bulk senders and mail carrying an
 * unsubscribe footer. `off` sends the caller's query through unchanged, which
 * is what a deliberate promotion/newsletter search needs.
 *
 * Explicit intent wins: a positive `category:` operator in the query, or a
 * `CATEGORY_*` label id, disables the matching category exclusion so callers
 * can always ask for promotional mail directly.
 *
 * The same class translates the structured filters the assistant otherwise has
 * to compose by hand: inclusive ISO date bounds (Gmail's `after:` includes the
 * named day while `before:` excludes it, so the upper bound is shifted one day
 * out) and a sender-domain denylist.
 */
class WP_MCP_AI_Gmail_Search_Query {

	/**
	 * Highest number of sender domains accepted per call.
	 *
	 * @var int
	 */
	const MAX_EXCLUDED_DOMAINS = 20;

	/**
	 * Highest number of sender domains accepted in an allowlist.
	 *
	 * @var int
	 */
	const MAX_INCLUDED_DOMAINS = 10;

	/**
	 * Send the query through unchanged.
	 *
	 * @var string
	 */
	const MODE_OFF = 'off';

	/**
	 * Exclude the Promotions, Social and Forums categories (default).
	 *
	 * @var string
	 */
	const MODE_STANDARD = 'standard';

	/**
	 * Also exclude Updates, spam/trash, bulk senders and unsubscribe footers.
	 *
	 * @var string
	 */
	const MODE_STRICT = 'strict';

	/**
	 * Filterable site default applied when a caller omits `noise_filter`.
	 *
	 * @var string
	 */
	const DEFAULT_FILTER = 'wp_mcp_ai_search_gmail_default_noise_filter';

	/**
	 * Search the whole mailbox, i.e. Gmail's own default scope.
	 *
	 * @var string
	 */
	const SCOPE_ALL = 'all';

	/**
	 * Search the Inbox only (default).
	 *
	 * @var string
	 */
	const SCOPE_INBOX = 'inbox';

	/**
	 * Search unread Inbox mail.
	 *
	 * @var string
	 */
	const SCOPE_UNREAD = 'unread';

	/**
	 * Search Inbox mail Gmail marked important.
	 *
	 * @var string
	 */
	const SCOPE_IMPORTANT = 'important';

	/**
	 * Search Sent mail.
	 *
	 * @var string
	 */
	const SCOPE_SENT = 'sent';

	/**
	 * Search the Inbox and Sent mail together.
	 *
	 * @var string
	 */
	const SCOPE_INBOX_AND_SENT = 'inbox_and_sent';

	/**
	 * Filterable site default applied when a caller omits `scope`.
	 *
	 * @var string
	 */
	const DEFAULT_SCOPE_FILTER = 'wp_mcp_ai_search_gmail_default_scope';

	/**
	 * Supported suppression modes.
	 *
	 * @return string[]
	 */
	public static function get_modes() {
		return array( self::MODE_OFF, self::MODE_STANDARD, self::MODE_STRICT );
	}

	/**
	 * Supported mailbox scopes.
	 *
	 * @return string[]
	 */
	public static function get_scopes() {
		return array( self::SCOPE_ALL, self::SCOPE_INBOX, self::SCOPE_UNREAD, self::SCOPE_IMPORTANT, self::SCOPE_SENT, self::SCOPE_INBOX_AND_SENT );
	}

	/**
	 * Resolve a requested scope, falling back to the site default.
	 *
	 * Unknown values degrade to the default rather than failing the call, for
	 * the same reason `normalize_mode()` does: a slightly wider result set is
	 * better than a hard error mid-reasoning.
	 *
	 * @param mixed $scope Requested scope.
	 * @return string
	 */
	public static function normalize_scope( $scope ) {
		$scope = is_string( $scope ) ? strtolower( trim( $scope ) ) : '';

		if ( in_array( $scope, self::get_scopes(), true ) ) {
			return $scope;
		}

		return self::get_default_scope();
	}

	/**
	 * Site default scope, filterable per install.
	 *
	 * Defaults to the Inbox: Gmail's own search silently spans All Mail, which
	 * drags archived newsletters and long-settled threads into every result
	 * page. The Inbox is the working set an action-item review actually needs,
	 * and `scope="all"` is one argument away when a caller wants retrieval
	 * across the archive.
	 *
	 * @return string
	 */
	public static function get_default_scope() {
		$default = apply_filters( self::DEFAULT_SCOPE_FILTER, self::SCOPE_INBOX );
		$default = is_string( $default ) ? strtolower( trim( $default ) ) : '';

		return in_array( $default, self::get_scopes(), true ) ? $default : self::SCOPE_INBOX;
	}

	/**
	 * Restrict a query to a mailbox scope.
	 *
	 * A positive `in:` operator in the caller's query is explicit intent and is
	 * never overridden, so `in:sent`, `in:archive` and `in:anywhere` keep working
	 * regardless of the scope argument.
	 *
	 * @param string $query Caller-supplied Gmail query.
	 * @param mixed  $scope Requested scope.
	 * @return array {
	 *     @type string $query   Effective query.
	 *     @type string $scope   Resolved scope.
	 *     @type bool   $applied Whether a scope clause was appended.
	 *     @type string $clause  The appended clause, or ''.
	 * }
	 */
	public static function apply_scope( $query, $scope = '' ) {
		$query  = trim( (string) $query );
		$scope  = self::normalize_scope( $scope );
		$result = array(
			'query'   => $query,
			'scope'   => $scope,
			'applied' => false,
			'clause'  => '',
		);

		if ( self::SCOPE_ALL === $scope || preg_match( '/(^|\s)in:\S+/i', $query ) ) {
			return $result;
		}

		$clauses = array();

		if ( self::SCOPE_INBOX === $scope ) {
			$clauses[] = 'in:inbox';
		} elseif ( self::SCOPE_UNREAD === $scope ) {
			$clauses = array( 'in:inbox', 'is:unread' );
		} elseif ( self::SCOPE_IMPORTANT === $scope ) {
			$clauses = array( 'in:inbox', 'is:important' );
		} elseif ( self::SCOPE_SENT === $scope ) {
			$clauses[] = 'in:sent';
		} elseif ( self::SCOPE_INBOX_AND_SENT === $scope ) {
			// Replying does not archive a thread, so inbox alone already carries
			// both sides of most conversations. This scope exists for the
			// "who still owes me a reply" question, where sent mail is the point.
			$clauses[] = '(in:inbox OR in:sent)';
		}

		if ( empty( $clauses ) ) {
			return $result;
		}

		foreach ( $clauses as $clause ) {
			$query = self::append_clause( $query, $clause );
		}

		$result['query']   = $query;
		$result['applied'] = true;
		$result['clause']  = implode( ' ', $clauses );

		return $result;
	}

	/**
	 * Resolve a requested mode, falling back to the site default.
	 *
	 * An unknown value deliberately degrades to the default rather than
	 * failing the tool call: assistants sometimes pass descriptive strings
	 * such as "none" or "normal", and a noisy result is better than an error.
	 *
	 * @param mixed $mode Requested mode.
	 * @return string
	 */
	public static function normalize_mode( $mode ) {
		$mode = is_string( $mode ) ? strtolower( trim( $mode ) ) : '';

		if ( in_array( $mode, self::get_modes(), true ) ) {
			return $mode;
		}

		return self::get_default_mode();
	}

	/**
	 * Site default mode, filterable per install.
	 *
	 * @return string
	 */
	public static function get_default_mode() {
		$default = apply_filters( self::DEFAULT_FILTER, self::MODE_STANDARD );
		$default = is_string( $default ) ? strtolower( trim( $default ) ) : '';

		return in_array( $default, self::get_modes(), true ) ? $default : self::MODE_STANDARD;
	}

	/**
	 * Apply noise suppression to a Gmail query.
	 *
	 * @param string $query     Caller-supplied Gmail query.
	 * @param mixed  $mode      Requested suppression mode.
	 * @param array  $label_ids Optional Gmail label ids supplied to the API.
	 * @return array {
	 *     @type string   $query      Effective query to send to Gmail.
	 *     @type string   $mode       Resolved mode.
	 *     @type bool     $applied    Whether any clause was appended.
	 *     @type string[] $suppressed Clauses that were appended.
	 * }
	 */
	public static function apply( $query, $mode = '', $label_ids = array() ) {
		$query = trim( (string) $query );
		$mode  = self::normalize_mode( $mode );

		$result = array(
			'query'      => $query,
			'mode'       => $mode,
			'applied'    => false,
			'suppressed' => array(),
		);

		if ( self::MODE_OFF === $mode ) {
			return $result;
		}

		$explicit_categories = self::get_explicit_categories( $query, $label_ids );
		$clauses             = array();

		foreach ( self::get_exclusions( $mode ) as $clause ) {
			if ( ! self::should_add_clause( $clause, $query, $explicit_categories ) ) {
				continue;
			}

			$clauses[] = $clause;
		}

		if ( empty( $clauses ) ) {
			return $result;
		}

		$result['query']      = trim( $query . ' ' . implode( ' ', $clauses ) );
		$result['applied']    = true;
		$result['suppressed'] = $clauses;

		return $result;
	}

	/**
	 * Translate inclusive date bounds into Gmail relative clauses.
	 *
	 * Bounds accept an ISO date or a relative token (`today`, `yesterday`,
	 * `today-7d`, `-7d`). Gmail's `after:` includes the named day and `before:`
	 * excludes it, so an inclusive `date_to` becomes
	 * `before:<date_to + 1 day>`. That makes "past 7 days, not including
	 * today" map to an exact window without the caller doing date arithmetic.
	 *
	 * @param string $date_from Inclusive lower bound, or ''.
	 * @param string $date_to   Inclusive upper bound, or ''.
	 * @return array{clauses: string[], error: string}
	 */
	public static function translate_date_bounds( $date_from, $date_to ) {
		$result    = array(
			'clauses' => array(),
			'error'   => '',
		);
		$from      = trim( (string) $date_from );
		$to        = trim( (string) $date_to );
		$from_date = '' !== $from ? self::parse_date_value( $from ) : null;
		$to_date   = '' !== $to ? self::parse_date_value( $to ) : null;

		if ( '' !== $from && null === $from_date ) {
			$result['error'] = sprintf(
				/* translators: %s: supplied date value. */
				__( 'Invalid date_from "%s". Use YYYY-MM-DD, today, yesterday, today-7d, or -7d.', 'mcp-ai-wpoos' ),
				$from
			);

			return $result;
		}

		if ( '' !== $to && null === $to_date ) {
			$result['error'] = sprintf(
				/* translators: %s: supplied date value. */
				__( 'Invalid date_to "%s". Use YYYY-MM-DD, today, yesterday, today-7d, or -7d.', 'mcp-ai-wpoos' ),
				$to
			);

			return $result;
		}

		if ( $from_date && $to_date && $from_date > $to_date ) {
			$result['error'] = __( 'date_from must not be later than date_to.', 'mcp-ai-wpoos' );

			return $result;
		}

		if ( $from_date ) {
			$result['clauses'][] = 'after:' . $from_date->format( 'Y/m/d' );
		}

		if ( $to_date ) {
			$result['clauses'][] = 'before:' . $to_date->modify( '+1 day' )->format( 'Y/m/d' );
		}

		return $result;
	}

	/**
	 * Append `-from:<domain>` clauses for a sender denylist.
	 *
	 * Domains are normalized so callers can pass a bare domain, an @domain, or a
	 * full email address. Invalid entries are skipped rather than failing the
	 * call; the effective query in the tool response is the audit trail.
	 *
	 * @param string $query   Existing query.
	 * @param mixed  $domains Domain or list of domains.
	 * @return string
	 */
	public static function append_domain_exclusions( $query, $domains ) {
		if ( ! is_array( $domains ) ) {
			$domains = array( $domains );
		}

		$applied = 0;

		foreach ( $domains as $domain ) {
			if ( $applied >= self::MAX_EXCLUDED_DOMAINS ) {
				break;
			}

			$domain = self::sanitize_domain( $domain );

			if ( '' === $domain ) {
				continue;
			}

			$query = self::append_clause( $query, '-from:' . $domain );
			++$applied;
		}

		return $query;
	}

	/**
	 * Append `from:(a OR b)` clauses for a sender allowlist.
	 *
	 * Domains are normalized the same way as the denylist, so a bare domain,
	 * an @domain, or a full email address all work. Invalid entries are skipped.
	 *
	 * @param string $query   Existing query.
	 * @param mixed  $domains Domain or list of domains.
	 * @return string
	 */
	public static function append_domain_inclusions( $query, $domains ) {
		if ( ! is_array( $domains ) ) {
			$domains = array( $domains );
		}

		$clean = array();

		foreach ( $domains as $domain ) {
			if ( count( $clean ) >= self::MAX_INCLUDED_DOMAINS ) {
				break;
			}

			$domain = self::sanitize_domain( $domain );

			if ( '' !== $domain && ! in_array( $domain, $clean, true ) ) {
				$clean[] = $domain;
			}
		}

		if ( empty( $clean ) ) {
			return $query;
		}

		$clause = 1 === count( $clean ) ? 'from:' . $clean[0] : 'from:(' . implode( ' OR ', $clean ) . ')';

		return self::append_clause( $query, $clause );
	}

	/**
	 * Append a clause unless the query already contains it.
	 *
	 * @param string $query  Existing query.
	 * @param string $clause Clause to append.
	 * @return string
	 */
	public static function append_clause( $query, $clause ) {
		$query  = trim( (string) $query );
		$clause = trim( (string) $clause );

		if ( '' === $clause || self::query_has_token( $query, $clause ) ) {
			return $query;
		}

		return '' === $query ? $clause : $query . ' ' . $clause;
	}

	/**
	 * Normalize a sender domain.
	 *
	 * @param mixed $domain Bare domain, @domain, or email address.
	 * @return string Empty when the value cannot be a domain.
	 */
	public static function sanitize_domain( $domain ) {
		$domain = is_string( $domain ) ? strtolower( trim( $domain ) ) : '';

		if ( '' === $domain ) {
			return '';
		}

		$domain = preg_replace( '#^[a-z][a-z0-9+.-]*://#i', '', $domain );
		$parts  = preg_split( '/[\/?#]/', (string) $domain );
		$domain = isset( $parts[0] ) ? $parts[0] : '';

		if ( false !== strpos( $domain, '@' ) ) {
			$domain = substr( $domain, strrpos( $domain, '@' ) + 1 );
		}

		$domain = preg_replace( '/[^a-z0-9.-]/', '', $domain );
		$domain = trim( (string) $domain, '.' );

		if ( '' === $domain || strlen( $domain ) > 253 || false === strpos( $domain, '.' ) ) {
			return '';
		}

		return $domain;
	}

	/**
	 * Parse a strict ISO date.
	 *
	 * @param string $value YYYY-MM-DD.
	 * @return DateTimeImmutable|null Null when the value is not a valid ISO date.
	 */
	protected static function parse_iso_date( $value ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return null;
		}

		$date   = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new DateTimeZone( 'UTC' ) );
		$errors = DateTimeImmutable::getLastErrors();

		if ( false === $date || ( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) ) {
			return null;
		}

		return $date;
	}

	/**
	 * Resolve an ISO date or a relative token.
	 *
	 * Supported tokens: today, yesterday, tomorrow, today-7d, today+1d, -7d, +1d.
	 *
	 * @param string $value Date value.
	 * @return DateTimeImmutable|null Null when the value is not understood.
	 */
	protected static function parse_date_value( $value ) {
		$value = strtolower( trim( (string) $value ) );

		if ( '' === $value ) {
			return null;
		}

		$today = self::today_date();

		if ( 'today' === $value ) {
			return $today;
		}

		if ( 'yesterday' === $value ) {
			return $today->modify( '-1 day' );
		}

		if ( 'tomorrow' === $value ) {
			return $today->modify( '+1 day' );
		}

		if ( preg_match( '/^today([+-]\d{1,3})d$/', $value, $match ) ) {
			return $today->modify( $match[1] . ' day' );
		}

		if ( preg_match( '/^([+-]\d{1,3})d$/', $value, $match ) ) {
			return $today->modify( $match[1] . ' day' );
		}

		return self::parse_iso_date( $value );
	}

	/**
	 * Today's date in the site timezone, as a UTC-midnight date object.
	 *
	 * @return DateTimeImmutable
	 */
	protected static function today_date() {
		$today = function_exists( 'current_time' ) ? (string) current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$date  = DateTimeImmutable::createFromFormat( '!Y-m-d', $today, new DateTimeZone( 'UTC' ) );

		return false === $date ? new DateTimeImmutable( 'today', new DateTimeZone( 'UTC' ) ) : $date;
	}

	/**
	 * Exclusions for a mode, in append order.
	 *
	 * `-unsubscribe` is a free-text exclusion, not a dedicated operator: Gmail
	 * indexes the unsubscribe footer, so this drops most bulk mail. It is kept
	 * in `strict` only because it can also match a genuine "please unsubscribe
	 * me" request, which is an action item worth surfacing under `standard`.
	 *
	 * @param string $mode Resolved mode.
	 * @return string[]
	 */
	protected static function get_exclusions( $mode ) {
		$standard = array(
			'-category:promotions',
			'-category:social',
			'-category:forums',
		);

		if ( self::MODE_STANDARD === $mode ) {
			return $standard;
		}

		if ( self::MODE_STRICT === $mode ) {
			return array_merge(
				$standard,
				array(
					'-category:updates',
					'-in:spam',
					'-in:trash',
					'-unsubscribe',
					'-from:(noreply OR no-reply OR donotreply)',
				)
			);
		}

		return array();
	}

	/**
	 * Categories the caller explicitly asked for.
	 *
	 * A positive `category:` operator or a `CATEGORY_*` label id is treated as
	 * intent, so the matching negative clause is not appended. Negative
	 * `-category:` operators are not intent and are ignored here.
	 *
	 * @param string $query     Caller query.
	 * @param array  $label_ids Optional label ids.
	 * @return string[] Lower-case category names.
	 */
	protected static function get_explicit_categories( $query, $label_ids ) {
		$categories = array();

		if ( preg_match_all( '/(^|\s)(-?)\s*category\s*:\s*([a-z_]+)/i', $query, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				if ( '-' !== $match[2] ) {
					$categories[] = strtolower( $match[3] );
				}
			}
		}

		foreach ( (array) $label_ids as $label_id ) {
			$label_id = strtoupper( trim( (string) $label_id ) );

			if ( 0 === strpos( $label_id, 'CATEGORY_' ) ) {
				$categories[] = strtolower( substr( $label_id, strlen( 'CATEGORY_' ) ) );
			}
		}

		return array_values( array_unique( $categories ) );
	}

	/**
	 * Decide whether a clause should be appended.
	 *
	 * @param string   $clause              Clause to consider.
	 * @param string   $query               Caller query.
	 * @param string[] $explicit_categories Categories the caller asked for.
	 * @return bool
	 */
	protected static function should_add_clause( $clause, $query, $explicit_categories ) {
		$category = self::get_clause_category( $clause );

		if ( '' !== $category && in_array( $category, $explicit_categories, true ) ) {
			return false;
		}

		// `-in:spam`/`-in:trash` only bite when the caller widened the search.
		// Without `in:anywhere` Gmail already omits both, so skip the noise.
		if ( in_array( $clause, array( '-in:spam', '-in:trash' ), true ) && ! self::query_has_token( $query, 'in:anywhere' ) ) {
			return false;
		}

		return ! self::query_has_token( $query, $clause );
	}

	/**
	 * Extract the category name from a `-category:<name>` clause.
	 *
	 * @param string $clause Clause.
	 * @return string
	 */
	protected static function get_clause_category( $clause ) {
		if ( preg_match( '/^-category:([a-z_]+)$/i', $clause, $match ) ) {
			return strtolower( $match[1] );
		}

		return '';
	}

	/**
	 * Whether a query already contains a token.
	 *
	 * Clauses can contain spaces and parentheses, so match the whole clause
	 * surrounded by whitespace rather than doing a bare substring search.
	 *
	 * @param string $query  Query.
	 * @param string $needle Token to look for.
	 * @return bool
	 */
	protected static function query_has_token( $query, $needle ) {
		$pattern = '/(^|\s)' . preg_quote( $needle, '/' ) . '(?=\s|$)/i';

		return (bool) preg_match( $pattern, $query );
	}
}
