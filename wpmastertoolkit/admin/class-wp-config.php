<?php
/**
 * Checked, non-atomic configuration updates.
 *
 * @package WPMastertoolkit
 */

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName -- Preserve the existing public include path.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Checked source transformations and non-atomic direct writes. */
class WPMastertoolkit_WP_Config {
	/**
	 * Retire legacy configuration backups on an authorized admin visit.
	 *
	 * @return void
	 */
	public static function maybe_cleanup_legacy_backups() {
		$option = 'wpmastertoolkit_wp_config_backups_removed';
		if ( ! current_user_can( 'manage_options' ) || get_option( $option ) ) {
			return;
		}
		if ( self::cleanup_legacy_backups() ) {
			update_option( $option, true, false );
		} else {
			WPMastertoolkit_Logs::add_error( 'Configuration backup migration: cleanup_incomplete' );
		}
	}

	/**
	 * Delete only known backup files and the generated index, never recursively.
	 *
	 * @return bool Whether the legacy directory is absent after cleanup.
	 */
	private static function cleanup_legacy_backups() {
		global $wp_filesystem;
		if ( ! self::filesystem() ) {
			return false;
		}
		$content = realpath( WP_CONTENT_DIR );
		if ( false === $content ) {
			return false;
		}
		$parent = $content . '/wpmastertoolkit';
		$folder = $parent . '/wp-config-backup';
		if ( is_link( $parent ) || is_link( $folder ) ) {
			return false;
		}
		if ( ! $wp_filesystem->exists( $folder ) ) {
			return true;
		}
		if ( ! $wp_filesystem->is_dir( $folder ) || wp_normalize_path( realpath( $folder ) ) !== wp_normalize_path( $folder ) ) {
			return false;
		}
		$files = $wp_filesystem->dirlist( $folder, true, false );
		if ( false === $files ) {
			return false;
		}
		$complete = true;
		foreach ( $files as $name => $file ) {
			$path = $folder . '/' . $name;
			if ( ! preg_match( '/\Awp-config(?:_[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]{2}-[0-9]{2}-[0-9]{2})?\.php\.bak\z/', $name ) ) {
				continue;
			}
			if ( is_link( $path ) || ! $wp_filesystem->is_file( $path ) || ! $wp_filesystem->delete( $path, false, 'f' ) ) {
				$complete = false;
			}
		}
		if ( ! $complete ) {
			return false;
		}
		$remaining = $wp_filesystem->dirlist( $folder, true, false );
		if ( false === $remaining ) {
			return false;
		}
		if ( array( 'index.php' ) === array_keys( $remaining ) ) {
			$index = $folder . '/index.php';
			if ( is_link( $index ) || ! $wp_filesystem->is_file( $index ) || '<?php // Silence is golden.' !== $wp_filesystem->get_contents( $index ) || ! $wp_filesystem->delete( $index, false, 'f' ) ) {
				return false;
			}
			$remaining = array();
		}
		return empty( $remaining ) && $wp_filesystem->rmdir( $folder, false );
	}

