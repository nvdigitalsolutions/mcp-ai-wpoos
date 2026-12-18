<?php
/**
 * NV oOS Docs Hub — Search Engine
 *
 * Full-body, heading-aware, field-weighted search with phrases, prefixes,
 * bounded typo tolerance, synonyms, boosts, filters, highlighted snippets
 * and pagination. Works on the schema v2 search bundle and degrades
 * gracefully to legacy v1 index rows.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search engine for the Docs Hub addon.
 *
 * @since 0.9.0
 */
class NV_oOS_Docs_Hub_Search {

	/**
	 * Default result limit.
	 *
	 * @var int
	 */
	const DEFAULT_LIMIT = 10;

	/**
	 * Maximum result limit.
	 *
	 * @var int
	 */
	const MAX_LIMIT = 50;

	/**
	 * Weight applied to synonym matches.
	 *
	 * @var float
	 */
	const SYNONYM_WEIGHT = 0.7;

	/**
	 * Weight applied to prefix matches.
	 *
	 * @var float
	 */
	const PREFIX_WEIGHT = 0.75;

	/**
	 * Weight applied to fuzzy matches at edit distance 1.
	 *
	 * @var float
	 */
	const FUZZY_WEIGHT_1 = 0.6;

	/**
	 * Weight applied to fuzzy matches at edit distance 2.
	 *
	 * @var float
	 */
	const FUZZY_WEIGHT_2 = 0.4;

	/**
	 * Maximum vocabulary candidates considered per fuzzy term.
	 *
	 * @var int
	 */
	const VOCAB_CAP = 500;

	/**
	 * Characters of context kept before the first match in a snippet.
	 *
	 * @var int
	 */
	const SNIPPET_RADIUS = 80;

	/**
	 * Maximum snippet length in characters.
	 *
	 * @var int
	 */
	const SNIPPET_MAX = 240;

	/**
	 * Maximum highlight ranges per result.
	 *
	 * @var int
	 */
	const MAX_HIGHLIGHTS = 50;

	/**
	 * Default field weights.
	 *
	 * @return array<string,float>
	 */
	public static function default_weights() {
		return array(
			'title'       => 10.0,
			'keywords'    => 6.0,
			'description' => 5.0,
			'headings'    => 4.0,
			'body'        => 1.0,
		);
	}

	/**
	 * Effective field weights (filterable).
	 *
	 * @return array<string,float>
	 */
	public static function get_weights() {
		$defaults = self::default_weights();
		$weights  = apply_filters( 'nvoos_docs_hub_search_weights', $defaults );
		$weights  = is_array( $weights ) ? $weights : array();

		$out = array();
		foreach ( $defaults as $field => $default ) {
			$out[ $field ] = isset( $weights[ $field ] ) ? max( 0.0, (float) $weights[ $field ] ) : $default;
		}
		return $out;
	}

	/**
	 * Effective stopword map (term => true), filterable.
	 *
	 * @return array<string,bool>
	 */
	public static function get_stopwords() {
		$defaults = array(
			'a',
			'an',
			'and',
			'are',
			'as',
			'at',
			'be',
			'been',
			'being',
			'but',
			'by',
			'can',
			'did',
			'do',
			'does',
			'for',
			'from',
			'had',
			'has',
			'have',
			'how',
			'if',
			'in',
			'into',
			'is',
			'it',
			'its',
			'me',
			'my',
			'no',
			'not',
			'of',
			'on',
			'or',
			'our',
			'so',
			'than',
			'that',
			'the',
			'their',
			'them',
			'then',
			'there',
			'these',
			'they',
			'this',
			'those',
			'to',
			'too',
			'up',
			'use',
			'using',
			'was',
			'we',
			'were',
			'what',
			'when',
			'where',
			'which',
			'who',
			'why',
			'will',
			'with',
			'would',
			'you',
			'your',
		);

		/**
		 * Filter the search stopword list.
		 *
		 * @since 0.9.0
		 *
		 * @param string[] $defaults Stopword list.
		 */
		$words = apply_filters( 'nvoos_docs_hub_search_stopwords', $defaults );
		$map   = array();
		foreach ( (array) $words as $word ) {
			$word = self::lower( trim( (string) $word ) );
			if ( '' !== $word ) {
				$map[ $word ] = true;
			}
		}
		return $map;
	}

	/**
	 * Effective synonym map (term => string[]), filterable.
	 *
	 * Reads the `search_synonyms` setting (lines of `term => a, b`) and
	 * merges it with the `nvoos_docs_hub_search_synonyms` filter.
	 *
	 * @return array<string,string[]>
	 */
	public static function get_synonyms() {
		$map      = array();
		$settings = class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ? NV_oOS_Docs_Hub_Plugin::get_settings() : array();
		if ( isset( $settings['search_synonyms'] ) && is_string( $settings['search_synonyms'] ) && '' !== trim( $settings['search_synonyms'] ) ) {
			$map = self::parse_synonyms( $settings['search_synonyms'] );
		}

		/**
		 * Filter the search synonym map.
		 *
		 * @since 0.9.0
		 *
		 * @param array<string,string[]> $map Map of term => synonym list.
		 */
		$map = apply_filters( 'nvoos_docs_hub_search_synonyms', $map );

		$out = array();
		if ( ! is_array( $map ) ) {
			return $out;
		}
		foreach ( $map as $term => $synonyms ) {
			$key = self::lower( trim( (string) $term ) );
			if ( '' === $key ) {
				continue;
			}
			if ( is_array( $synonyms ) ) {
				$list = $synonyms;
			} else {
				$list = preg_split( '/[,\s]+/', self::lower( (string) $synonyms ), -1, PREG_SPLIT_NO_EMPTY );
			}
			$clean = array();
			foreach ( (array) $list as $synonym ) {
				$synonym = self::lower( trim( (string) $synonym ) );
				if ( '' !== $synonym && $synonym !== $key ) {
					$clean[] = $synonym;
				}
			}
			if ( empty( $clean ) ) {
				continue;
			}
			if ( isset( $out[ $key ] ) ) {
				$out[ $key ] = array_values( array_unique( array_merge( $out[ $key ], $clean ) ) );
			} else {
				$out[ $key ] = array_values( array_unique( $clean ) );
			}
		}
		return $out;
	}

