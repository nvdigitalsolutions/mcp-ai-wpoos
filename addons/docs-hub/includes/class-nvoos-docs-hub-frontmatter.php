<?php
/**
 * NV oOS Docs Hub — Frontmatter v2 parser and normalizer.
 *
 * Parses a YAML-subset frontmatter block (no external dependency, no eval,
 * no unserialize) and normalizes it into the schema-v2 metadata contract
 * documented in docs/metadata-schema.md.
 *
 * Supported YAML subset:
 *   - UTF-8 BOM tolerance and CRLF/LF line endings.
 *   - `key: value` scalars; single/double-quoted strings (quotes may
 *     contain colons and inline `#` characters).
 *   - Booleans, null, integers, floats.
 *   - Inline flow arrays `[a, b]` and indented block lists `- item`.
 *   - Indented nested maps up to depth 3 (used by `verification`,
 *     `metadata`, `structuredData`).
 *   - `#` comment lines and trailing comments preceded by whitespace.
 *
 * Limits (malformed or oversized input never fatals):
 *   - Frontmatter block: 32 KB; keys: 100; list items: 100; string: 8 KB;
 *     nested map depth: 3.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontmatter parser / normalizer for Docs Hub pages.
 *
 * @since 0.6.0
 */
class NV_oOS_Docs_Hub_Frontmatter {

	/**
	 * Maximum frontmatter block size in bytes.
	 *
	 * @var int
	 */
	const MAX_BLOCK_BYTES = 32768;

	/**
	 * Maximum number of top-level and nested keys parsed per document.
	 *
	 * @var int
	 */
	const MAX_KEYS = 100;

	/**
	 * Maximum number of items kept in a single list.
	 *
	 * @var int
	 */
	const MAX_LIST_ITEMS = 100;

	/**
	 * Maximum string value length in bytes.
	 *
	 * @var int
	 */
	const MAX_STRING_LENGTH = 8192;

	/**
	 * Maximum nested map depth.
	 *
	 * @var int
	 */
	const MAX_DEPTH = 3;

	/**
	 * Allowed `type` values (Diátaxis content types).
	 *
	 * @var string[]
	 */
	const TYPES = array( 'tutorial', 'how-to', 'reference', 'explanation' );

	/**
	 * Allowed `status` values.
	 *
	 * @var string[]
	 */
	const STATUSES = array( 'published', 'draft', 'deprecated' );

	/**
	 * Allowed verification status values.
	 *
	 * @var string[]
	 */
	const VERIFICATION_STATUSES = array( 'verified', 'outdated', 'expired', 'not_verified' );

	/**
	 * Canonical key order used when serializing frontmatter.
	 *
	 * Known schema-v2 keys are written first in this order; any unknown keys
	 * follow in their original insertion order.
	 *
	 * @since 0.12.0
	 * @var string[]
	 */
	const DUMP_KEY_ORDER = array(
		'title',
		'description',
		'slug',
		'order',
		'status',
		'type',
		'tags',
		'keywords',
		'audience',
		'owner',
		'sidebarTitle',
		'icon',
		'aliases',
		'related',
		'canonical',
		'hidden',
		'noindex',
		'searchable',
		'boost',
		'toc',
		'review_interval_days',
		'verification',
		'metadata',
		'structuredData',
	);

