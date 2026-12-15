<?php
/**
 * Tests for the loader autoload classmap skip logic.
 *
 * @package WP_MCP_AI
 */

/**
 * Loader autoload classmap tests.
 *
 * @group bootstrap
 * @group loader-autoload
 */
class Test_Loader_Autoload_Classmap extends WP_UnitTestCase {

	/**
	 * Loader-guarded relative file paths.
	 *
	 * @return string[]
	 */
	private static function get_guarded_files() {
		$loader = file_get_contents( WP_MCP_AI_PATH . 'includes/bootstrap/loader.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
		preg_match_all( "/wp_mcp_ai_class_exists_via_autoload\(\s*WP_MCP_AI_PATH \. '([^']+)'\s*\)/", $loader, $matches );

		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * The file class map should resolve the majority of guarded requires.
	 */
	public function test_composer_classmap_covers_guarded_files() {
		$guarded = self::get_guarded_files();
		$this->assertNotEmpty( $guarded, 'Loader.php should contain guarded requires.' );

		$map     = wp_mcp_ai_get_autoload_file_class_map();
		$covered = 0;
		foreach ( $guarded as $relative ) {
			if ( isset( $map[ $relative ] ) ) {
				++$covered;
			}
		}

		$this->assertGreaterThan(
			200,
			$covered,
			'Composer classmap should cover at least 200 loader-guarded files.'
		);
	}

	/**
	 * Known class-only files should be skipped via Composer autoloading.
	 */
	public function test_class_only_guarded_files_are_autoloaded() {
		$class_only_files = array(
			'includes/class-wp-mcp-ai-cost-calculator.php',
			'includes/class-wp-mcp-ai-rest-cache.php',
			'includes/security/class-wp-mcp-ai-request-guard.php',
			'includes/class-wp-mcp-ai-http.php',
			'includes/admin/class-wp-mcp-ai-admin-ajax-handlers.php',
		);

		$side_effects = wp_mcp_ai_autoload_side_effect_files();
		$map          = wp_mcp_ai_get_autoload_file_class_map();

		foreach ( $class_only_files as $relative ) {
			$path = WP_MCP_AI_PATH . $relative;
			$this->assertFileExists( $path );
			$this->assertArrayNotHasKey( $relative, $side_effects, $relative . ' should not be on the side-effect blocklist.' );
			$this->assertArrayHasKey( $relative, $map, $relative . ' should be resolvable from the Composer classmap.' );
			$this->assertTrue(
				wp_mcp_ai_class_exists_via_autoload( $path ),
				$relative . ' should be skipped by the loader autoload guard.'
			);
		}
	}

	/**
	 * Known side-effect files must never be skipped by the autoload guard.
	 */
	public function test_side_effect_files_stay_eagerly_required() {
		$side_effects = wp_mcp_ai_autoload_side_effect_files();
		$this->assertNotEmpty( $side_effects );

		$expected = array(
			'includes/class-wp-mcp-ai-cron-manager.php',
			'includes/class-wp-mcp-ai-dead-letter-queue.php',
			'includes/class-wp-mcp-ai-transcript-retention.php',
			'includes/class-wp-mcp-ai-chat-response-cache.php',
			'includes/crawler/class-wp-mcp-ai-crawler.php',
			'includes/class-wp-mcp-ai-optional-components.php',
			'includes/tenant/init.php',
			'includes/container-helpers.php',
			'includes/helpers/api-key-helpers.php',
		);
		foreach ( $expected as $relative ) {
			$this->assertArrayHasKey( $relative, $side_effects, $relative . ' must be on the side-effect blocklist.' );
			$this->assertFileExists( WP_MCP_AI_PATH . $relative );
		}

		$this->assertArrayHasKey( 'includes/class-wp-mcp-ai-cron-manager.php', $side_effects );
		$this->assertArrayNotHasKey( 'includes/class-wp-mcp-ai-rest-cache.php', $side_effects );
	}

	/**
	 * Blocklist entries must exist and be loader-guarded.
	 */
	public function test_side_effect_blocklist_entries_are_guarded_files() {
		$guarded = array_flip( self::get_guarded_files() );
		foreach ( array_keys( wp_mcp_ai_autoload_side_effect_files() ) as $relative ) {
			$this->assertFileExists( WP_MCP_AI_PATH . $relative );
			$this->assertArrayHasKey( $relative, $guarded, $relative . ' is listed as a side-effect file but is not loader-guarded.' );
		}
	}

	/**
	 * Every loader-guarded file with top-level side effects or helper functions
	 * must be on the side-effect blocklist so a future addition cannot be
	 * silently skipped.
	 */
	public function test_loader_guarded_side_effect_files_are_blocklisted() {
		$side_effects = wp_mcp_ai_autoload_side_effect_files();
		$missing      = array();

		foreach ( self::get_guarded_files() as $relative ) {
			$path = WP_MCP_AI_PATH . $relative;
			if ( ! file_exists( $path ) ) {
				continue;
			}
			$analysis         = self::analyze_file( $path );
			$has_side_effects = ! empty( $analysis['functions'] ) || ! empty( $analysis['side'] );
			if ( $has_side_effects && ! isset( $side_effects[ $relative ] ) ) {
				$missing[] = $relative . ' :: ' . implode( ', ', array_slice( array_merge( $analysis['functions'], $analysis['side'] ), 0, 5 ) );
			}
		}

		$this->assertSame(
			array(),
			$missing,
			"Guarded files with top-level side effects must be added to wp_mcp_ai_autoload_side_effect_files():\n" . implode( "\n", $missing )
		);
	}

	/**
	 * Lightweight token scan for top-level function declarations and executable code.
	 *
	 * Mirrors the classification used to build the side-effect blocklist; ignores
	 * ABSPATH/PHP version guards, declaration wrappers, class bodies, and
	 * namespace/use/declare statements.
	 *
	 * @param string $path Absolute file path.
	 * @return array{functions: string[], side: string[]}
	 */
	private static function analyze_file( $path ) {
		$tokens = token_get_all( file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
		$count  = count( $tokens );

		$functions      = array();
		$side           = array();
		$depth          = 0;
		$class_depths   = array();
		$wrapper_depths = array();
		$pending_class  = false;
		$prev_sig       = null;
		$trivia         = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
		$class_like_ids = array( T_CLASS, T_INTERFACE, T_TRAIT );
		if ( defined( 'T_ENUM' ) ) {
			$class_like_ids[] = T_ENUM;
		}

		$next_sig = static function ( $start ) use ( $tokens, $count, $trivia ) {
			for ( $j = $start + 1; $j < $count; $j++ ) {
				$t = $tokens[ $j ];
				if ( is_array( $t ) && in_array( $t[0], $trivia, true ) ) {
					continue;
				}
				return $j;
			}
			return null;
		};

		$skip_guard = static function ( $start ) use ( $tokens, $count ) {
			$j      = $start;
			$opened = false;
			$brace  = 0;
			while ( $j < $count ) {
				$t        = $tokens[ $j ];
				$is_open  = '{' === $t || ( is_array( $t ) && in_array( $t[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) );
				$is_close = '}' === $t;
				if ( ! $opened ) {
					if ( $is_open ) {
						$opened = true;
						$brace  = 1;
						++$j;
						continue;
					}
					if ( ';' === $t ) {
						return $j + 1;
					}
					++$j;
					continue;
				}
				if ( $is_open ) {
					++$brace;
				} elseif ( $is_close ) {
					--$brace;
					if ( 0 === $brace ) {
						return $j + 1;
					}
				}
				++$j;
			}
			return $j;
		};

		for ( $i = 0; $i < $count; $i++ ) {
			$tok  = $tokens[ $i ];
			$id   = is_array( $tok ) ? $tok[0] : null;
			$text = is_array( $tok ) ? $tok[1] : $tok;

			if ( is_array( $tok ) && in_array( $id, $trivia, true ) ) {
				continue;
			}
			if ( T_OPEN_TAG === $id || T_CLOSE_TAG === $id ) {
				continue;
			}

			if ( $pending_class ) {
				if ( '{' === $text ) {
					++$depth;
					$class_depths[] = $depth;
					$pending_class  = false;
				}
				continue;
			}

			if ( ! empty( $class_depths ) ) {
				if ( '{' === $text || ( is_array( $tok ) && in_array( $id, array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
					++$depth;
				} elseif ( '}' === $text ) {
					--$depth;
					while ( ! empty( $class_depths ) && end( $class_depths ) > $depth ) {
						array_pop( $class_depths );
					}
					while ( ! empty( $wrapper_depths ) && end( $wrapper_depths ) > $depth ) {
						array_pop( $wrapper_depths );
					}
				}
				continue;
			}

			if ( T_INLINE_HTML === $id ) {
				if ( '' !== trim( $text ) ) {
					$side[] = 'INLINE_HTML';
				}
				continue;
			}

			$is_open  = '{' === $text || ( is_array( $tok ) && in_array( $id, array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) );
			$is_close = '}' === $text;

			if ( $is_open ) {
				++$depth;
				continue;
			}
			if ( $is_close ) {
				--$depth;
				while ( ! empty( $wrapper_depths ) && end( $wrapper_depths ) > $depth ) {
					array_pop( $wrapper_depths );
				}
				continue;
			}

			if ( is_array( $tok ) && in_array( $id, $class_like_ids, true ) ) {
				if ( T_CLASS === $id && ( T_DOUBLE_COLON === $prev_sig || T_NEW === $prev_sig ) ) {
					if ( T_NEW === $prev_sig ) {
						$side[]        = 'anonymous_class';
						$pending_class = true;
					}
					continue;
				}
				$pending_class = true;
				$prev_sig      = $id;
				continue;
			}

			if ( is_array( $tok ) && in_array( $id, array( T_ABSTRACT, T_FINAL, T_READONLY ), true ) ) {
				$next = $next_sig( $i );
				if ( null !== $next && is_array( $tokens[ $next ] ) && in_array( $tokens[ $next ][0], $class_like_ids, true ) ) {
					$prev_sig = $id;
					continue;
				}
			}

			if ( defined( 'T_ATTRIBUTE' ) && is_array( $tok ) && T_ATTRIBUTE === $id ) {
				$bracket = 1;
				$j       = $i + 1;
				while ( $j < $count && $bracket > 0 ) {
					$t = $tokens[ $j ];
					if ( '[' === $t ) {
						++$bracket;
					} elseif ( ']' === $t ) {
						--$bracket;
					}
					++$j;
				}
				$i = $j - 1;
				continue;
			}

			if ( is_array( $tok ) && T_FUNCTION === $id ) {
				$next = $next_sig( $i );
				if ( null !== $next && '&' === $tokens[ $next ] ) {
					$next = $next_sig( $next );
				}
				if ( null !== $next && is_array( $tokens[ $next ] ) && T_STRING === $tokens[ $next ][0] ) {
					$functions[] = $tokens[ $next ][1];
				}
				$j = $next;
				while ( $j < $count ) {
					$t = $tokens[ $j ];
					if ( '{' === $t ) {
						++$depth;
						break;
					}
					if ( ';' === $t ) {
						break;
					}
					++$j;
				}
				$i        = $j;
				$prev_sig = T_FUNCTION;
				continue;
			}

			if ( is_array( $tok ) && in_array( $id, array( T_NAMESPACE, T_USE, T_DECLARE ), true ) ) {
				$j = $i;
				while ( $j < $count && ';' !== $tokens[ $j ] ) {
					++$j;
				}
				$i = $j;
				continue;
			}

			if ( 0 === $depth || ( ! empty( $wrapper_depths ) && end( $wrapper_depths ) === $depth ) ) {
				if ( is_array( $tok ) && T_IF === $id ) {
					$snippet = '';
					$j       = $i;
					$paren   = 0;
					while ( $j < $count ) {
						$t        = $tokens[ $j ];
						$snippet .= is_array( $t ) ? $t[1] : $t;
						if ( '(' === $t ) {
							++$paren;
						} elseif ( ')' === $t ) {
							--$paren;
							if ( 0 === $paren ) {
								++$j;
								break;
							}
						}
						if ( $j - $i > 80 ) {
							break;
						}
						++$j;
					}
					$normalized = preg_replace( '/\s+/', ' ', $snippet );
					if ( ( preg_match( '/ABSPATH/i', $normalized ) && preg_match( '/defined/i', $normalized ) ) || ( preg_match( '/PHP_VERSION/i', $normalized ) && preg_match( '/version_compare/i', $normalized ) ) ) {
						$i = $skip_guard( $i ) - 1;
						continue;
					}
					if ( preg_match( '/!\s*(?:function_exists|class_exists|interface_exists|trait_exists)\s*\(/i', $normalized ) ) {
						while ( $j < $count && '{' !== $tokens[ $j ] ) {
							++$j;
						}
						if ( $j < $count ) {
							++$depth;
							$wrapper_depths[] = $depth;
							$i                = $j;
							continue;
						}
					}
				}
			}

			if ( ';' === $text ) {
				$prev_sig = $text;
				continue;
			}

			$is_top = ( 0 === $depth ) || ( ! empty( $wrapper_depths ) && end( $wrapper_depths ) === $depth );
			if ( $is_top ) {
				$side[] = is_int( $id ) ? token_name( $id ) : (string) $text;
			}

			$prev_sig = $id;
		}

		return array(
			'functions' => $functions,
			'side'      => $side,
		);
	}
}