	/**
	 * Parse the `term => a, b` synonym textarea format into a map.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Raw textarea content.
	 * @return array<string,string[]>
	 */
	public static function parse_synonyms( $text ) {
		$map   = array();
		$lines = preg_split( '/\r\n|\r|\n/', (string) $text );
		foreach ( (array) $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || '#' === substr( $line, 0, 1 ) ) {
				continue;
			}
			$parts = preg_split( '/=>/', $line, 2 );
			if ( ! is_array( $parts ) || 2 !== count( $parts ) ) {
				continue;
			}
			$term = self::lower( trim( (string) $parts[0] ) );
			if ( '' === $term ) {
				continue;
			}
			$syns = preg_split( '/[,\s]+/', self::lower( (string) $parts[1] ), -1, PREG_SPLIT_NO_EMPTY );
			$out  = array();
			foreach ( is_array( $syns ) ? $syns : array() as $synonym ) {
				$synonym = trim( (string) $synonym );
				if ( '' !== $synonym && $synonym !== $term ) {
					$out[] = $synonym;
				}
			}
			if ( ! empty( $out ) ) {
				if ( isset( $map[ $term ] ) ) {
					$map[ $term ] = array_values( array_unique( array_merge( $map[ $term ], $out ) ) );
				} else {
					$map[ $term ] = array_values( array_unique( $out ) );
				}
			}
			if ( count( $map ) >= 200 ) {
				break;
			}
		}
		return $map;
	}

	/**
	 * Search the documentation index.
	 *
	 * @since 0.9.0
	 *
	 * @param string $query Search query.
	 * @param array  $args  Optional: limit, offset, source, tag, type, fuzzy,
	 *                      bundle/index (preloaded data), manifest.
	 * @return array{results:array,total:int,query:string,limit:int,offset:int,fallback?:bool}
	 */
	public static function search( $query, $args = array() ) {
		$args   = is_array( $args ) ? $args : array();
		$limit  = isset( $args['limit'] ) ? (int) $args['limit'] : self::DEFAULT_LIMIT;
		$limit  = max( 1, min( self::MAX_LIMIT, $limit ) );
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;

		$eval    = self::evaluate( $query, $args );
		$total   = count( $eval['records'] );
		$slice   = array_slice( $eval['records'], $offset, $limit );
		$results = array();
		foreach ( $slice as $record ) {
			$results[] = self::build_result( $record );
		}

		$response = array(
			'results' => $results,
			'total'   => $total,
			'query'   => $eval['query'],
			'limit'   => $limit,
			'offset'  => $offset,
		);
		if ( ! empty( $eval['fallback'] ) ) {
			$response['fallback'] = true;
		}
		return $response;
	}

	/**
	 * Retrieve matching chunks for retrieval-augmented generation.
	 *
	 * Returns per-chunk records: `{ slug, title, anchor, text, url, score }`.
	 *
	 * @since 0.9.0
	 *
	 * @param string $query     Search query.
	 * @param int    $limit     Maximum chunks (1-50).
	 * @param float  $threshold Minimum score.
	 * @param array  $args      Extra search arguments.
	 * @return array<int,array{slug:string,title:string,anchor:string,text:string,url:string,score:float}>
	 */
	public static function search_chunks( $query, $limit = 10, $threshold = 0.0, $args = array() ) {
		$args      = is_array( $args ) ? $args : array();
		$limit     = max( 1, min( self::MAX_LIMIT, (int) $limit ) );
		$threshold = (float) $threshold;
		$eval      = self::evaluate( $query, $args );
		$items     = array();

		foreach ( $eval['records'] as $record ) {
			$doc    = $record['doc'];
			$chunks = isset( $doc['chunks'] ) && is_array( $doc['chunks'] ) ? $doc['chunks'] : array();
			if ( empty( $chunks ) ) {
				$text = isset( $doc['excerpt'] ) ? (string) $doc['excerpt'] : '';
				if ( '' === $text ) {
					continue;
				}
				$chunks = array(
					array(
						'text'   => $text,
						'anchor' => '',
					),
				);
			}

			$hits_by_chunk = array();
			foreach ( $chunks as $index => $chunk ) {
				if ( ! is_array( $chunk ) || ! isset( $chunk['text'] ) ) {
					continue;
				}
				$ranges = self::occurrences( (string) $chunk['text'], $record['tokens'], $record['phrases'] );
				if ( ! empty( $ranges ) ) {
					$hits_by_chunk[ $index ] = count( $ranges );
				}
			}
			if ( empty( $hits_by_chunk ) ) {
				$hits_by_chunk = array( 0 => 1 );
			}
			arsort( $hits_by_chunk );

			$slug = isset( $doc['slug'] ) ? (string) $doc['slug'] : '';
			$url  = self::page_url( $slug );
			foreach ( array_keys( $hits_by_chunk ) as $index ) {
				$chunk = isset( $chunks[ $index ] ) && is_array( $chunks[ $index ] ) ? $chunks[ $index ] : array();
				$text  = isset( $chunk['text'] ) ? (string) $chunk['text'] : '';
				if ( '' === $text ) {
					continue;
				}
				$score = (float) $record['score'] + (float) $hits_by_chunk[ $index ];
				if ( $score < $threshold ) {
					continue;
				}
				$items[] = array(
					'slug'   => $slug,
					'title'  => isset( $doc['title'] ) ? (string) $doc['title'] : '',
					'anchor' => isset( $chunk['anchor'] ) ? (string) $chunk['anchor'] : '',
					'text'   => $text,
					'url'    => $url,
					'score'  => round( $score, 6 ),
				);
			}
		}

		usort(
			$items,
			static function ( $a, $b ) {
				if ( abs( $a['score'] - $b['score'] ) > 1e-9 ) {
					return $a['score'] > $b['score'] ? -1 : 1;
				}
				$cmp = strcmp( $a['slug'], $b['slug'] );
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				return strcmp( $a['anchor'], $b['anchor'] );
			}
		);

		return array_slice( $items, 0, $limit );
	}

	/**
	 * Load the search index into a normalized bundle shape.
	 *
	 * Accepts a schema v2 bundle, a legacy v1 flat list of rows, or preloaded
	 * data passed via `args['bundle']` / `args['index']`.
	 *
	 * @since 0.9.0
	 *
	 * @param array $args Search arguments.
	 * @return array{docs:array,doc_freq:array,total_docs:int}|null Null when no index exists.
	 */
	private static function load_index( $args ) {
		$raw = null;
		if ( isset( $args['bundle'] ) && is_array( $args['bundle'] ) ) {
			$raw = $args['bundle'];
		} elseif ( isset( $args['index'] ) && is_array( $args['index'] ) ) {
			$raw = $args['index'];
		} else {
			$cache  = new NV_oOS_Docs_Hub_Cache();
			$bundle = method_exists( $cache, 'get_search_bundle' ) ? $cache->get_search_bundle() : false;
			if ( is_array( $bundle ) && isset( $bundle['docs'] ) && is_array( $bundle['docs'] ) ) {
				$raw = $bundle;
			} else {
				$legacy = $cache->get_search_index();
				if ( is_array( $legacy ) ) {
					$raw = $legacy;
				}
			}
		}

		if ( ! is_array( $raw ) ) {
			return null;
		}

		// Schema v2 bundle.
		if ( isset( $raw['docs'] ) && is_array( $raw['docs'] ) ) {
			$docs = array();
			foreach ( $raw['docs'] as $doc ) {
				if ( is_array( $doc ) && isset( $doc['slug'] ) ) {
					$docs[] = $doc;
				}
			}
			return array(
				'docs'       => $docs,
				'doc_freq'   => isset( $raw['doc_freq'] ) && is_array( $raw['doc_freq'] ) ? $raw['doc_freq'] : array(),
				'total_docs' => isset( $raw['total_docs'] ) ? (int) $raw['total_docs'] : 0,
			);
		}

		// Legacy v1 flat list of rows.
		$docs = array();
		foreach ( $raw as $row ) {
			if ( is_array( $row ) && isset( $row['slug'] ) ) {
				$docs[] = $row;
			}
		}
		return array(
			'docs'       => $docs,
			'doc_freq'   => array(),
			'total_docs' => 0,
		);
	}

	/**
	 * Parse a raw query into terms and quoted phrases.
	 *
	 * @since 0.9.0
	 *
	 * @param string $query Raw query.
	 * @return array{terms:string[],phrases:array<int,array{raw:string,tokens:string[]}>}
	 */
	private static function parse_query( $query ) {
		$lower   = self::lower( (string) $query );
		$phrases = array();
		$terms   = array();

		$remainder = $lower;
		$pattern   = '/["\x{201C}\x{201D}]([^"\x{201C}\x{201D}]+)["\x{201C}\x{201D}]/u';
		if ( preg_match_all( $pattern, $lower, $matches ) ) {
			foreach ( $matches[1] as $phrase ) {
				$clean = trim( (string) preg_replace( '/\s+/u', ' ', (string) $phrase ) );
				if ( '' === $clean ) {
					continue;
				}
				$tokens = self::plain_tokens( $clean );
				if ( empty( $tokens ) ) {
					continue;
				}
				$phrases[] = array(
					'raw'    => $clean,
					'tokens' => $tokens,
				);
			}
			$remainder = (string) preg_replace( $pattern, ' ', $lower );
		}

		$stopwords = self::get_stopwords();
		foreach ( self::plain_tokens( $remainder ) as $term ) {
			if ( ! preg_match( '/[-_.]/', $term ) && isset( $stopwords[ $term ] ) ) {
				continue;
			}
			$terms[] = $term;
		}

		return array(
			'terms'   => array_values( array_unique( $terms ) ),
			'phrases' => $phrases,
		);
	}

	/**
	 * Extract simple lowercase tokens from text (no compound expansion).
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function plain_tokens( $text ) {
		$text  = self::lower( (string) $text );
		$parts = preg_split( '/[^\p{L}\p{N}_\-.]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( is_array( $parts ) ? $parts : array() as $part ) {
			$token = trim( (string) $part, '-_.' );
			if ( '' !== $token && self::char_len( $token ) <= 64 ) {
				$out[] = $token;
			}
		}
		return $out;
	}

	/**
	 * Evaluate a query against the index and return ranked records.
	 *
	 * @since 0.9.0
	 *
	 * @param string $query Query string.
	 * @param array  $args  Search arguments.
	 * @return array{query:string,records:array,fallback:bool}
	 */
	private static function evaluate( $query, $args ) {
		$query = trim( (string) $query );
		$eval  = array(
			'query'    => $query,
			'records'  => array(),
			'fallback' => false,
		);

		$parsed = self::parse_query( $query );
		if ( empty( $parsed['terms'] ) && empty( $parsed['phrases'] ) ) {
			return $eval;
		}

		$bundle = self::load_index( $args );
		if ( null === $bundle ) {
			$eval['fallback'] = true;
			return $eval;
		}

		$docs = $bundle['docs'];

		// Visibility filter applied before scoring.
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			$manifest = array_key_exists( 'manifest', $args ) ? $args['manifest'] : null;
			$docs     = NV_oOS_Docs_Hub_Visibility::filter_search_index( $docs, $manifest );
		}

		// Explicit filters.
		$source = isset( $args['source'] ) ? self::lower( trim( (string) $args['source'] ) ) : '';
		$tag    = isset( $args['tag'] ) ? self::lower( trim( (string) $args['tag'] ) ) : '';
		$type   = isset( $args['type'] ) ? self::lower( trim( (string) $args['type'] ) ) : '';
		if ( '' !== $source || '' !== $tag || '' !== $type ) {
			$filtered = array();
			foreach ( $docs as $doc ) {
				if ( '' !== $source && self::lower( (string) ( $doc['source'] ?? '' ) ) !== $source ) {
					continue;
				}
				if ( '' !== $type && self::lower( (string) ( $doc['type'] ?? '' ) ) !== $type ) {
					continue;
				}
				if ( '' !== $tag ) {
					$doc_tags = isset( $doc['tags'] ) && is_array( $doc['tags'] ) ? $doc['tags'] : array();
					$found    = false;
					foreach ( $doc_tags as $doc_tag ) {
						if ( self::lower( trim( (string) $doc_tag ) ) === $tag ) {
							$found = true;
							break;
						}
					}
					if ( ! $found ) {
						continue;
					}
				}
				$filtered[] = $doc;
			}
			$docs = $filtered;
		}

		if ( empty( $docs ) ) {
			return $eval;
		}

		// Corpus statistics for IDF.
		$doc_freq   = $bundle['doc_freq'];
		$total_docs = (int) $bundle['total_docs'];
		if ( empty( $doc_freq ) || $total_docs <= 0 ) {
			if ( class_exists( 'NV_oOS_Docs_Hub_Search_Indexer' ) ) {
				$stats = NV_oOS_Docs_Hub_Search_Indexer::compute_stats( $docs );
			} else {
				$stats = array(
					'doc_freq'   => array(),
					'total_docs' => count( $docs ),
				);
			}
			$doc_freq   = $stats['doc_freq'];
			$total_docs = max( 1, (int) $stats['total_docs'] );
		}
		$total_docs = max( 1, $total_docs );

		$weights   = self::get_weights();
		$synonyms  = self::get_synonyms();
		$fuzzy_on  = self::fuzzy_enabled( $args );
		$vocab     = $fuzzy_on ? array_keys( $doc_freq ) : array();
		$fuzzy_map = array();

		foreach ( $parsed['terms'] as $term ) {
			$fuzzy_map[ $term ] = array();
			if ( ! $fuzzy_on || self::char_len( $term ) < 4 ) {
				continue;
			}
			$tlen      = self::char_len( $term );
			$candidate = 0;
			foreach ( $vocab as $token ) {
				$token = (string) $token;
				if ( $token === $term ) {
					continue;
				}
				if ( abs( self::char_len( $token ) - $tlen ) > 2 ) {
					continue;
				}
				$distance = self::bounded_distance( $term, $token, 2 );
				if ( $distance <= 1 ) {
					$fuzzy_map[ $term ][ $token ] = self::FUZZY_WEIGHT_1;
				} elseif ( 2 === $distance ) {
					$fuzzy_map[ $term ][ $token ] = self::FUZZY_WEIGHT_2;
				} else {
					continue;
				}
				++$candidate;
				if ( $candidate >= self::VOCAB_CAP ) {
					break;
				}
			}
		}

		$records = array();
		foreach ( $docs as $doc ) {
			$title         = isset( $doc['title'] ) ? (string) $doc['title'] : '';
			$description   = isset( $doc['description'] ) ? (string) $doc['description'] : '';
			$keywords_text = self::list_text( isset( $doc['keywords'] ) ? $doc['keywords'] : array() );
			$headings_text = '';

			if ( isset( $doc['headings'] ) && is_array( $doc['headings'] ) ) {
				$pieces = array();
				foreach ( $doc['headings'] as $heading ) {
					if ( is_array( $heading ) && isset( $heading['text'] ) ) {
						$pieces[] = (string) $heading['text'];
					}
				}
				$headings_text = implode( ' ', $pieces );
			}

			$chunks   = isset( $doc['chunks'] ) && is_array( $doc['chunks'] ) ? $doc['chunks'] : array();
			$body     = '';
			$bodybits = array();
			foreach ( $chunks as $chunk ) {
				if ( is_array( $chunk ) && isset( $chunk['text'] ) ) {
					$bodybits[] = (string) $chunk['text'];
				}
			}
			if ( ! empty( $bodybits ) ) {
				$body = implode( ' ', $bodybits );
			} elseif ( isset( $doc['excerpt'] ) ) {
				$body = (string) $doc['excerpt'];
			} elseif ( isset( $doc['content'] ) ) {
				$body = (string) $doc['content'];
			}

			$field_tokens = array(
				'title'       => self::token_counts( $title ),
				'keywords'    => self::token_counts( $keywords_text ),
				'description' => self::token_counts( $description ),
				'headings'    => self::token_counts( $headings_text ),
				'body'        => self::token_counts( $body ),
			);

			$field_texts = array(
				'title'       => self::normalize_text( $title ),
				'keywords'    => self::normalize_text( $keywords_text ),
				'description' => self::normalize_text( $description ),
				'headings'    => self::normalize_text( $headings_text ),
				'body'        => self::normalize_text( $body ),
			);

			$boost        = isset( $doc['boost'] ) ? (float) $doc['boost'] : 1.0;
			$boost        = max( 0.1, min( 10.0, $boost > 0 ? $boost : 1.0 ) );
			$score_all    = 0.0;
			$token_set    = array();
			$phrase_set   = array();
			$hit_title    = false;
			$hit_headings = false;
			$hit_phrase   = false;

			// Term units.
			foreach ( $parsed['terms'] as $term ) {
				$syns    = isset( $synonyms[ $term ] ) ? $synonyms[ $term ] : array();
				$fuzzies = isset( $fuzzy_map[ $term ] ) ? $fuzzy_map[ $term ] : array();
				$tlen    = self::char_len( $term );

				foreach ( $field_tokens as $field => $counts ) {
					if ( empty( $counts ) ) {
						continue;
					}
					$matches = array();

					if ( isset( $counts[ $term ] ) ) {
						$matches[ $term ] = array( (int) $counts[ $term ], 1.0 );
					}

					if ( $tlen >= 2 ) {
						$prefix_bytes = strlen( $term );
						foreach ( $counts as $token => $tf ) {
							$token = (string) $token;
							if ( $token === $term ) {
								continue;
							}
							if ( strlen( $token ) >= $prefix_bytes && 0 === strncmp( $token, $term, $prefix_bytes ) ) {
								if ( ! isset( $matches[ $token ] ) || $matches[ $token ][1] < self::PREFIX_WEIGHT ) {
									$matches[ $token ] = array( (int) $tf, self::PREFIX_WEIGHT );
								}
							}
						}
					}

					foreach ( $fuzzies as $token => $factor ) {
						if ( isset( $counts[ $token ] ) ) {
							if ( ! isset( $matches[ $token ] ) || $matches[ $token ][1] < $factor ) {
								$matches[ $token ] = array( (int) $counts[ $token ], (float) $factor );
							}
						}
					}

					foreach ( $syns as $synonym ) {
						if ( isset( $counts[ $synonym ] ) ) {
							if ( ! isset( $matches[ $synonym ] ) || $matches[ $synonym ][1] < self::SYNONYM_WEIGHT ) {
								$matches[ $synonym ] = array( (int) $counts[ $synonym ], self::SYNONYM_WEIGHT );
							}
						}
					}

					if ( empty( $matches ) ) {
						continue;
					}

					$field_score = 0.0;
					foreach ( $matches as $token => $info ) {
						$tf                           = max( 1, (int) $info[0] );
						$df                           = isset( $doc_freq[ $token ] ) ? (int) $doc_freq[ $token ] : 0;
						$idf                          = log( 1 + $total_docs / ( 1 + $df ) );
						$field_score                 += ( 1 + log( $tf ) ) * (float) $info[1] * $idf;
						$token_set[ (string) $token ] = true;
					}

					$weight     = isset( $weights[ $field ] ) ? (float) $weights[ $field ] : 1.0;
					$score_all += $field_score * $weight * $boost;

					if ( 'title' === $field ) {
						$hit_title = true;
					} elseif ( 'headings' === $field ) {
						$hit_headings = true;
					}
				}
			}

			// Phrase units.
			foreach ( $parsed['phrases'] as $phrase ) {
				$raw = $phrase['raw'];
				if ( '' === $raw ) {
					continue;
				}
				foreach ( $field_texts as $field => $text ) {
					if ( '' === $text ) {
						continue;
					}
					if ( false === strpos( $text, $raw ) ) {
						continue;
					}
					$tf                 = max( 1, substr_count( $text, $raw ) );
					$idf                = log( 1 + $total_docs / 2 );
					$weight             = isset( $weights[ $field ] ) ? (float) $weights[ $field ] : 1.0;
					$score_all         += ( 1 + log( $tf ) ) * $idf * $weight * $boost;
					$hit_phrase         = true;
					$phrase_set[ $raw ] = true;
					foreach ( $phrase['tokens'] as $token ) {
						$token_set[ $token ] = true;
					}
					if ( 'title' === $field ) {
						$hit_title = true;
					} elseif ( 'headings' === $field ) {
						$hit_headings = true;
					}
				}
			}

			if ( $score_all <= 0.0 ) {
				continue;
			}

			if ( ! empty( $hit_title ) ) {
				$rank       = 4;
				$match_type = 'title';
			} elseif ( ! empty( $hit_phrase ) ) {
				$rank       = 3;
				$match_type = 'phrase';
			} elseif ( ! empty( $hit_headings ) ) {
				$rank       = 3;
				$match_type = 'heading';
			} else {
				$rank       = 2;
				$match_type = 'body';
			}

			$records[] = array(
				'doc'        => $doc,
				'score'      => $score_all,
				'rank'       => $rank,
				'match_type' => $match_type,
				'tokens'     => array_keys( $token_set ),
				'phrases'    => array_keys( $phrase_set ),
			);
		}

		usort(
			$records,
			static function ( $a, $b ) {
				if ( $a['rank'] !== $b['rank'] ) {
					return $a['rank'] > $b['rank'] ? -1 : 1;
				}
				if ( abs( $a['score'] - $b['score'] ) > 1e-9 ) {
					return $a['score'] > $b['score'] ? -1 : 1;
				}
				$title_cmp = strcasecmp(
					(string) ( $a['doc']['title'] ?? '' ),
					(string) ( $b['doc']['title'] ?? '' )
				);
				if ( 0 !== $title_cmp ) {
					return $title_cmp;
				}
				return strcmp( (string) ( $a['doc']['slug'] ?? '' ), (string) ( $b['doc']['slug'] ?? '' ) );
			}
		);

		$eval['records'] = $records;
		return $eval;
	}

	/**
	 * Whether typo-tolerant matching is enabled.
	 *
	 * @since 0.9.0
	 *
	 * @param array $args Search arguments.
	 * @return bool
	 */
	private static function fuzzy_enabled( $args ) {
		if ( isset( $args['fuzzy'] ) ) {
			$enabled = (bool) $args['fuzzy'];
		} else {
			$settings = class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ? NV_oOS_Docs_Hub_Plugin::get_settings() : array();
			$enabled  = isset( $settings['search_fuzzy_enabled'] ) ? (bool) $settings['search_fuzzy_enabled'] : true;
		}
		/**
		 * Filter whether fuzzy (typo-tolerant) matching is enabled.
		 *
		 * @since 0.9.0
		 *
		 * @param bool $enabled Whether fuzzy matching runs.
		 */
		return (bool) apply_filters( 'nvoos_docs_hub_search_fuzzy', $enabled );
	}

	/**
	 * Token frequency map for a text field.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Field text.
	 * @return array<string,int>
	 */
	private static function token_counts( $text ) {
		$counts = array();
		if ( '' === trim( (string) $text ) ) {
			return $counts;
		}
		if ( class_exists( 'NV_oOS_Docs_Hub_Search_Indexer' ) ) {
			$tokens = NV_oOS_Docs_Hub_Search_Indexer::tokenize( (string) $text );
		} else {
			$tokens = self::plain_tokens( (string) $text );
		}
		foreach ( $tokens as $token ) {
			$token = (string) $token;
			if ( ! isset( $counts[ $token ] ) ) {
				$counts[ $token ] = 0;
			}
			++$counts[ $token ];
		}
		return $counts;
	}

	/**
	 * Build a public result row from a scored record.
	 *
	 * @since 0.9.0
	 *
	 * @param array $record Scored record.
	 * @return array
	 */
	private static function build_result( $record ) {
		$doc     = $record['doc'];
		$slug    = isset( $doc['slug'] ) ? (string) $doc['slug'] : '';
		$snippet = self::build_snippet( $doc, $record['tokens'], $record['phrases'] );

		return array(
			'slug'        => $slug,
			'title'       => isset( $doc['title'] ) ? (string) $doc['title'] : '',
			'description' => isset( $doc['description'] ) ? (string) $doc['description'] : '',
			'snippet'     => $snippet['snippet'],
			'highlights'  => $snippet['highlights'],
			'anchor'      => $snippet['anchor'],
			'score'       => round( (float) $record['score'], 6 ),
			'match_type'  => $record['match_type'],
			'url'         => self::page_url( $slug ),
			'md_url'      => self::md_url( $slug ),
			'source'      => isset( $doc['source'] ) ? (string) $doc['source'] : '',
			'plugin_name' => isset( $doc['plugin_name'] ) ? (string) $doc['plugin_name'] : '',
			'type'        => isset( $doc['type'] ) ? (string) $doc['type'] : '',
			'excerpt'     => $snippet['snippet'],
		);
	}

	/**
	 * Choose the best chunk and build a snippet with highlight offsets.
	 *
	 * @since 0.9.0
	 *
	 * @param array    $doc     Index document.
	 * @param string[] $tokens  Matched tokens.
	 * @param string[] $phrases Matched phrases.
	 * @return array{snippet:string,highlights:array<int,array{start:int,end:int}>,anchor:string}
	 */
	private static function build_snippet( $doc, $tokens, $phrases ) {
		$chunks = array();
		if ( isset( $doc['chunks'] ) && is_array( $doc['chunks'] ) ) {
			foreach ( $doc['chunks'] as $chunk ) {
				if ( is_array( $chunk ) && isset( $chunk['text'] ) && '' !== trim( (string) $chunk['text'] ) ) {
					$chunks[] = array(
						'text'   => (string) $chunk['text'],
						'anchor' => isset( $chunk['anchor'] ) ? (string) $chunk['anchor'] : '',
					);
				}
			}
		}
		if ( empty( $chunks ) ) {
			$text = '';
			if ( isset( $doc['excerpt'] ) && '' !== trim( (string) $doc['excerpt'] ) ) {
				$text = (string) $doc['excerpt'];
			} elseif ( isset( $doc['content'] ) && '' !== trim( (string) $doc['content'] ) ) {
				$text = (string) $doc['content'];
			}
			if ( '' !== $text ) {
				$chunks[] = array(
					'text'   => $text,
					'anchor' => '',
				);
			}
		}
		if ( empty( $chunks ) && isset( $doc['description'] ) && '' !== trim( (string) $doc['description'] ) ) {
			$chunks[] = array(
				'text'   => (string) $doc['description'],
				'anchor' => '',
			);
		}
		if ( empty( $chunks ) ) {
			return array(
				'snippet'    => '',
				'highlights' => array(),
				'anchor'     => '',
			);
		}

		$best_text   = '';
		$best_anchor = '';
		$best_ranges = array();
		$best_rank   = -1;

		foreach ( $chunks as $chunk ) {
			$ranges  = self::occurrences( $chunk['text'], $tokens, $phrases );
			$covered = 0;
			foreach ( $tokens as $token ) {
				if ( '' !== (string) $token && false !== stripos( $chunk['text'], (string) $token ) ) {
					++$covered;
				}
			}
			foreach ( $phrases as $phrase ) {
				if ( '' !== (string) $phrase && false !== stripos( $chunk['text'], (string) $phrase ) ) {
					++$covered;
				}
			}
			$rank = $covered * 1000 + count( $ranges );
			if ( $rank > $best_rank ) {
				$best_rank   = $rank;
				$best_text   = $chunk['text'];
				$best_anchor = $chunk['anchor'];
				$best_ranges = $ranges;
			}
		}

		$total_len = self::char_len( $best_text );
		$first     = $total_len;
		$first_len = 0;
		foreach ( $best_ranges as $range ) {
			if ( $range[0] < $first ) {
				$first     = $range[0];
				$first_len = $range[1] - $range[0];
			}
		}
		if ( $first >= $total_len ) {
			$first     = 0;
			$first_len = 0;
		}

		$start = max( 0, $first - self::SNIPPET_RADIUS );
		if ( $start > 0 ) {
			$probe = self::slice_chars( $best_text, $start, 30 );
			$space = strpos( (string) $probe, ' ' );
			if ( false !== $space ) {
				$start += $space + 1;
			}
		}
		$end = min( $total_len, $start + self::SNIPPET_MAX );
		if ( $end < $total_len ) {
			$window     = (string) self::slice_chars( $best_text, $start, $end - $start );
			$last_space = strrpos( $window, ' ' );
			if ( false !== $last_space && $last_space > (int) ( self::SNIPPET_MAX * 0.6 ) ) {
				$end = $start + $last_space;
			}
		}
		if ( $end < $first + $first_len ) {
			$end = min( $total_len, $first + $first_len );
		}
		if ( $end <= $start ) {
			$end = min( $total_len, $start + self::SNIPPET_MAX );
		}

		$window  = (string) self::slice_chars( $best_text, $start, max( 0, $end - $start ) );
		$prefix  = $start > 0 ? "\u{2026} " : '';
		$suffix  = $end < $total_len ? " \u{2026}" : '';
		$snippet = trim( $prefix . $window . $suffix );

		$snippet_ranges = self::occurrences( $snippet, $tokens, $phrases );
		$highlights     = self::merge_ranges( $snippet_ranges );

		return array(
			'snippet'    => $snippet,
			'highlights' => $highlights,
			'anchor'     => $best_anchor,
		);
	}

	/**
	 * Find character-offset ranges for tokens and phrases within text.
	 *
	 * @since 0.9.0
	 *
	 * @param string   $text    Text to scan.
	 * @param string[] $tokens  Tokens to locate (whole-token boundaries).
	 * @param string[] $phrases Phrases to locate (substring match).
	 * @return array<int,array{0:int,1:int}>
	 */
	private static function occurrences( $text, $tokens, $phrases ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return array();
		}
		$ranges = array();
		foreach ( $tokens as $token ) {
			$token = (string) $token;
			if ( '' === $token ) {
				continue;
			}
			$pattern = '/(?<![\p{L}\p{N}_])' . preg_quote( $token, '/' ) . '(?![\p{L}\p{N}_])/iu';
			$matched = preg_match_all( $pattern, $text, $hits, PREG_OFFSET_CAPTURE );
			if ( $matched ) {
				foreach ( $hits[0] as $hit ) {
					$start    = self::byte_to_char( $text, (int) $hit[1] );
					$ranges[] = array( $start, $start + self::char_len( (string) $hit[0] ) );
				}
			}
		}
		foreach ( $phrases as $phrase ) {
			$phrase = (string) $phrase;
			if ( '' === $phrase ) {
				continue;
			}
			$pattern = '/' . preg_quote( $phrase, '/' ) . '/iu';
			$matched = preg_match_all( $pattern, $text, $hits, PREG_OFFSET_CAPTURE );
			if ( $matched ) {
				foreach ( $hits[0] as $hit ) {
					$start    = self::byte_to_char( $text, (int) $hit[1] );
					$ranges[] = array( $start, $start + self::char_len( (string) $hit[0] ) );
				}
			}
		}
		return $ranges;
	}

	/**
	 * Sort, dedupe and merge overlapping highlight ranges.
	 *
	 * @since 0.9.0
	 *
	 * @param array<int,array{0:int,1:int}> $ranges Raw ranges.
	 * @return array<int,array{start:int,end:int}>
	 */
	private static function merge_ranges( $ranges ) {
		if ( empty( $ranges ) ) {
			return array();
		}
		usort(
			$ranges,
			static function ( $a, $b ) {
				if ( $a[0] !== $b[0] ) {
					return $a[0] < $b[0] ? -1 : 1;
				}
				return $a[1] <=> $b[1];
			}
		);
		$merged = array();
		foreach ( $ranges as $range ) {
			$start = max( 0, (int) $range[0] );
			$end   = max( $start, (int) $range[1] );
			if ( $end <= $start ) {
				continue;
			}
			if ( empty( $merged ) ) {
				$merged[] = array(
					'start' => $start,
					'end'   => $end,
				);
				continue;
			}
			$last_index = count( $merged ) - 1;
			if ( $start <= $merged[ $last_index ]['end'] ) {
				if ( $end > $merged[ $last_index ]['end'] ) {
					$merged[ $last_index ]['end'] = $end;
				}
				continue;
			}
			$merged[] = array(
				'start' => $start,
				'end'   => $end,
			);
			if ( count( $merged ) >= self::MAX_HIGHLIGHTS ) {
				break;
			}
		}
		return $merged;
	}

	/**
	 * Bounded Damerau-Levenshtein (optimal string alignment) distance.
	 *
	 * @since 0.9.0
	 *
	 * @param string $a   First string.
	 * @param string $b   Second string.
	 * @param int    $max Maximum distance returned (values above are capped).
	 * @return int
	 */
	private static function bounded_distance( $a, $b, $max = 2 ) {
		$a  = self::chars( $a );
		$b  = self::chars( $b );
		$la = count( $a );
		$lb = count( $b );

		if ( abs( $la - $lb ) > $max ) {
			return $max + 1;
		}
		if ( 0 === $la ) {
			return $lb;
		}
		if ( 0 === $lb ) {
			return $la;
		}

		$prev2 = array();
		$prev  = range( 0, $lb );
		for ( $i = 1; $i <= $la; $i++ ) {
			$cur = array( 0 => $i );
			for ( $j = 1; $j <= $lb; $j++ ) {
				$cost = ( $a[ $i - 1 ] === $b[ $j - 1 ] ) ? 0 : 1;
				$val  = min( $prev[ $j ] + 1, $cur[ $j - 1 ] + 1, $prev[ $j - 1 ] + $cost );
				if ( $i > 1 && $j > 1 && $a[ $i - 1 ] === $b[ $j - 2 ] && $a[ $i - 2 ] === $b[ $j - 1 ] ) {
					$val = min( $val, $prev2[ $j - 2 ] + 1 );
				}
				$cur[ $j ] = $val;
			}
			$prev2 = $prev;
			$prev  = $cur;
		}
		return $prev[ $lb ];
	}

	/**
	 * Split a string into UTF-8 characters.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function chars( $text ) {
		$text  = (string) $text;
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $chars ) ) {
			return $text ? str_split( $text ) : array();
		}
		return $chars;
	}

	/**
	 * Normalize text for phrase comparison.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function normalize_text( $text ) {
		$text = self::lower( (string) $text );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return trim( $text );
	}

	/**
	 * Lowercase helper (multibyte-safe when available).
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Character length helper.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function char_len( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * Character-based substring helper.
	 *
	 * @since 0.9.0
	 *
	 * @param string   $text   Text.
	 * @param int      $start  Character offset.
	 * @param int|null $length Optional character length.
	 * @return string
	 */
	private static function slice_chars( $text, $start, $length = null ) {
		$text = (string) $text;
		if ( function_exists( 'mb_substr' ) ) {
			if ( null === $length ) {
				return mb_substr( $text, (int) $start, null, 'UTF-8' );
			}
			return mb_substr( $text, (int) $start, (int) $length, 'UTF-8' );
		}
		if ( null === $length ) {
			return substr( $text, (int) $start );
		}
		return substr( $text, (int) $start, (int) $length );
	}

	/**
	 * Convert a byte offset into a character offset.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text  Text.
	 * @param int    $bytes Byte offset.
	 * @return int
	 */
	private static function byte_to_char( $text, $bytes ) {
		$bytes = (int) $bytes;
		if ( $bytes <= 0 ) {
			return 0;
		}
		if ( ! function_exists( 'mb_strlen' ) ) {
			return $bytes;
		}
		return (int) mb_strlen( substr( (string) $text, 0, $bytes ), 'UTF-8' );
	}

	/**
	 * Join a list of scalar values into a space-separated string.
	 *
	 * @since 0.9.0
	 *
	 * @param mixed $list List value.
	 * @return string
	 */
	private static function list_text( $list ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.listFound -- List text helper.
		if ( ! is_array( $list ) ) {
			return is_scalar( $list ) ? (string) $list : '';
		}
		$out = array();
		foreach ( $list as $item ) {
			if ( is_scalar( $item ) && '' !== (string) $item ) {
				$out[] = (string) $item;
			}
		}
		return implode( ' ', $out );
	}

	/**
	 * Build the canonical page URL for a slug.
	 *
	 * @since 0.9.0
	 *
	 * @param string $slug Page slug.
	 * @return string
	 */
	private static function page_url( $slug ) {
		$slug = ltrim( (string) $slug, '/' );
		if ( class_exists( 'NV_oOS_Docs_Hub_Llms' ) ) {
			return home_url( '/' . NV_oOS_Docs_Hub_Llms::route_base() . '/' . $slug );
		}
		return home_url( '/docs/' . $slug );
	}

	/**
	 * Build the Markdown URL for a slug.
	 *
	 * @since 0.9.0
	 *
	 * @param string $slug Page slug.
	 * @return string
	 */
	private static function md_url( $slug ) {
		if ( class_exists( 'NV_oOS_Docs_Hub_Llms' ) ) {
			return NV_oOS_Docs_Hub_Llms::page_md_url( $slug );
		}
		return home_url( '/docs/' . ltrim( (string) $slug, '/' ) . '.md' );
	}
}