	/**
	 * Parse the frontmatter block of a Markdown document.
	 *
	 * Returns `array( 'data' => array, 'errors' => array )`. `data` holds the
	 * raw parsed values (unknown keys preserved). `errors` is a list of
	 * `array( 'code' => string, 'message' => string, 'line' => int )` entries;
	 * malformed input is reported, never thrown.
	 *
	 * @since 0.6.0
	 *
	 * @param string $content Raw Markdown document.
	 * @return array{data: array, errors: array}
	 */
	public function parse( $content ) {
		$errors = array();
		$data   = array();

		$content = (string) $content;

		// Strip UTF-8 BOM when present.
		if ( 0 === strpos( $content, "\xEF\xBB\xBF" ) ) {
			$content = substr( $content, 3 );
		}

		// Frontmatter must be the first thing in the document.
		if ( ! preg_match( '/^-{3}[ \t]*\r?\n(.*?)\r?\n-{3}[ \t]*(?:\r?\n|$)/s', $content, $matches ) ) {
			return array(
				'data'   => $data,
				'errors' => $errors,
			);
		}

		$block = $matches[1];
		if ( strlen( $block ) > self::MAX_BLOCK_BYTES ) {
			$block    = $this->cut_bytes( $block, self::MAX_BLOCK_BYTES );
			$errors[] = $this->error( 'frontmatter_too_large', 'Frontmatter block exceeded the 32 KB limit and was truncated.', 1 );
		}

		$block = str_replace( array( "\r\n", "\r" ), "\n", $block );
		$raw   = explode( "\n", $block );

		// Normalize indentation and drop blank / comment lines.
		$lines = array();
		foreach ( $raw as $i => $line ) {
			$line_no = $i + 1;

			// Detect tabs in leading indentation, coerce to spaces + report.
			if ( preg_match( '/^[ \t]+/', $line, $lead ) && false !== strpos( $lead[0], "\t" ) ) {
				$errors[] = $this->error(
					'tab_indentation',
					'Tab indentation in frontmatter was coerced to spaces.',
					$line_no
				);
				$line     = preg_replace_callback(
					'/^[ \t]+/',
					static function ( $m ) {
						return str_replace( "\t", '  ', $m[0] );
					},
					$line
				);
			}

			$trimmed = trim( $line );
			if ( '' === $trimmed || '#' === $trimmed[0] ) {
				continue;
			}

			$indent  = strlen( $line ) - strlen( ltrim( $line, ' ' ) );
			$lines[] = array(
				'indent' => $indent,
				'text'   => ltrim( $line, ' ' ),
				'line'   => $line_no,
			);
		}

		if ( empty( $lines ) ) {
			return array(
				'data'   => $data,
				'errors' => $errors,
			);
		}

		$index     = 0;
		$key_count = 0;
		$data      = $this->parse_map( $lines, $index, 0, 0, $errors, $key_count );

		return array(
			'data'   => $data,
			'errors' => $errors,
		);
	}

