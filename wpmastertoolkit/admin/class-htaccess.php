<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Preserve the existing public include path.
/**
 * Handle the htaccess file
 *
 * @link       https://webdeclic.com
 * @since      1.0.0
 *
 * @package           WPMastertoolkit
 * @subpackage WP-Mastertoolkit/admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Checked section transformations and non-atomic direct writes. */
class WPMastertoolkit_Htaccess {

	/**
	 * Transform one marked section without changing unrelated bytes.
	 *
	 * @param string      $source Original bytes.
	 * @param string|null $rules New rules, or null to remove the section.
	 * @param string      $id Section identifier.
	 * @return string|WP_Error
	 */
	public static function transform( $source, $rules, $id ) {
		if ( ! is_string( $source ) || ! is_string( $id ) || ! preg_match( '/\A[A-Za-z0-9_-]+(?: [A-Za-z0-9_-]+)*\z/', $id ) || ( null !== $rules && ! is_string( $rules ) ) ) {
			return new WP_Error( 'invalid_target' );
		}
		foreach ( array( $source, $rules ) as $content ) {
			if ( null !== $content && ( false !== strpos( $content, "\0" ) || false !== stripos( $content, '<?php' ) || false !== strpos( $content, '<?=' ) ) ) {
				return new WP_Error( 'unsupported_content' );
			}
		}
		if ( null !== $rules && preg_match( '/(?:\A|[\r\n])[ \t]*#[ \t]*(?:BEGIN|END)[ \t]+WPMastertoolkit:/i', $rules ) ) {
			return new WP_Error( 'injected_marker' );
		}
		preg_match_all( '/[^\r\n]+(?:\r\n|\r|\n|\z)|(?:\r\n|\r|\n)/', $source, $lines, PREG_OFFSET_CAPTURE );
		$sections = array();
		$open     = null;
		foreach ( $lines[0] as $line ) {
			$text = trim( $line[0], " \t\r\n" );
			if ( ! preg_match( '/\A#[ \t]*(?:BEGIN|END)[ \t]+WPMastertoolkit:/i', $text ) ) {
				continue;
			}
			if ( ! preg_match( '/\A# (BEGIN|END) WPMastertoolkit: ([A-Za-z0-9_-]+(?: [A-Za-z0-9_-]+)*)\z/', $text, $marker ) ) {
				return new WP_Error( 'ambiguous_markers' );
			}
			$name = $marker[2];
			if ( 'BEGIN' === $marker[1] ) {
				if ( null !== $open || isset( $sections[ $name ] ) ) {
					return new WP_Error( 'ambiguous_markers' );
				}
				$open = array( $name, $line[1] );
			} else {
				if ( null === $open || $name !== $open[0] ) {
					return new WP_Error( 'ambiguous_markers' );
				}
				$ending            = substr( $line[0], strlen( rtrim( $line[0], "\r\n" ) ) );
				$sections[ $name ] = array( $open[1], $line[1] + strlen( $line[0] ) - $open[1], $ending );
				$open              = null;
			}
		}
		if ( null !== $open ) {
			return new WP_Error( 'ambiguous_markers' );
		}
		if ( null === $rules ) {
			if ( ! isset( $sections[ $id ] ) ) {
				return $source;
			}
			$section = $sections[ $id ];
			if ( '' !== $section[2] && preg_match( '/\A(?:\r\n|\r|\n)/', substr( $source, $section[0] + $section[1] ), $separator ) ) {
				$section[1] += strlen( $separator[0] );
			}
			return substr_replace( $source, '', $section[0], $section[1] );
		}
		preg_match( '/\r\n|\r|\n/', $source, $newline );
		$newline = isset( $newline[0] ) ? $newline[0] : "\n";
		$rules   = str_replace( array( "\r\n", "\r" ), "\n", $rules );
		$rules   = str_replace( "\n", $newline, rtrim( $rules, "\n" ) );
		$block   = self::START_MARKER . $id . $newline . $rules . $newline . self::END_MARKER . $id;
		if ( isset( $sections[ $id ] ) ) {
			$section = $sections[ $id ];
			return substr_replace( $source, $block . $section[2], $section[0], $section[1] );
		}
		return $block . $newline . $newline . $source;
	}

	const FILE_PATH    = ABSPATH . '.htaccess';
	const START_MARKER = '# BEGIN WPMastertoolkit: ';
	const END_MARKER   = '# END WPMastertoolkit: ';

	/**
	 * Legacy boolean adapter for adding or replacing a section.
	 *
	 * @param string $new_contents Rules to write.
	 * @param string $contents_id Section identifier.
	 * @return bool
	 */
	public static function add( $new_contents, $contents_id ) {
		return self::succeeded( self::apply_changes( $new_contents, $contents_id ) );
	}

	/**
	 * Legacy boolean adapter for removing a section.
	 *
	 * @param string $id Section identifier.
	 * @return bool
	 */
	public static function remove( $id ) {
		return self::succeeded( self::apply_changes( null, $id ) );
	}

	/**
	 * Build a content-free operation outcome.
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
	 * Determine whether dependent operations may proceed.
	 *
	 * @param array $result Operation outcome.
	 * @return bool
	 */
	public static function succeeded( $result ) {
		return in_array( $result['status'], array( 'unchanged', 'committed' ), true );
	}

