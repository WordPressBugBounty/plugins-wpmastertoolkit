<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://webdeclic.com
 * @since      1.0.0
 *
 * @package    	WPMastertoolkit
 * @subpackage	WP-Mastertoolkit/includes
 */

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    	WPMastertoolkit
 * @subpackage	WPMastertoolkit/includes
 * @author     	Webdeclic <contact@webdeclic.com>
 */
class WPMastertoolkit {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      WPMastertoolkit_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      string    $plugin_name    The string used to uniquely identify this plugin.
	 */
	protected $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      string    $version    The current version of the plugin.
	 */
	protected $version;

	/**
	 * Define the core functionality of the plugin.
	 *
	 * Set the plugin name and the plugin version that can be used throughout the plugin.
	 * Load the dependencies, define the locale, and set the hooks for the admin area and
	 * the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {
		if ( defined( 'WPMASTERTOOLKIT_VERSION' ) ) {
			$this->version = WPMASTERTOOLKIT_VERSION;
		} else {
			$this->version = '1.0.0';
		}
		$this->plugin_name = 'wpmastertoolkit';

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();

	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - WPMastertoolkit_Loader. Orchestrates the hooks of the plugin.
	 * - WPMastertoolkit_i18n. Defines internationalization functionality.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function load_dependencies() {

		/**
		 * The class responsible for loading composer dependencies.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'includes/vendor/autoload.php';

		/**
		 * The class responsible for orchestrating the actions and filters of the
		 * core plugin.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'includes/class-wp-mastertoolkit-loader.php';
		
		/**
		 * The global functions for this plugin
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'includes/global-functions.php';

		/**
		 * The class responsible for defining internationalization functionality
		 * of the plugin.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'includes/class-wp-mastertoolkit-i18n.php';

		/**
		 * The class responsible for handling the logs.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-logs.php';

		/**
		 * The class responsible for stocking the data of the modules.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-modules-data.php';

		/**
		 * The class responsible for module state transitions.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-module-manager.php';

		/**
		 * The class responsible for guided onboarding presets.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-onboarding-presets.php';

		/**
		 * The class responsible for guided onboarding.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-onboarding.php';

		/**
		 * The class responsible for handling the options of the plugin.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-handle-options.php';

		/**
		 * The class responsible of settings.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-settings.php';

		/**
		 * The class responsible of stats.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-stats.php';

		/**
		 * The class responsible for handling the surecart.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-surecart.php';

		/**
		 * The class responsible for handling the WP config.
		 */
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-wp-config.php';
		require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-htaccess.php';

		$this->loader = new WPMastertoolkit_Loader();

	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Uses the WPMastertoolkit_i18n class in order to set the domain and to register the hook
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function set_locale() {

		$plugin_i18n = new WPMastertoolkit_i18n();

		$this->loader->add_action( 'plugins_loaded', $plugin_i18n, 'load_plugin_textdomain' );

	}