	/**
	 * Normalize parsed frontmatter into the schema-v2 metadata contract.
	 *
	 * Unknown keys are not included here — they stay in the raw `frontmatter`
	 * map carried by the manifest. Invalid enum values normalise to safe
	 * defaults (status → draft, searchable → true, boost → 1.0) and are
	 * reported by the lint engine, which inspects the raw values.
	 *
	 * @since 0.6.0
	 *
	 * @param array    $data Parsed frontmatter data.
	 * @param int|null $now  Optional "current time" timestamp (defaults to the
	 *                       current time through the `nvoos_docs_hub_current_time`
	 *                       filter).
	 * @return array Normalized metadata.
	 */
	public function normalize( $data, $now = null ) {
		$data = is_array( $data ) ? $data : array();
		$now  = null === $now ? (int) $this->current_time() : (int) $now;

		$owner = isset( $data['owner'] ) ? $this->to_string( $data['owner'] ) : '';

		$verification_raw = isset( $data['verification'] ) && is_array( $data['verification'] )
			? $data['verification']
			: array();

		$verification_status = isset( $verification_raw['status'] )
			? strtolower( trim( $this->to_string( $verification_raw['status'] ) ) )
			: '';
		if ( '' === $verification_status || ! in_array( $verification_status, self::VERIFICATION_STATUSES, true ) ) {
			$verification_status = 'not_verified';
		}

		$expires_raw = '';
		if ( isset( $verification_raw['expiresAt'] ) ) {
			$expires_raw = $this->to_string( $verification_raw['expiresAt'] );
		} elseif ( isset( $verification_raw['expires_at'] ) ) {
			$expires_raw = $this->to_string( $verification_raw['expires_at'] );
		}
		$expires_raw = $this->to_string( $expires_raw );
		$expires_at  = $this->parse_date( $expires_raw );

		$effective = $verification_status;
		if ( empty( $verification_raw ) ) {
			$effective = 'not_verified';
		} elseif ( null !== $expires_at && $expires_at < $now ) {
			$effective = 'expired';
		}

		$status_raw = isset( $data['status'] ) ? strtolower( trim( $this->to_string( $data['status'] ) ) ) : '';
		if ( '' === $status_raw ) {
			$status = 'published';
		} elseif ( in_array( $status_raw, self::STATUSES, true ) ) {
			$status = $status_raw;
		} else {
			// Unknown status is treated conservatively as draft (lint reports it).
			$status = 'draft';
		}

		$type_raw = isset( $data['type'] ) ? strtolower( trim( $this->to_string( $data['type'] ) ) ) : '';
		$type     = in_array( $type_raw, self::TYPES, true ) ? $type_raw : '';

		$aliases = $this->to_string_list( $data['aliases'] ?? array() );
		$legacy  = $this->to_string_list( $data['redirect_from'] ?? array() );
		$aliases = array_values( array_unique( array_merge( $aliases, $legacy ) ) );

		$boost_raw = isset( $data['boost'] ) ? $data['boost'] : null;
		$boost     = 1.0;
		if ( is_int( $boost_raw ) || is_float( $boost_raw ) || ( is_string( $boost_raw ) && is_numeric( $boost_raw ) ) ) {
			$boost = (float) $boost_raw;
			if ( $boost < 0.1 || $boost > 10 ) {
				$boost = 1.0;
			}
		}

		$interval_raw = isset( $data['review_interval_days'] ) ? $data['review_interval_days'] : null;
		$interval     = null;
		if ( is_numeric( $interval_raw ) ) {
			$interval = (int) $interval_raw;
			if ( $interval < 1 || $interval > 3650 ) {
				$interval = null;
			}
		}

		return array(
			'title'                  => isset( $data['title'] ) ? $this->to_string( $data['title'] ) : '',
			'description'            => isset( $data['description'] ) ? $this->to_string( $data['description'] ) : '',
			'slug'                   => isset( $data['slug'] ) ? $this->to_string( $data['slug'] ) : '',
			'order'                  => isset( $data['order'] ) && is_numeric( $data['order'] ) ? (int) $data['order'] : null,
			'sidebarTitle'           => isset( $data['sidebarTitle'] ) ? $this->to_string( $data['sidebarTitle'] ) : ( isset( $data['sidebar_title'] ) ? $this->to_string( $data['sidebar_title'] ) : '' ),
			'icon'                   => isset( $data['icon'] ) ? $this->to_string( $data['icon'] ) : '',
			'tags'                   => $this->to_string_list( $data['tags'] ?? array() ),
			'keywords'               => $this->to_string_list( $data['keywords'] ?? array() ),
			'type'                   => $type,
			'status'                 => $status,
			'hidden'                 => $this->to_bool( $data['hidden'] ?? false, false ),
			'noindex'                => $this->to_bool( $data['noindex'] ?? false, false ),
			'searchable'             => $this->to_bool( $data['searchable'] ?? true, true ),
			'boost'                  => $boost,
			'audience'               => array_slice( $this->to_string_list( $data['audience'] ?? array(), true ), 0, 50 ),
			'owner'                  => $owner,
			'review_interval_days'   => $interval,
			'verification'           => array(
				'status'     => $verification_status,
				'expiresAt'  => $expires_raw,
				'expires_at' => $expires_at,
				'verifiedAt' => isset( $verification_raw['verifiedAt'] ) ? $this->to_string( $verification_raw['verifiedAt'] ) : '',
				'verifiedBy' => isset( $verification_raw['verifiedBy'] ) ? max( 0, (int) $verification_raw['verifiedBy'] ) : 0,
				'owner'      => isset( $verification_raw['owner'] ) ? $this->to_string( $verification_raw['owner'] ) : $owner,
			),
			'verification_effective' => $effective,
			'metadata'               => isset( $data['metadata'] ) && is_array( $data['metadata'] ) ? $data['metadata'] : array(),
			'aliases'                => $aliases,
			'redirect_from'          => $legacy,
			'related'                => $this->to_string_list( $data['related'] ?? array() ),
			'canonical'              => isset( $data['canonical'] ) ? $this->to_string( $data['canonical'] ) : '',
			'structuredData'         => isset( $data['structuredData'] ) && is_array( $data['structuredData'] ) ? $data['structuredData'] : array(),
			'toc'                    => $this->to_bool( $data['toc'] ?? true, true ),
		);
	}

	/**
	 * Whether normalized metadata represents a publicly readable page.
	 *
	 * A page is "public" when its status is published and it carries no
	 * audience groups. Hidden pages remain directly readable (excluded from
	 * navigation only). Actual request access is enforced by
	 * NV_oOS_Docs_Hub_Visibility.
	 *
	 * @since 0.6.0
	 *
	 * @param array $meta Normalized metadata.
	 * @return bool
	 */
	public static function is_public( $meta ) {
		return isset( $meta['status'] ) && 'published' === $meta['status']
			&& empty( $meta['audience'] );
	}

	/**
	 * Whether normalized metadata is eligible for internal search.
	 *
	 * @since 0.6.0
	 *
	 * @param array $meta Normalized metadata.
	 * @return bool
	 */
	public static function is_searchable( $meta ) {
		if ( isset( $meta['status'] ) && 'published' !== $meta['status'] ) {
			return false;
		}
		if ( ! empty( $meta['hidden'] ) ) {
			return false;
		}
		return ! isset( $meta['searchable'] ) || ! empty( $meta['searchable'] );
	}