	/**
	 * Stop dependent operations when a write fails or is refused.
	 *
	 * @param array $result Operation outcome.
	 * @return true
	 * @throws RuntimeException When the operation does not succeed.
	 */
	public static function require_success( $result ) {
		if ( ! self::succeeded( $result ) ) {
			$message = $result['recovery_required']
				? __( 'The .htaccess write failed. The file may be incomplete; manual recovery may be required. Do not retry blindly.', 'wpmastertoolkit' )
				: __( 'The .htaccess change was refused. Check direct filesystem access, file permissions, and plugin section markers before retrying.', 'wpmastertoolkit' );
			throw new RuntimeException( esc_html( $message . ' [' . $result['status'] . ':' . $result['code'] . ']' ) );
		}
		return true;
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
	 * Transform under a live-inode lock, then perform one checked direct write.
	 *
	 * @param string|null $rules Rules to set, or null to remove the section.
	 * @param string      $id Section identifier.
	 * @param string|null $expected_source Optional preflight snapshot.
	 * @return array Outcome including possible manual-recovery requirements.
	 */
	public static function apply_changes( $rules, $id, $expected_source = null ) {
		global $wp_filesystem;
		if ( ! self::filesystem() ) {
			return self::outcome( 'failed', 'direct_filesystem_required' );
		}
		$path = self::FILE_PATH;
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
			if ( false === $original || ! self::same_file( $stat, $identity ) ) {
				return self::outcome( 'failed', 'invalid_snapshot' );
			}
			if ( null !== $expected_source && $original !== $expected_source ) {
				return self::outcome( 'conflict', 'source_changed' );
			}
			$candidate = self::transform( $original, $rules, $id );
			if ( is_wp_error( $candidate ) ) {
				return self::outcome( 'failed', $candidate->get_error_code() );
			}
			if ( is_wp_error( self::transform( $candidate, null, $id ) ) ) {
				return self::outcome( 'failed', 'invalid_candidate' );
			}
			if ( $original === $candidate ) {
				return self::outcome( 'unchanged' );
			}
			clearstatcache( true, $path );
			if ( ! self::same_file( $identity, lstat( $path ) ) || is_link( $path ) || $original !== $wp_filesystem->get_contents( $path ) ) {
				return self::outcome( 'conflict', 'source_changed' );
			}
			$writing = true;
			$written = $wp_filesystem->put_contents( $path, $candidate, $identity['mode'] & 0777 );
			clearstatcache( true, $path );
			if ( ! $written || ! self::same_file( $identity, lstat( $path ), false ) || is_link( $path ) || $candidate !== $wp_filesystem->get_contents( $path ) ) {
				return self::outcome( 'failed', 'write_failed_manual_recovery', true );
			}
			return self::outcome( 'committed' );
		} catch ( Throwable $error ) {
			return self::outcome( 'failed', $writing ? 'write_failed_manual_recovery' : 'preparation_failed', $writing );
		} finally {
			flock( $handle, LOCK_UN );
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release the native lock handle.
			fclose( $handle );
		}
	}

	/**
	 * Compare inode identity and optionally content modification metadata.
	 *
	 * @param array       $before Original metadata.
	 * @param array|false $after Current metadata.
	 * @param bool        $include_content Whether size and timestamps must match.
	 * @return bool
	 */
	private static function same_file( $before, $after, $include_content = true ) {
		$keys = array( 'dev', 'ino', 'mode', 'nlink', 'uid', 'gid' );
		if ( $include_content ) {
			$keys = array_merge( $keys, array( 'size', 'mtime', 'ctime' ) );
		}
		foreach ( $keys as $key ) {
			if ( ! isset( $before[ $key ], $after[ $key ] ) || $before[ $key ] !== $after[ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check supported content and marker structure, not Apache directive syntax.
	 *
	 * @return bool
	 */
	public static function validate_htaccess() {
		global $wp_filesystem;
		if ( ! self::filesystem() ) {
			return false;
		}
		$source = $wp_filesystem->get_contents( self::FILE_PATH );
		return is_string( $source ) && ! is_wp_error( self::transform( $source, null, 'validation' ) );
	}

	/**
	 * Retire known legacy backups on an authorized administrator visit.
	 *
	 * @return void
	 */
	public static function maybe_cleanup_legacy_backups() {
		$option = 'wpmastertoolkit_htaccess_backups_removed';
		if ( ! current_user_can( 'manage_options' ) || get_option( $option ) ) {
			return;
		}
		if ( ! self::cleanup_legacy_backups() ) {
			WPMastertoolkit_Logs::add_error( 'Htaccess backup migration: cleanup_incomplete' );
			return;
		}
		update_option( $option, true, false );
		$errors = get_option( 'wpmastertoolkit_private_folder_errors', array() );
		if ( is_array( $errors ) && isset( $errors['htaccess-backup'] ) ) {
			unset( $errors['htaccess-backup'] );
			update_option( 'wpmastertoolkit_private_folder_errors', $errors, false );
		}
	}

	/**
	 * Delete only known backups and verified generated files, never recursively.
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
		$folder = $parent . '/htaccess-backup';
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
			if ( ! preg_match( '/\Ahtaccess_[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]{2}-[0-9]{2}-[0-9]{2}\.bak\z/', $name ) ) {
				continue;
			}
			$path = $folder . '/' . $name;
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
		$generated = array(
			'.htaccess'  => "deny from all\n",
			'index.html' => '',
			'index.php'  => '<?php // Silence is golden.',
		);
		foreach ( $remaining as $name => $file ) {
			$path = $folder . '/' . $name;
			if ( ! array_key_exists( $name, $generated ) || is_link( $path ) || ! $wp_filesystem->is_file( $path ) || $generated[ $name ] !== $wp_filesystem->get_contents( $path ) ) {
				return false;
			}
		}
		foreach ( $remaining as $name => $file ) {
			if ( ! $wp_filesystem->delete( $folder . '/' . $name, false, 'f' ) ) {
				return false;
			}
		}
		return $wp_filesystem->rmdir( $folder, false );
	}
}