	/**
	 * Resolve the root or supported parent configuration location.
	 *
	 * @return string
	 */
	public static function get_wp_config_path() {
		if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
			return ABSPATH . 'wp-config.php';
		}
		$parent = dirname( rtrim( ABSPATH, '/\\' ) );
		return ! file_exists( $parent . '/wp-settings.php' ) ? $parent . '/wp-config.php' : ABSPATH . 'wp-config.php';
	}

	/**
	 * Initialize the host-selected direct filesystem transport.
	 *
	 * @return bool
	 */
	private static function filesystem() {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! $wp_filesystem && ! WP_Filesystem() ) {
			return false;
		}
		return $wp_filesystem instanceof WP_Filesystem_Direct && 'direct' === $wp_filesystem->method && ! $wp_filesystem->errors->has_errors();
	}

	/**
	 * Read the original bytes without whitespace normalization.
	 *
	 * @return string|false
	 */
	public static function get_wp_config_content() {
		global $wp_filesystem;
		return self::filesystem() ? $wp_filesystem->get_contents( self::get_wp_config_path() ) : false;
	}

	/**
	 * Build a credential-free outcome.
	 *
	 * @param string $status Outcome status.
	 * @param string $code Safe diagnostic code.
	 * @param bool   $recovery Whether manual recovery may be needed.
	 * @return array
	 */
	private static function outcome( $status, $code = '', $recovery = false ) {
		return array(
			'status'            => $status,
			'code'              => $code,
			'recovery_required' => $recovery,
			'warnings'          => array(),
		);
	}

	/**
	 * Determine whether a caller may advance its dependent state.
	 *
	 * @param array $result Operation outcome.
	 * @return bool
	 */
	public static function succeeded( $result ) {
		return in_array( $result['status'], array( 'unchanged', 'committed' ), true );
	}

	/**
	 * Stop dependent operations on failure and log post-commit warnings.
	 *
	 * @param array $result Operation outcome.
	 * @return true
	 * @throws RuntimeException When configuration prerequisites fail.
	 */
	public static function require_success( $result ) {
		if ( ! self::succeeded( $result ) ) {
			$message = $result['recovery_required']
				? __( 'The configuration write failed. The configuration file may be incomplete; manual recovery may be required. Do not retry blindly.', 'wpmastertoolkit' )
				: __( 'The configuration change was refused. Check direct filesystem access and ensure target definitions are unique, unconditional, and supported literals before retrying.', 'wpmastertoolkit' );
			throw new RuntimeException( esc_html( $message . ' [' . $result['status'] . ':' . $result['code'] . ']' ) );
		}
		foreach ( $result['warnings'] as $warning ) {
			WPMastertoolkit_Logs::add_error( 'Configuration committed: ' . $warning );
		}
		return true;
	}

	/**
	 * Validate a complete batch, then perform one checked direct write.
	 *
	 * @param array       $constants Constants to set.
	 * @param array       $remove Constant names to remove.
	 * @param array       $variables Variables to set.
	 * @param string|null $expected_source Optional cross-resource preflight snapshot.
	 * @return array Outcome including possible manual-recovery requirements.
	 */
	public static function apply_changes( $constants = array(), $remove = array(), $variables = array(), $expected_source = null ) {
		global $wp_filesystem;
		if ( ! self::filesystem() ) {
			return self::outcome( 'failed', 'direct_filesystem_required' );
		}
		$path = self::get_wp_config_path();
		if ( ! $wp_filesystem->is_file( $path ) ) {
			return self::outcome( 'failed', 'missing_target' );
		}
		clearstatcache( true, $path );
		$stat = lstat( $path );
		if ( ! $stat || is_link( $path ) || 0100000 !== ( $stat['mode'] & 0170000 ) || 0 !== ( $stat['mode'] & 07000 ) || 1 !== $stat['nlink'] || ! $wp_filesystem->is_readable( $path ) || ! $wp_filesystem->is_writable( $path ) ) {
			return self::outcome( 'failed', 'unsupported_target' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Lock the live inode without truncating it.
		$handle = fopen( $path, 'r+' );
		if ( false === $handle ) {
			return self::outcome( 'failed', 'open_failed' );
		}
		$writing = false;
		try {
			if ( ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
				return self::outcome( 'busy', 'lock_busy' );
			}
			$identity = fstat( $handle );
			$original = stream_get_contents( $handle );
			if ( false === $original || '' === $original || ! self::same_file( $stat, $identity ) ) {
				return self::outcome( 'failed', 'invalid_snapshot' );
			}
			if ( null !== $expected_source && $original !== $expected_source ) {
				return self::outcome( 'conflict', 'source_changed' );
			}
			$candidate = self::transform( $original, $constants, $remove, $variables );
			if ( is_wp_error( $candidate ) ) {
				return self::outcome( 'failed', $candidate->get_error_code() );
			}
			if ( $original === $candidate ) {
				return self::outcome( 'unchanged' );
			}
			clearstatcache( true, $path );
			if ( ! self::same_file( $identity, lstat( $path ) ) || is_link( $path ) || $original !== $wp_filesystem->get_contents( $path ) ) {
				return self::outcome( 'conflict', 'source_changed' );
			}
			$writing = true;
			if ( ! $wp_filesystem->put_contents( $path, $candidate, $identity['mode'] & 0777 ) || $candidate !== $wp_filesystem->get_contents( $path ) ) {
				return self::outcome( 'failed', 'write_failed_manual_recovery', true );
			}
			$result = self::outcome( 'committed' );
			try {
				if ( function_exists( 'opcache_get_status' ) && false !== opcache_get_status( false ) && function_exists( 'wp_opcache_invalidate' ) && ! wp_opcache_invalidate( $path, true ) ) {
					$result['warnings'][] = 'opcache_invalidation_failed';
				}
			} catch ( Throwable $error ) {
				$result['warnings'][] = 'opcache_invalidation_failed';
			}
			return $result;
		} catch ( Throwable $error ) {
			return self::outcome( 'failed', $writing ? 'write_failed_manual_recovery' : 'preparation_failed', $writing );
		} finally {
			flock( $handle, LOCK_UN );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release the native lock handle.
			fclose( $handle );
		}
	}

	/**
	 * Compare identity, links, permissions, ownership and modification metadata.
	 *
	 * @param array       $before Original metadata.
	 * @param array|false $after Current metadata.
	 * @return bool
	 */
	private static function same_file( $before, $after ) {
		foreach ( array( 'dev', 'ino', 'mode', 'nlink', 'uid', 'gid', 'size', 'mtime', 'ctime' ) as $key ) {
			if ( ! isset( $before[ $key ], $after[ $key ] ) || $before[ $key ] !== $after[ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Decode supported literals or the fixed daily-log template without execution.
	 *
	 * @param string $source Expression source.
	 * @return array Support flag and decoded value.
	 */
	private static function literal( $source ) {
		$source = trim( $source );
		if ( in_array( strtolower( $source ), array( 'true', 'false', 'null' ), true ) ) {
			return array( true, 'null' === strtolower( $source ) ? null : 'true' === strtolower( $source ) );
		}
		if ( preg_match( '/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?$/D', $source ) ) {
			return array( true, false === strpbrk( $source, '.eE' ) ? (int) $source : (float) $source );
		}
		$tokens = token_get_all( '<?php ' . $source );
		$parts  = array_values(
			array_filter(
				$tokens,
				static function ( $token ) {
					return ! is_array( $token ) || ! in_array( $token[0], array( T_OPEN_TAG, T_WHITESPACE ), true );
				}
			)
		);
		if ( 8 === count( $parts ) && '.' === $parts[1] && is_array( $parts[2] ) && 'date' === $parts[2][1] && '(' === $parts[3] && ')' === $parts[5] && '.' === $parts[6] ) {
			$prefix = is_array( $parts[0] ) ? self::literal( $parts[0][1] ) : array( false, null );
			$format = is_array( $parts[4] ) ? self::literal( $parts[4][1] ) : array( false, null );
			$suffix = is_array( $parts[7] ) ? self::literal( $parts[7][1] ) : array( false, null );
			if ( $prefix[0] && is_string( $prefix[1] ) && $format[0] && 'Y-m-d' === $format[1] && $suffix[0] && '.log' === $suffix[1] ) {
				return array( true, array( 'daily_log_prefix' => $prefix[1] ) );
			}
		}
		if ( 2 === count( $tokens ) && is_array( $tokens[1] ) && T_CONSTANT_ENCAPSED_STRING === $tokens[1][0] ) {
			if ( "'" === $source[0] ) {
				return array(
					true,
					preg_replace_callback(
						"/\\\\([\\\\'])/",
						static function ( $matches ) {
							return $matches[1];
						},
						substr( $source, 1, -1 )
					),
				);
			}
			if ( false === strpos( $source, '\\' ) ) {
				return array( true, substr( $source, 1, -1 ) );
			}
		}
		return array( false, null );
	}

	/**
	 * Transform supported target spans while preserving unrelated bytes.
	 *
	 * @param string $source Original source.
	 * @param array  $constants Constants to set.
	 * @param array  $remove Constants to remove.
	 * @param array  $variables Variables to set.
	 * @return string|WP_Error
	 */
	public static function transform( $source, $constants = array(), $remove = array(), $variables = array() ) {
		if ( ! function_exists( 'token_get_all' ) || ! defined( 'TOKEN_PARSE' ) ) {
			return new WP_Error( 'parser_unavailable' );
		}
		foreach ( $constants + $variables as $name => $value ) {
			if ( 'WP_DEBUG_LOG' === $name && is_array( $value ) && array( 'daily_log_prefix' ) === array_keys( $value ) && is_string( $value['daily_log_prefix'] ) ) {
				continue;
			}
			if ( ( ! is_scalar( $value ) && null !== $value ) || ( is_float( $value ) && ! is_finite( $value ) ) ) {
				return new WP_Error( 'unsupported_value' );
			}
		}
		try {
			$raw = token_get_all( $source, TOKEN_PARSE );
		} catch ( ParseError $error ) {
			return new WP_Error( 'invalid_source_syntax' );
		}
		$tokens = array();
		$offset = 0;
		foreach ( $raw as $token ) {
			$text = is_array( $token ) ? $token[1] : $token;
			$id   = is_array( $token ) ? $token[0] : 0;
			if ( ! in_array( $id, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$tokens[] = array( $id, $text, $offset );
			}
			$offset += strlen( $text );
		}
		if ( empty( $tokens ) || T_OPEN_TAG !== $tokens[0][0] ) {
			return new WP_Error( 'missing_insertion_point' );
		}
		$depth       = 0;
		$seen        = array();
		$fallbacks   = array();
		$edits       = array();
		$attribution = 'Added by WPMasterToolKit';
		foreach ( $tokens as $index => $token ) {
			if ( T_CONST === $token[0] ) {
				return new WP_Error( 'unsupported_constant_declaration' );
			}
			if ( in_array( $token[0], array( T_NAMESPACE, T_DECLARE, T_HALT_COMPILER, T_CLOSE_TAG, T_INLINE_HTML, T_ENDIF, T_ENDWHILE, T_ENDFOR, T_ENDFOREACH, T_ENDSWITCH ), true ) ) {
				return new WP_Error( 'unsupported_source_structure' );
			}
			$is_define   = in_array( strtolower( $token[1] ), array( 'define', '\\define' ), true );
			$is_variable = T_VARIABLE === $token[0] && array_key_exists( substr( $token[1], 1 ), $variables );
			if ( $is_define || $is_variable ) {
				$name = $is_variable ? substr( $token[1], 1 ) : '';
				if ( $is_define && isset( $tokens[ $index + 2 ] ) ) {
					$decoded = self::literal( $tokens[ $index + 2 ][1] );
					$name    = $decoded[0] && is_string( $decoded[1] ) ? $decoded[1] : '';
					if ( '' === $name || ! isset( $tokens[ $index + 3 ] ) || ',' !== $tokens[ $index + 3 ][1] ) {
						return new WP_Error( 'unsupported_constant_name' );
					}
				}
				if ( $is_variable || array_key_exists( $name, $constants ) || in_array( $name, $remove, true ) ) {
					$key              = ( $is_variable ? '$' : '' ) . $name;
					$previous         = $tokens[ $index - 1 ];
					$start            = $index + ( $is_variable ? 2 : 4 );
					$end              = $start;
					$expression_depth = 0;
					while ( isset( $tokens[ $end ] ) ) {
						if ( 0 === $expression_depth && in_array( $tokens[ $end ][1], array( ';', ')' ), true ) ) {
							break;
						}
						if ( '(' === $tokens[ $end ][1] ) {
							++$expression_depth;
						} elseif ( ')' === $tokens[ $end ][1] ) {
							--$expression_depth;
						}
						++$end;
					}
					if ( ! isset( $tokens[ $start ], $tokens[ $end ] ) || ( $is_variable ? '=' !== $tokens[ $index + 1 ][1] || ';' !== $tokens[ $end ][1] : '(' !== $tokens[ $index + 1 ][1] || ',' !== $tokens[ $index + 3 ][1] || ')' !== $tokens[ $end ][1] || ! isset( $tokens[ $end + 1 ] ) || ';' !== $tokens[ $end + 1 ][1] ) ) {
						return new WP_Error( 'unsupported_target_expression' );
					}
					$standalone = 0 === $depth && ( T_OPEN_TAG === $previous[0] || ';' === $previous[1] );
					$guarded    = ! $is_variable && 1 === $depth && self::is_fallback_guard( $tokens, $index, $end + 1, $name );
					if ( ! $standalone && ! $guarded ) {
						return new WP_Error( 'ambiguous_target' );
					}
					$value_start = $tokens[ $start ][2];
					$value_end   = $tokens[ $end - 1 ][2] + strlen( $tokens[ $end - 1 ][1] );
					$decoded     = self::literal( substr( $source, $value_start, $value_end - $value_start ) );
					if ( ! $decoded[0] || ( is_array( $decoded[1] ) && 'WP_DEBUG_LOG' !== $name ) ) {
						return new WP_Error( 'unsupported_target_expression' );
					}
					if ( $guarded ) {
						if ( isset( $fallbacks[ $name ] ) ) {
							return new WP_Error( 'ambiguous_target' );
						}
						$fallbacks[ $name ] = true;
						continue;
					}
					if ( isset( $seen[ $key ] ) || ( ! $is_variable && isset( $fallbacks[ $name ] ) ) ) {
						return new WP_Error( 'ambiguous_target' );
					}
					$seen[ $key ] = true;
					if ( ! $is_variable && in_array( $name, $remove, true ) ) {
						$removal_start = $token[2];
						$removal_end   = $tokens[ $end + 1 ][2] + 1;
						if ( preg_match( '/\A \/\* Added by WPMasterToolKit \*\//', substr( $source, $removal_end ), $marker ) ) {
							$removal_end += strlen( $marker[0] );
						}
						if (
							preg_match( '/(?:\A|[\r\n])([ \t]*)\z/', substr( $source, 0, $removal_start ), $leading, PREG_OFFSET_CAPTURE ) &&
							preg_match( '/\A[ \t]*(?:\/\/ Added by WPMasterToolKit[ \t]*)?(?:\r\n|\n|\r|\z)/', substr( $source, $removal_end ), $trailing )
						) {
							$removal_start = $leading[1][1];
							$removal_end  += strlen( $trailing[0] );
						}
						$edits[] = array( $removal_start, $removal_end - $removal_start, '' );
					} else {
						$value = $is_variable ? $variables[ $name ] : $constants[ $name ];
						if ( $decoded[1] !== $value ) {
							$edits[] = array( $value_start, $value_end - $value_start, self::encode_value( $value ) );
						}
					}
				}
			}
			if ( ( 0 === $token[0] && in_array( $token[1], array( '{', '(', '[' ), true ) ) || in_array( $token[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) {
				++$depth;
			} elseif ( 0 === $token[0] && in_array( $token[1], array( '}', ')', ']' ), true ) ) {
				--$depth;
			}
		}
		foreach ( $variables as $name => $value ) {
			if ( ! isset( $seen[ '$' . $name ] ) ) {
				return new WP_Error( 'missing_variable' );
			}
		}
		$insert  = '';
		$newline = false !== strpos( $source, "\r\n" ) ? "\r\n" : "\n";
		foreach ( $constants as $name => $value ) {
			if ( ! preg_match( '/^[A-Z_][A-Z0-9_]*$/D', $name ) || in_array( $name, $remove, true ) ) {
				return new WP_Error( 'invalid_target' );
			}
			if ( ! isset( $seen[ $name ] ) ) {
				$insert .= "define( '" . $name . "', " . self::encode_value( $value ) . ' ); // ' . $attribution . $newline;
			}
		}
		if ( '' !== $insert ) {
			$separator = preg_match( '/[\r\n]\z/', $tokens[0][1] ) ? '' : $newline;
			$edits[]   = array( strlen( $tokens[0][1] ), 0, $separator . $insert );
		}
		usort(
			$edits,
			static function ( $left, $right ) {
				return $right[0] <=> $left[0];
			}
		);
		foreach ( $edits as $edit ) {
			$source = substr_replace( $source, $edit[2], $edit[0], $edit[1] );
		}
		try {
			token_get_all( $source, TOKEN_PARSE );
		} catch ( ParseError $error ) {
			return new WP_Error( 'invalid_candidate_syntax' );
		}
		return $source;
	}

	/**
	 * Recognize a top-level guard containing only its own constant definition.
	 *
	 * @param array  $tokens Significant source tokens with offsets.
	 * @param int    $index Definition token index.
	 * @param int    $statement_end Semicolon token index.
	 * @param string $name Constant name.
	 * @return bool
	 */
	private static function is_fallback_guard( $tokens, $index, $statement_end, $name ) {
		if ( 10 > $index || ! isset( $tokens[ $statement_end + 1 ] ) ) {
			return false;
		}
		$guard_start = $index - 9;
		$before      = $tokens[ $guard_start - 1 ];
		if ( T_IF !== $tokens[ $guard_start ][0] || ( T_OPEN_TAG !== $before[0] && ! in_array( $before[1], array( ';', '}' ), true ) ) ) {
			return false;
		}
		$expected = array( '(', '!', 'defined', '(', null, ')', ')', '{' );
		foreach ( $expected as $offset => $text ) {
			if ( null !== $text && strtolower( $tokens[ $guard_start + $offset + 1 ][1] ) !== $text ) {
				return false;
			}
		}
		$constant = self::literal( $tokens[ $guard_start + 5 ][1] );
		if ( ! $constant[0] || $name !== $constant[1] || '}' !== $tokens[ $statement_end + 1 ][1] ) {
			return false;
		}
		return ! isset( $tokens[ $statement_end + 2 ] ) || ! in_array( $tokens[ $statement_end + 2 ][0], array( T_ELSE, T_ELSEIF ), true );
	}

	/**
	 * Encode data or the explicit daily-log template as PHP source.
	 *
	 * @param mixed $value Validated value.
	 * @return string
	 */
	private static function encode_value( $value ) {
		if ( is_string( $value ) ) {
			return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $value ) . "'";
		}
		if ( is_array( $value ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Only the explicit daily-log template is supported.
			return var_export( $value['daily_log_prefix'], true ) . " . date( 'Y-m-d' ) . '.log'";
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Encode literal data.
		return var_export( $value, true );
	}

	/**
	 * Legacy adapter: true for committed/unchanged, false for all other outcomes.
	 *
	 * @param string $name Constant name.
	 * @param mixed  $value New value.
	 * @param mixed  $type Legacy argument, no longer required.
	 * @param bool   $raw Whether to decode a supported expression first.
	 * @return bool
	 */
	public static function replace_or_add_constant( $name, $value, $type = null, $raw = false ) {
		if ( $raw ) {
			if ( ! function_exists( 'token_get_all' ) ) {
				return false;
			}
			$decoded = self::literal( (string) $value );
			if ( ! $decoded[0] ) {
				return false;
			}
			$value = $decoded[1];
		}
		return self::succeeded( self::apply_changes( array( $name => $value ) ) );
	}

	/**
	 * Legacy upsert alias.
	 *
	 * @param string $name Constant name.
	 * @param mixed  $value New value.
	 * @param bool   $raw Whether to decode a supported expression.
	 * @return bool
	 */
	public static function add_constant( $name, $value, $raw = false ) {
		return self::replace_or_add_constant( $name, $value, null, $raw );
	}

	/**
	 * Legacy upsert alias retaining its original signature.
	 *
	 * @param string $name Constant name.
	 * @param mixed  $value New value.
	 * @param mixed  $type Legacy argument.
	 * @param bool   $raw Whether to decode a supported expression.
	 * @return bool
	 */
	public static function replace_constant_value( $name, $value, $type = null, $raw = false ) {
		return self::replace_or_add_constant( $name, $value, $type, $raw );
	}

	/**
	 * Remove a supported definition.
	 *
	 * @param string $name Constant name.
	 * @return bool
	 */
	public static function remove_constant( $name ) {
		return self::succeeded( self::apply_changes( array(), array( $name ) ) );
	}

	/**
	 * Change a supported variable assignment.
	 *
	 * @param string $name Variable name without a dollar sign.
	 * @param mixed  $value New value.
	 * @return bool
	 */
	public static function change_php_variable( $name, $value ) {
		return self::succeeded( self::apply_changes( array(), array(), array( $name => $value ) ) );
	}

	/**
	 * Check for a safely editable definition; ambiguous targets return false.
	 *
	 * @param string $name Constant name.
	 * @return bool
	 */
	public static function is_constant_defined_in_wp_config( $name ) {
		$source = self::get_wp_config_content();
		$result = is_string( $source ) ? self::transform( $source, array(), array( $name ) ) : false;
		return is_string( $result ) && $result !== $source;
	}

	/**
	 * Validate syntax without executing the configuration.
	 *
	 * @return bool
	 */
	public static function validate_wp_config() {
		$source = self::get_wp_config_content();
		return is_string( $source ) && '' !== $source && ! is_wp_error( self::transform( $source ) );
	}
}