	/**
	 * Whether normalized metadata is eligible for external indexing (SEO).
	 *
	 * @since 0.6.0
	 *
	 * @param array $meta Normalized metadata.
	 * @return bool
	 */
	public static function is_indexable( $meta ) {
		if ( isset( $meta['status'] ) && 'published' !== $meta['status'] ) {
			return false;
		}
		if ( ! empty( $meta['hidden'] ) ) {
			return false;
		}
		return empty( $meta['noindex'] );
	}

	/**
	 * Parse an ISO-8601 date or datetime into a UTC timestamp.
	 *
	 * Date-only values (YYYY-MM-DD) are interpreted as the end of that day
	 * in UTC so a page does not expire at the start of its expiry date.
	 *
	 * @since 0.6.0
	 *
	 * @param string $value Date/datetime string.
	 * @return int|null UTC timestamp, or null when unparseable/empty.
	 */
	public static function parse_date( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}

		$utc = new DateTimeZone( 'UTC' );

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			$dt = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value . ' 23:59:59', $utc );
			if ( false === $dt ) {
				return null;
			}
			$errors = DateTimeImmutable::getLastErrors();
			if ( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) {
				return null;
			}
			return $dt->getTimestamp();
		}

		try {
			$dt = new DateTimeImmutable( $value, $utc );
			return $dt->getTimestamp();
		} catch ( Exception $e ) {
			return null;
		}
	}

	// ---------------------------------------------------------------------
	// Parser internals
	// ---------------------------------------------------------------------

	/**
	 * Parse a mapping at the given indentation level.
	 *
	 * @since 0.6.0
	 *
	 * @param array $lines     Normalized frontmatter lines.
	 * @param int   $index     Current line index (by reference).
	 * @param int   $indent    Indentation of this map.
	 * @param int   $depth     Nesting depth.
	 * @param array $errors    Error list (by reference).
	 * @param int   $key_count Total key counter (by reference).
	 * @return array
	 */
	private function parse_map( $lines, &$index, $indent, $depth, &$errors, &$key_count ) {
		$map   = array();
		$total = count( $lines );

		while ( $index < $total ) {
			$line = $lines[ $index ];

			if ( $line['indent'] < $indent ) {
				break;
			}
			if ( $line['indent'] > $indent ) {
				$errors[] = $this->error(
					'unexpected_indentation',
					'Unexpected indentation in frontmatter; line ignored.',
					$line['line']
				);
				++$index;
				continue;
			}

			++$index;

			if ( ! preg_match( '/^([A-Za-z_][A-Za-z0-9_-]*)\s*:\s*(.*)$/', $line['text'], $m ) ) {
				$errors[] = $this->error(
					'malformed_line',
					'Malformed frontmatter line (expected "key: value").',
					$line['line']
				);
				continue;
			}

			++$key_count;
			if ( $key_count > self::MAX_KEYS ) {
				$errors[] = $this->error(
					'max_keys_exceeded',
					'Frontmatter exceeded the 100-key limit; remaining keys were ignored.',
					$line['line']
				);
				break;
			}

			$key  = $m[1];
			$rest = trim( $m[2] );

			if ( '' === $rest ) {
				$next = $index < $total ? $lines[ $index ] : null;

				if ( $next && $next['indent'] > $indent && 0 === strpos( $next['text'], '-' ) ) {
					$map[ $key ] = $this->parse_list( $lines, $index, $next['indent'], $errors );
				} elseif ( $next && $next['indent'] > $indent ) {
					if ( $depth + 1 > self::MAX_DEPTH ) {
						$errors[] = $this->error(
							'max_depth_exceeded',
							'Frontmatter nested maps exceeded the maximum depth of 3.',
							$next['line']
						);
						while ( $index < $total && $lines[ $index ]['indent'] > $indent ) {
							++$index;
						}
						$map[ $key ] = array();
					} else {
						$map[ $key ] = $this->parse_map( $lines, $index, $next['indent'], $depth + 1, $errors, $key_count );
					}
				} else {
					$map[ $key ] = null;
				}
				continue;
			}

			// Block scalars are not supported in the YAML subset.
			if ( preg_match( '/^[|>][-+]?$/', $rest ) ) {
				$errors[] = $this->error(
					'unsupported_block_scalar',
					'Block scalars (| and >) are not supported in frontmatter.',
					$line['line']
				);
				while ( $index < $total && $lines[ $index ]['indent'] > $indent ) {
					++$index;
				}
				$map[ $key ] = '';
				continue;
			}

			$map[ $key ] = $this->parse_scalar( $rest, $line['line'], $errors );
		}

		return $map;
	}

	/**
	 * Parse an indented block list.
	 *
	 * @since 0.6.0
	 *
	 * @param array $lines  Normalized frontmatter lines.
	 * @param int   $index  Current line index (by reference).
	 * @param int   $indent List item indentation.
	 * @param array $errors Error list (by reference).
	 * @return array
	 */
	private function parse_list( $lines, &$index, $indent, &$errors ) {
		$items  = array();
		$total  = count( $lines );
		$capped = false;

		while ( $index < $total ) {
			$line = $lines[ $index ];

			if ( $line['indent'] < $indent ) {
				break;
			}
			if ( $line['indent'] > $indent ) {
				$errors[] = $this->error(
					'unexpected_indentation',
					'Unexpected indentation inside a frontmatter list.',
					$line['line']
				);
				++$index;
				continue;
			}
			if ( ! preg_match( '/^-\s*(.*)$/', $line['text'], $m ) ) {
				break;
			}

			++$index;

			if ( count( $items ) >= self::MAX_LIST_ITEMS ) {
				if ( ! $capped ) {
					$errors[] = $this->error(
						'max_list_items_exceeded',
						'Frontmatter list exceeded the 100-item limit; extra items were ignored.',
						$line['line']
					);
					$capped   = true;
				}
				continue;
			}

			$raw = trim( $m[1] );
			if ( '' === $raw ) {
				$items[] = null;
				continue;
			}

			// Mapping items inside a list are outside the supported subset.
			if ( preg_match( '/^[A-Za-z_][A-Za-z0-9_-]*\s*:\s/', $raw ) ) {
				$errors[] = $this->error(
					'unsupported_list_item',
					'Mapping items inside a list are not supported in frontmatter.',
					$line['line']
				);
				$items[]  = $raw;
				continue;
			}

			$items[] = $this->parse_scalar( $raw, $line['line'], $errors );
		}

		return $items;
	}

	/**
	 * Parse a scalar or inline flow-array value.
	 *
	 * @since 0.6.0
	 *
	 * @param string $value   Raw value string.
	 * @param int    $line_no Source line number.
	 * @param array  $errors  Error list (by reference).
	 * @return mixed
	 */
	private function parse_scalar( $value, $line_no, &$errors ) {
		$value = $this->strip_inline_comment( trim( $value ) );

		if ( '' === $value ) {
			return '';
		}

		// Inline flow array.
		if ( '[' === $value[0] ) {
			return $this->parse_flow_array( $value, $line_no, $errors );
		}

		// Double-quoted string.
		if ( '"' === $value[0] ) {
			if ( strlen( $value ) < 2 || '"' !== substr( $value, -1 ) ) {
				$errors[] = $this->error( 'unterminated_string', 'Double-quoted string is not terminated.', $line_no );
				$value    = substr( $value, 1 );
				return $this->cap_string( $value, $line_no, $errors );
			}
			$decoded = json_decode( $value, true );
			if ( is_string( $decoded ) ) {
				return $this->cap_string( $decoded, $line_no, $errors );
			}
			$inner = substr( $value, 1, -1 );
			$inner = str_replace( array( '\\"', '\\\\' ), array( '"', '\\' ), $inner );
			return $this->cap_string( $inner, $line_no, $errors );
		}

		// Single-quoted string.
		if ( "'" === $value[0] ) {
			if ( strlen( $value ) < 2 || "'" !== substr( $value, -1 ) ) {
				$errors[] = $this->error( 'unterminated_string', 'Single-quoted string is not terminated.', $line_no );
				$value    = substr( $value, 1 );
				return $this->cap_string( $value, $line_no, $errors );
			}
			$inner = substr( $value, 1, -1 );
			$inner = str_replace( "''", "'", $inner );
			return $this->cap_string( $inner, $line_no, $errors );
		}

		// Unsupported inline map.
		if ( '{' === $value[0] ) {
			$errors[] = $this->error( 'unsupported_flow_map', 'Inline maps ({...}) are not supported in frontmatter.', $line_no );
			return $this->cap_string( $value, $line_no, $errors );
		}

		$lower = strtolower( $value );
		if ( 'true' === $lower ) {
			return true;
		}
		if ( 'false' === $lower ) {
			return false;
		}
		if ( 'null' === $lower || '~' === $value ) {
			return null;
		}

		if ( preg_match( '/^[+-]?\d+$/', $value ) ) {
			return (int) $value;
		}
		if ( preg_match( '/^[+-]?(\d+\.\d*|\.\d+)([eE][+-]?\d+)?$/', $value ) ) {
			return (float) $value;
		}

		return $this->cap_string( $value, $line_no, $errors );
	}

	/**
	 * Parse an inline flow array `[a, b, "c, d"]`.
	 *
	 * @since 0.6.0
	 *
	 * @param string $value   Raw `[...]` value.
	 * @param int    $line_no Source line number.
	 * @param array  $errors  Error list (by reference).
	 * @return array
	 */
	private function parse_flow_array( $value, $line_no, &$errors ) {
		if ( ']' !== substr( $value, -1 ) ) {
			$errors[] = $this->error( 'malformed_array', 'Inline array is missing its closing bracket.', $line_no );
			return array();
		}

		$inner = trim( substr( $value, 1, -1 ) );
		if ( '' === $inner ) {
			return array();
		}

		$items  = array();
		$buf    = '';
		$quote  = null;
		$esc    = false;
		$capped = false;
		$len    = strlen( $inner );

		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $inner[ $i ];

			if ( null !== $quote ) {
				$buf .= $ch;
				if ( $esc ) {
					$esc = false;
				} elseif ( '\\' === $ch && '"' === $quote ) {
					$esc = true;
				} elseif ( $ch === $quote ) {
					$quote = null;
				}
				continue;
			}

			if ( '"' === $ch || "'" === $ch ) {
				$quote = $ch;
				$buf  .= $ch;
				continue;
			}

			if ( ',' === $ch ) {
				$this->push_flow_item( $items, $buf, $line_no, $errors, $capped );
				$buf = '';
				continue;
			}

			$buf .= $ch;
		}

		if ( null !== $quote ) {
			$errors[] = $this->error( 'unterminated_string', 'Quoted string inside inline array is not terminated.', $line_no );
		}

		$this->push_flow_item( $items, $buf, $line_no, $errors, $capped );

		return $items;
	}

	/**
	 * Append one parsed item to a flow array, enforcing the list cap.
	 *
	 * @since 0.6.0
	 *
	 * @param array  $items  Items (by reference).
	 * @param string $raw    Raw item text.
	 * @param int    $line_no Source line number.
	 * @param array  $errors Error list (by reference).
	 * @param bool   $capped Whether the cap error was already reported.
	 * @return void
	 */
	private function push_flow_item( &$items, $raw, $line_no, &$errors, &$capped ) {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return;
		}
		if ( count( $items ) >= self::MAX_LIST_ITEMS ) {
			if ( ! $capped ) {
				$errors[] = $this->error(
					'max_list_items_exceeded',
					'Frontmatter list exceeded the 100-item limit; extra items were ignored.',
					$line_no
				);
				$capped   = true;
			}
			return;
		}
		if ( '{' === $raw[0] || '[' === $raw[0] ) {
			$errors[] = $this->error( 'unsupported_flow_map', 'Nested inline maps/arrays are not supported in frontmatter.', $line_no );
		}
		$items[] = $this->parse_scalar( $raw, $line_no, $errors );
	}

	/**
	 * Strip a trailing `# comment` that is preceded by whitespace and not quoted.
	 *
	 * @since 0.6.0
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function strip_inline_comment( $value ) {
		$quote = null;
		$esc   = false;
		$len   = strlen( $value );

		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $value[ $i ];

			if ( null !== $quote ) {
				if ( $esc ) {
					$esc = false;
				} elseif ( '\\' === $ch && '"' === $quote ) {
					$esc = true;
				} elseif ( $ch === $quote ) {
					$quote = null;
				}
				continue;
			}

			if ( '"' === $ch || "'" === $ch ) {
				$quote = $ch;
				continue;
			}

			if ( '#' === $ch && ( 0 === $i || ' ' === $value[ $i - 1 ] || "\t" === $value[ $i - 1 ] ) ) {
				return rtrim( substr( $value, 0, $i ) );
			}
		}

		return $value;
	}

	/**
	 * Truncate a string to the byte cap, recording an error.
	 *
	 * @since 0.6.0
	 *
	 * @param string $value   String value.
	 * @param int    $line_no Source line number.
	 * @param array  $errors  Error list (by reference).
	 * @return string
	 */
	private function cap_string( $value, $line_no, &$errors ) {
		$value = (string) $value;
		if ( strlen( $value ) <= self::MAX_STRING_LENGTH ) {
			return $value;
		}
		$errors[] = $this->error(
			'value_truncated',
			'Frontmatter string value exceeded the 8 KB limit and was truncated.',
			$line_no
		);
		return $this->cut_bytes( $value, self::MAX_STRING_LENGTH );
	}

	/**
	 * Cut a string to at most N bytes without splitting a UTF-8 character.
	 *
	 * @since 0.6.0
	 *
	 * @param string $value String value.
	 * @param int    $bytes Maximum bytes.
	 * @return string
	 */
	private function cut_bytes( $value, $bytes ) {
		if ( function_exists( 'mb_strcut' ) ) {
			return mb_strcut( $value, 0, $bytes, 'UTF-8' );
		}
		return substr( $value, 0, $bytes );
	}

	/**
	 * Build an error entry.
	 *
	 * @since 0.6.0
	 *
	 * @param string $code    Machine-readable code.
	 * @param string $message Human-readable message.
	 * @param int    $line    Source line number (1-based within the block).
	 * @return array
	 */
	private function error( $code, $message, $line ) {
		return array(
			'code'    => $code,
			'message' => $message,
			'line'    => (int) $line,
		);
	}

	// ---------------------------------------------------------------------
	// Normalization helpers
	// ---------------------------------------------------------------------

	/**
	 * Current time, filterable for deterministic tests.
	 *
	 * @since 0.6.0
	 *
	 * @return int
	 */
	private function current_time() {
		return (int) apply_filters( 'nvoos_docs_hub_current_time', time() );
	}

	/**
	 * Coerce a scalar to a sanitized string.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private function to_string( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}
		$value = (string) $value;
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $value );
		}
		return trim( strip_tags( $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- fallback when WordPress is not loaded.
	}

	/**
	 * Coerce a value to a list of sanitized strings.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value      Raw value (array or scalar).
	 * @param bool  $lowercase  Whether to lowercase the items.
	 * @return string[]
	 */
	private function to_string_list( $value, $lowercase = false ) {
		if ( is_string( $value ) || is_numeric( $value ) ) {
			$value = array( $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();
		foreach ( $value as $item ) {
			if ( is_array( $item ) || is_object( $item ) ) {
				continue;
			}
			$item = trim( $this->to_string( $item ) );
			if ( '' === $item ) {
				continue;
			}
			if ( $lowercase ) {
				$item = function_exists( 'mb_strtolower' ) ? mb_strtolower( $item, 'UTF-8' ) : strtolower( $item );
			}
			$out[] = $item;
			if ( count( $out ) >= self::MAX_LIST_ITEMS ) {
				break;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Coerce a value to a boolean.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value   Raw value.
	 * @param bool  $default Default when not a recognized boolean.
	 * @return bool
	 */
	private function to_bool( $value, $default ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- Boolean default fallback.
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			$lower = strtolower( trim( $value ) );
			if ( 'true' === $lower || '1' === $lower || 'yes' === $lower ) {
				return true;
			}
			if ( 'false' === $lower || '0' === $lower || 'no' === $lower ) {
				return false;
			}
			return $default;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return (bool) $value;
		}
		return $default;
	}

	// Serialization (editor write path, 0.12.0).

	/**
	 * Serialize frontmatter data to a deterministic YAML-subset string.
	 *
	 * The output is the inner body of the frontmatter block (without the
	 * opening/closing `---` fences) and round-trips through parse(): keys are
	 * emitted in DUMP_KEY_ORDER followed by unknown keys in insertion order,
	 * strings are JSON-encoded (the parser decodes double-quoted JSON strings)
	 * or written bare when unambiguous, lists use indented `- item` lines and
	 * nested maps are indented by two spaces (depth capped at MAX_DEPTH).
	 * Objects, resources and nested values deeper than the parser supports are
	 * omitted rather than producing invalid YAML.
	 *
	 * @since 0.12.0
	 *
	 * @param array $data Raw frontmatter data.
	 * @return string Serialized YAML lines ending with a newline, or '' when empty.
	 */
	public function dump( $data ) {
		$data  = is_array( $data ) ? $data : array();
		$lines = $this->dump_map( $data, 0, 0 );
		return empty( $lines ) ? '' : implode( "\n", $lines ) . "\n";
	}

	/**
	 * Serialize a map at an indentation level.
	 *
	 * @since 0.12.0
	 *
	 * @param array $map    Map to serialize.
	 * @param int   $indent Current indentation (spaces).
	 * @param int   $depth  Current nesting depth (top-level map = 0).
	 * @return string[] Output lines (no trailing newlines).
	 */
	private function dump_map( $map, $indent, $depth ) {
		$lines = array();
		$pad   = str_repeat( ' ', $indent );

		foreach ( $this->dump_ordered_keys( $map, $depth ) as $key ) {
			if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_-]*$/', (string) $key ) ) {
				continue;
			}
			$value = $map[ $key ];

			if ( is_array( $value ) ) {
				if ( empty( $value ) ) {
					$lines[] = $pad . $key . ': []';
					continue;
				}

				if ( $this->is_list_array( $value ) ) {
					$item_lines = array();
					foreach ( $value as $item ) {
						if ( count( $item_lines ) >= self::MAX_LIST_ITEMS ) {
							break;
						}
						if ( is_array( $item ) || is_object( $item ) || is_resource( $item ) ) {
							continue;
						}
						$scalar = $this->dump_scalar( $item );
						if ( null === $scalar ) {
							continue;
						}
						$item_lines[] = $pad . '  - ' . $scalar;
					}
					if ( empty( $item_lines ) ) {
						$lines[] = $pad . $key . ': []';
					} else {
						$lines[] = $pad . $key . ':';
						foreach ( $item_lines as $item_line ) {
							$lines[] = $item_line;
						}
					}
					continue;
				}

				if ( $depth >= self::MAX_DEPTH ) {
					continue;
				}
				$child = $this->dump_map( $value, $indent + 2, $depth + 1 );
				if ( empty( $child ) ) {
					$lines[] = $pad . $key . ': []';
					continue;
				}
				$lines[] = $pad . $key . ':';
				foreach ( $child as $child_line ) {
					$lines[] = $child_line;
				}
				continue;
			}

			$scalar = $this->dump_scalar( $value );
			if ( null === $scalar ) {
				continue;
			}
			$lines[] = $pad . $key . ': ' . $scalar;
		}

		return $lines;
	}

	/**
	 * Key order for a map at a depth.
	 *
	 * @since 0.12.0
	 *
	 * @param array $map   Map.
	 * @param int   $depth Depth.
	 * @return string[]
	 */
	private function dump_ordered_keys( $map, $depth ) {
		$keys = array_map( 'strval', array_keys( $map ) );
		if ( 0 !== $depth ) {
			return $keys;
		}
		$ordered = array();
		foreach ( self::DUMP_KEY_ORDER as $known ) {
			if ( array_key_exists( $known, $map ) ) {
				$ordered[] = $known;
			}
		}
		foreach ( $keys as $key ) {
			if ( ! in_array( $key, $ordered, true ) ) {
				$ordered[] = $key;
			}
		}
		return $ordered;
	}

	/**
	 * Whether an array is a sequential (list) array.
	 *
	 * @since 0.12.0
	 *
	 * @param array $value Array.
	 * @return bool
	 */
	private function is_list_array( $value ) {
		if ( array() === $value ) {
			return true;
		}
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Serialize a scalar value.
	 *
	 * @since 0.12.0
	 *
	 * @param mixed $value Scalar value.
	 * @return string|null Serialized value, or null when the value is unsupported.
	 */
	private function dump_scalar( $value ) {
		if ( is_object( $value ) || is_resource( $value ) ) {
			return null;
		}
		if ( null === $value ) {
			return 'null';
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		if ( is_float( $value ) ) {
			if ( is_nan( $value ) || is_infinite( $value ) ) {
				return 'null';
			}
			$encoded = (string) $value; // phpcs:ignore WordPress.WP.AlternativeFunctions -- locale-independent since PHP 8.0.
			if ( false === strpos( $encoded, '.' ) && false === stripos( $encoded, 'e' ) ) {
				$encoded .= '.0';
			}
			return $encoded;
		}

		$string = (string) $value;
		if ( function_exists( 'wp_check_invalid_utf8' ) ) {
			$string = wp_check_invalid_utf8( $string, true );
		}
		$string = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $string );

		if ( $this->is_plain_safe_string( $string ) ) {
			return $string;
		}

		if ( function_exists( 'wp_json_encode' ) ) {
			$json = wp_json_encode( $string, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fallback when wp_json_encode is unavailable.
			$json = json_encode( $string, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		return is_string( $json ) ? $json : '""';
	}

	/**
	 * Whether a string can be written unquoted and still round-trip.
	 *
	 * @since 0.12.0
	 *
	 * @param string $string String value.
	 * @return bool
	 */
	private function is_plain_safe_string( $string ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.stringFound -- String value under test.
		if ( '' === $string || strlen( $string ) !== strlen( trim( $string ) ) ) {
			return false;
		}
		if ( preg_match( '/\r|\n|\t/', $string ) ) {
			return false;
		}
		if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9 _.,()\/&\'\-]*$/', $string ) ) {
			return false;
		}
		$lower = strtolower( $string );
		if ( in_array( $lower, array( 'true', 'false', 'null' ), true ) ) {
			return false;
		}
		if ( is_numeric( $string ) ) {
			return false;
		}
		if ( false !== strpos( $string, ' #' ) || false !== strpos( $string, '\t#' ) ) {
			return false;
		}
		return true;
	}
}
