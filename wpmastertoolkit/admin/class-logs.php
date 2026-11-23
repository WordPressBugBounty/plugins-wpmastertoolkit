<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * The class responsible for handling the logs.
 *
 * @link       https://webdeclic.com
 * @since      2.0.0
 *
 * @package           WPMastertoolkit
 * @subpackage WP-Mastertoolkit/admin
 */
class WPMastertoolkit_Logs {

	private $header_title;
	private $disable_form;

	/**
     * Initialize the class
	 * 
	 * @since 2.21.0
     */
    public function class_init() {
        $this->header_title = esc_html__( 'Logs', 'wpmastertoolkit' );
		wpmastertoolkit_register_private_folder( 'logs' );
		if ( is_dir( WP_CONTENT_DIR . '/wpmastertoolkit/logs' ) ) {
			self::get_log_directory();
		}
    }

	/**
	 * Enqueue scripts and styles
	 * 
	 * @since	2.21.0
	 */
	public function enqueue_scripts( $hook_suffix ) {

		if ( $hook_suffix === 'wpmastertoolkit_page_wpmastertoolkit-logs' ) {
			$logs_assets = include( WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/assets/build/pro/page-logs.asset.php' );
			wp_enqueue_style( WPMASTERTOOLKIT_PLUGIN_SETTINGS . '.logs', WPMASTERTOOLKIT_PLUGIN_URL . 'admin/assets/build/pro/page-logs.css', array(), $logs_assets['version'], 'all' );
			wp_enqueue_script( WPMASTERTOOLKIT_PLUGIN_SETTINGS . '.logs', WPMASTERTOOLKIT_PLUGIN_URL . 'admin/assets/build/pro/page-logs.js', $logs_assets['dependencies'], $logs_assets['version'], true );
			wp_localize_script(
				WPMASTERTOOLKIT_PLUGIN_SETTINGS . '.logs',
				'wpmastertoolkit_logs_ajax',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'wpmastertoolkit_logs' ),
					'i18n'    => array(
						'no_log_files'          => esc_html__( 'No log files available.', 'wpmastertoolkit' ),
						'select_log_file'       => esc_html__( 'Select a log file', 'wpmastertoolkit' ),
						'error_loading_files'   => esc_html__( 'Error loading log files', 'wpmastertoolkit' ),
						'error_loading_content' => esc_html__( 'Error loading log content', 'wpmastertoolkit' ),
						'error_downloading'     => esc_html__( 'Error downloading log file', 'wpmastertoolkit' ),
						'select_file_first'     => esc_html__( 'Please select a log file first', 'wpmastertoolkit' ),
						'delete_older_than'     => esc_html__( 'Delete logs older than how many days?', 'wpmastertoolkit' ),
						'enter_valid_days'      => esc_html__( 'Please enter a valid number of days', 'wpmastertoolkit' ),
						'enter_number_days'     => esc_html__( 'Please enter a number of days', 'wpmastertoolkit' ),
						'confirm_delete_1'      => esc_html__( 'Are you sure you want to delete logs older than', 'wpmastertoolkit' ),
            			'confirm_delete_2'      => esc_html__( 'days?', 'wpmastertoolkit' ),
						'error_clearing'        => esc_html__( 'Error clearing logs', 'wpmastertoolkit' ),
						'new_entries'           => esc_html__( 'New entries detected', 'wpmastertoolkit' ),
            			'no_new_entries'        => esc_html__( 'No new entries', 'wpmastertoolkit' ),
					),
				)
			);
		}
	}

	/**
	 * Add the logs submenu page
	 *
	 * @since	2.21.0
	 */
	public function add_logs_submenu() {
		if ( wpmastertoolkit_is_pro() ) {
			add_submenu_page(
				'wp-mastertoolkit-settings',
				esc_html__( 'Logs', 'wpmastertoolkit' ),
				esc_html__( 'Logs', 'wpmastertoolkit' ),
				'manage_options',
				'wpmastertoolkit-logs',
				array( $this, 'render_logs_page' )
			);
		}
	}

	/**
	 * Render the manage logs page
	 *
	 * @since	2.21.0
	 */
	public function render_logs_page() {
		$this->disable_form = true;
		
		include WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/templates/core/submenu/header.php';
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/templates/pro/page-logs.php';
		include WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/templates/core/submenu/footer.php';
	}

	/**
	 * AJAX handler to get log files
	 * 
	 * @since	2.21.0
	 */
	public function ajax_get_log_files() {

		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'wpmastertoolkit_logs' ) ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'Invalid nonce. Please refresh the page and try again.', 'wpmastertoolkit' ),
			) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'wpmastertoolkit' ) ) );
		}

		$log_dir = self::get_log_directory( false );
		if ( false === $log_dir ) {
			wp_send_json_error( array( 'message' => __( 'Unable to prepare the log directory.', 'wpmastertoolkit' ) ) );
		}

		if ( ! file_exists( $log_dir ) ) {
			wp_send_json_success( array( 'files' => array() ) );
		}

		$files     = glob( $log_dir . '/*.log' );
		$log_files = array();

		foreach ( $files as $file ) {
			$filename = basename( $file );
			$filesize = filesize( $file );
			$modified = filemtime( $file );
			
			$log_files[] = array(
				'name'               => $filename,
				'path'               => $filename,
				'size'               => size_format( $filesize ),
				'size_bytes'         => $filesize,
				'modified'           => wp_date( 'Y-m-d H:i:s', $modified ),
				'modified_timestamp' => $modified,
			);
		}

		// Sort files by modified timestamp in descending order (newest first)
		usort( $log_files, function( $a, $b ) {
			return $b['modified_timestamp'] - $a['modified_timestamp'];
		} );

		wp_send_json_success( array( 'files' => $log_files ) );
	}

	/**
	 * Resolve a readable log file inside the logs directory.
	 *
	 * @since 2.21.0
	 *
	 * @param mixed $file_name Log file name.
	 * @return string|false Canonical log file path, or false when invalid.
	 */
	private function get_log_file_path( $file_name ) {
		if ( ! is_string( $file_name ) || '' === $file_name ) {
			return false;
		}

		$sanitized_file_name = sanitize_file_name( $file_name );
		if (
			$sanitized_file_name !== $file_name
			|| false !== strpos( $file_name, '/' )
			|| false !== strpos( $file_name, '\\' )
			|| $file_name !== wp_basename( $file_name )
		) {
			return false;
		}

		if ( 'log' !== strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) ) ) {
			return false;
		}

		$log_dir = self::get_log_directory( false );
		if ( false === $log_dir ) {
			return false;
		}

		$file_path = realpath( $log_dir . '/' . $file_name );
		$log_dir   = realpath( $log_dir );

		if ( false === $log_dir || false === $file_path || ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
			return false;
		}

		$log_dir   = trailingslashit( wp_normalize_path( $log_dir ) );
		$file_path = wp_normalize_path( $file_path );

		if ( 0 !== strpos( $file_path, $log_dir ) ) {
			return false;
		}

		return $file_path;
	}

	/**
	 * AJAX handler to get log content
	 * 
	 * @since	2.21.0
	 */
	public function ajax_get_log_content() {

		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'wpmastertoolkit_logs' ) ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'Invalid nonce. Please refresh the page and try again.', 'wpmastertoolkit' ),
			) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'wpmastertoolkit' ) ) );
		}

		$lines     = (int) sanitize_text_field( wp_unslash( $_POST['lines'] ?? '0' ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file_name = wp_unslash( $_POST['file_name'] ?? '' );
		$file_path = $this->get_log_file_path( $file_name );
		if ( false === $file_path ) {
			wp_send_json_error( array( 'message' => __( 'Invalid filename', 'wpmastertoolkit' ) ) );
		}

		$content = '';
		
		if ( $lines > 0 ) {
			try {
				$file       = new SplFileObject( $file_path, 'r' );
				$file->seek( PHP_INT_MAX );
				$last_line  = $file->key();
				$start_line = max( 0, $last_line - $lines );

				$lines_array = array();
				$file->seek( $start_line );

				while ( ! $file->eof() ) {
					$lines_array[] = $file->current();
					$file->next();
				}
				$content = implode( '', $lines_array );
			} catch ( RuntimeException $exception ) {
				wp_send_json_error( array( 'message' => __( 'Unable to read log file', 'wpmastertoolkit' ) ) );
			}
		} else {
			$content = file_get_contents( $file_path );
			if ( false === $content ) {
				wp_send_json_error( array( 'message' => __( 'Unable to read log file', 'wpmastertoolkit' ) ) );
			}
		}

		$file_size = filesize( $file_path );
		if ( false === $file_size ) {
			wp_send_json_error( array( 'message' => __( 'Unable to read log file', 'wpmastertoolkit' ) ) );
		}

		wp_send_json_success( array(
			'content'   => $content,
			'file_name' => $file_name,
			'size'      => size_format( $file_size ),
		) );
	}

	/**
	 * AJAX handler to clear log files older than a certain number of days
	 * 
	 * @since	2.21.0
	 */
	public function ajax_clear_log_files() {

		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'wpmastertoolkit_logs' ) ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'Invalid nonce. Please refresh the page and try again.', 'wpmastertoolkit' ),
			) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'wpmastertoolkit' ) ) );
		}

		$days = (int) sanitize_text_field( wp_unslash( $_POST['days'] ?? '30' ) );
		
		$deleted_count = 0;
		$log_dir       = self::get_log_directory( false );
		if ( false === $log_dir ) {
			wp_send_json_error( array( 'message' => __( 'Unable to prepare the log directory.', 'wpmastertoolkit' ) ) );
		}

		if ( file_exists( $log_dir ) ) {
			$files      = glob( $log_dir . '/*.log' );
			$time_limit = time() - ( $days * 24 * 60 * 60 );

			foreach ( $files as $file ) {
				if ( is_file( $file ) && filemtime( $file ) < $time_limit ) {
					if ( wp_delete_file( $file ) ) {
						$deleted_count++;
					}
				}
			}
    	}

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d is the number of deleted log files */
				__( '%d log file(s) deleted successfully.', 'wpmastertoolkit' ),
				$deleted_count
			),
			'deleted_count' => $deleted_count,
		) );
	}

	/**
	 * AJAX handler to get log stream (new content since last check)
	 * 
	 * @since	2.21.0
	 */
	public function ajax_get_log_stream() {

		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'wpmastertoolkit_logs' ) ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'Invalid nonce. Please refresh the page and try again.', 'wpmastertoolkit' ),
			) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'wpmastertoolkit' ) ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file_name = wp_unslash( $_POST['file_name'] ?? '' );
		$last_size = (int) sanitize_text_field( wp_unslash( $_POST['last_size'] ?? '0' ) );

		if ( empty( $file_name ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid filename', 'wpmastertoolkit' ) ) );
		}

		$log_path = $this->get_log_file_path( $file_name );
		if ( false === $log_path ) {
			wp_send_json_success( array( 
				'content'         => '',
				'current_size'    => 0,
				'has_new_content' => false,
			) );
		}

		$current_size   = filesize( $log_path );
		$new_content    = '';
		$has_new_content = false;
		if ( false === $current_size ) {
			wp_send_json_success( array(
				'content'         => '',
				'current_size'    => 0,
				'has_new_content' => false,
			) );
		}

		if ( $current_size > $last_size ) {
			$has_new_content = true;

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			$file = fopen( $log_path, 'r' );
			if ( false === $file || 0 !== fseek( $file, $last_size ) ) {
				if ( is_resource( $file ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					fclose( $file );
				}

				wp_send_json_success( array(
					'content'         => '',
					'current_size'    => $current_size,
					'has_new_content' => false,
				) );
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$new_content = fread( $file, $current_size - $last_size );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $file );

			if ( false === $new_content ) {
				$new_content     = '';
				$has_new_content = false;
			}
		}

		wp_send_json_success( array(
			'content'         => $new_content,
			'current_size'    => $current_size,
			'has_new_content' => $has_new_content,
		) );
	}

	/**
	 * add notice
	 * 
	 * @since    2.0.0
	 */
	public static function add_notice( $message ) {
		$message = 'NOTICE: ' . $message;
		self::add_log( $message );
	}

	/**
	 * add error
	 * 
	 * @since    2.0.0
	 */
	public static function add_error( $message ) {
		$message = 'ERROR: ' . $message;
		self::add_log( $message );
	}

	/**
	 * add warning
	 * 
	 * @since    2.21.0
	 */
	public static function add_warning( $message ) {
		$message = 'WARNING: ' . $message;
		self::add_log( $message );
	}

	/**
	 * add debug
	 * 
	 * @since    2.21.0
	 */
	public static function add_debug( $message ) {
		$message = 'DEBUG: ' . $message;
		self::add_log( $message );
	}

	/**
	 * add log
	 * 
	 * @since    2.0.0
	 */
	public static function add_log( $message ) {
		$log_dir = self::get_log_directory();
		if ( false === $log_dir ) {
			return;
		}

		$file_path = $log_dir . '/' . self::get_log_filename( 'wpmtk-' . wp_date( 'Y-m-d' ) );
		//phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
		$message   = '[' . wp_date( 'd-M-Y H:i:s' ) . '] ' . print_r( $message, true ) . "\n";

		//phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( $message, 3, $file_path );
	}

	/**
	 * Get a keyed filename for a log ID.
	 *
	 * @param string $file_id Log ID without its extension.
	 * @return string
	 */
	private static function get_log_filename( $file_id ) {
		return $file_id . '-' . hash_hmac( 'md5', $file_id, wp_salt( 'auth' ) ) . '.log';
	}

	/**
	 * Prepare protection files and rename legacy logs without overwriting history.
	 *
	 * @param bool $for_write Whether protection is required for writing.
	 * @return string|false Log directory, or false when preparation fails.
	 */
	private static function get_log_directory( $for_write = true ) {
		global $wp_filesystem;
		static $prepared_directory = null;

		if ( null !== $prepared_directory ) {
			return $prepared_directory;
		}

		wpmastertoolkit_register_private_folder( 'logs' );
		$log_dir = wpmastertoolkit_folders() . '/logs';
		if ( ! wpmastertoolkit_protect_private_folder( 'logs' ) ) {
			return ! $for_write && is_dir( $log_dir ) ? $log_dir : false;
		}

		$legacy_files = glob( $log_dir . '/wpmtk-*.log' );
		if ( false === $legacy_files ) {
			return false;
		}

		foreach ( $legacy_files as $legacy_path ) {
			$filename = wp_basename( $legacy_path );
			if ( ! preg_match( '/^wpmtk-\d{4}-\d{2}-\d{2}\.log$/D', $filename ) ) {
				continue;
			}

			if ( is_link( $legacy_path ) || ! is_file( $legacy_path ) ) {
				return false;
			}

			$file_id     = basename( $filename, '.log' );
			$destination = $log_dir . '/' . self::get_log_filename( $file_id );
			if ( $wp_filesystem->exists( $destination ) ) {
				$file_id    .= '-legacy-' . wp_generate_password( 16, false, false );
				$destination = $log_dir . '/' . self::get_log_filename( $file_id );
			}

			if ( ! $wp_filesystem->move( $legacy_path, $destination, false ) ) {
				return $for_write ? false : $log_dir;
			}
		}

		$prepared_directory = $log_dir;

		return $prepared_directory;
	}

	/**
     * Create logs folders
     *
     * @since    2.0.0
     */
    public function create_folders( $folders ) {
        $folders['wpmastertoolkit']['logs'] = array();
        return $folders;
    }
}