	/**
	 * Register all of the hooks related to the admin area functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_admin_hooks() {

		$wpmastertoolkit_logs = new WPMastertoolkit_Logs();
		$this->loader->add_action( 'init', $wpmastertoolkit_logs, 'class_init' );
		$this->loader->add_action( 'admin_enqueue_scripts', $wpmastertoolkit_logs, 'enqueue_scripts' );
		$this->loader->add_action( 'admin_menu', $wpmastertoolkit_logs, 'add_logs_submenu', 9999 );
		$this->loader->add_action( 'wp_ajax_wpmastertoolkit_get_log_files', $wpmastertoolkit_logs, 'ajax_get_log_files' );
		$this->loader->add_action( 'wp_ajax_wpmastertoolkit_get_log_content', $wpmastertoolkit_logs, 'ajax_get_log_content' );
		$this->loader->add_action( 'wp_ajax_wpmastertoolkit_clear_log_files', $wpmastertoolkit_logs, 'ajax_clear_log_files' );
		$this->loader->add_action( 'wp_ajax_wpmastertoolkit_get_log_stream', $wpmastertoolkit_logs, 'ajax_get_log_stream' );

		$wpmastertoolkit_settings = new WPMastertoolkit_Settings( $this->get_plugin_name(), $this->get_version() );
		$this->loader->add_action( 'admin_enqueue_scripts', $wpmastertoolkit_settings, 'enqueue_scripts' );
		$this->loader->add_action( 'admin_menu', $wpmastertoolkit_settings, 'add_settings_menu' );
		$this->loader->add_action( 'admin_init', $wpmastertoolkit_settings, 'settings_submit_button' );
		$this->loader->add_action( 'init', $wpmastertoolkit_settings, 'add_shortcodes' );
		$this->loader->add_action( 'init', $wpmastertoolkit_settings, 'schedule_cron_event' );
		$this->loader->add_action( 'wpmastertoolkit_daily_regenerate_assets', $wpmastertoolkit_settings, 'cron_regenerate_assets' );
		$this->loader->add_action( 'wp_ajax_wpmastertoolkit_regenerate_assets', $wpmastertoolkit_settings, 'ajax_regenerate_assets' );
		$this->loader->add_action( 'wp_ajax_wpmastertoolkit_get_system_info', $wpmastertoolkit_settings, 'ajax_get_system_info' );
		$this->loader->add_action( 'admin_notices', $wpmastertoolkit_settings, 'module_update_notice' );
		$this->loader->add_filter( 'removable_query_args', $wpmastertoolkit_settings, 'filter_removable_query_args' );

		$wpmastertoolkit_onboarding = new WPMastertoolkit_Onboarding();
		$this->loader->add_action( 'admin_init', $wpmastertoolkit_onboarding, 'ensure_state', 1 );
		$this->loader->add_action( 'admin_init', $wpmastertoolkit_onboarding, 'maybe_redirect', 20 );
		$this->loader->add_action( 'admin_menu', $wpmastertoolkit_onboarding, 'register_page' );
		$this->loader->add_action( 'admin_enqueue_scripts', $wpmastertoolkit_onboarding, 'enqueue_assets' );
		$this->loader->add_action( 'admin_notices', $wpmastertoolkit_onboarding, 'admin_notice' );
		$this->loader->add_filter( 'admin_body_class', $wpmastertoolkit_onboarding, 'body_class' );
		$this->loader->add_action( 'admin_post_wpmastertoolkit_apply_onboarding', $wpmastertoolkit_onboarding, 'handle_apply' );
		$this->loader->add_action( 'admin_post_wpmastertoolkit_skip_onboarding', $wpmastertoolkit_onboarding, 'handle_skip' );

		$wpmastertoolkit_surecart = new WPMastertoolkit_Surecart();
		$this->loader->add_action( 'init', $wpmastertoolkit_surecart, 'init_surecart', 1 );
		$this->loader->add_action( 'admin_init', $wpmastertoolkit_surecart, 'check_license' );
		$this->loader->add_action( 'admin_notices', $wpmastertoolkit_surecart, 'show_license_notice' );
		$this->loader->add_action( 'admin_enqueue_scripts', $wpmastertoolkit_surecart, 'enqueue_scripts_styles' );
		$this->loader->add_action( 'wpmastertoolkit_licensing/after_submit_section', $wpmastertoolkit_surecart, 'show_warning_if_new_version' );
		$this->loader->add_action( 'wpmastertoolkit_licensing/license_activated', $wpmastertoolkit_surecart, 'after_activated' );
		$this->loader->add_action( 'wpmastertoolkit_licensing/license_deactivated', $wpmastertoolkit_surecart, 'after_deactivated' );
		$this->loader->add_filter( 'plugin_action_links_' . WPMASTERTOOLKIT_BASENAME, $this, 'add_upgrade_plugin_action_link' );
		$this->loader->add_filter( 'network_admin_plugin_action_links_' . WPMASTERTOOLKIT_BASENAME, $this, 'add_upgrade_plugin_action_link' );

		$this->loader->add_action( 'admin_init', 'WPMastertoolkit_WP_Config', 'maybe_cleanup_legacy_backups' );
		$this->loader->add_action( 'admin_init', 'WPMastertoolkit_Htaccess', 'maybe_cleanup_legacy_backups' );
	}

	/**
	 * Add an upgrade link to the plugin actions list.
	 *
	 * @since 2.23.3
	 *
	 * @param array $links Plugin action links.
	 * @return array
	 */
	public function add_upgrade_plugin_action_link( $links ) {
		if ( wpmastertoolkit_is_pro() ) {
			return $links;
		}

		$upgrade_url = wpmastertoolkit_get_tracked_url(
			__( 'https://wpmastertoolkit.com/en/products-2/wpmastertoolkit-pro/', 'wpmastertoolkit' ),
			'upgrade-pro',
			'plugins-list-upgrade'
		);

		$links['wpmastertoolkit-upgrade-pro'] = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( $upgrade_url ),
			esc_html__( 'Upgrade Pro', 'wpmastertoolkit' )
		);

		return $links;
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since    1.0.0
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 *
	 * @since     1.0.0
	 * @return    string    The name of the plugin.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since     1.0.0
	 * @return    WPMastertoolkit_Loader    Orchestrates the hooks of the plugin.
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @since     1.0.0
	 * @return    string    The version number of the plugin.
	 */
	public function get_version() {
		return $this->version;
	}

}
