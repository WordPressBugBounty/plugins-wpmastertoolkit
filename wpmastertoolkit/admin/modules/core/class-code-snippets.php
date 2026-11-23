<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
/**
 * Module Name: Code Snippets
 * Description: Add custom code snippets to your website.
 * 
 * For disable all snippets, add this line to your wp-config.php:
 * define('WPMASTERTOOLKIT_SNIPPETS_SAFE_MODE', true);
 * 
 * @since 1.2.0
 */
class WPMastertoolkit_Code_Snippets {

    protected $post_type = 'wpmtk_code_snippets';
    private $code_snippets_folder_path;
    /**
     * Verified occurrences awaiting rendering in the current request.
     *
     * @var array
     */
	private $approved_shortcode_occurrences = array();

    /**
     * Invoke the hooks.
     * 
     * @since   1.0.0
     */
    public function __construct() {
        add_action( 'init', array( $this, 'register_cpt_wpmastertoolkit_code_snippets' ) );
        add_action( 'add_meta_boxes', array( $this, 'add_metaboxes' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        add_filter( 'admin_body_class', array( $this, 'admin_body_class' ) );
        add_action( 'save_post_wpmtk_code_snippets', array( $this, 'save_code_snippet' ) );
        add_shortcode( 'wpmtk_code_snippets', array( $this, 'shortcode_wpmtk_code_snippets' ) );
        add_action( 'wp_after_insert_post', array( $this, 'approve_shortcode_content' ), 10, 2 );
        add_filter( 'the_content', array( $this, 'prepare_approved_shortcodes' ), -PHP_INT_MAX );
        add_filter( 'the_content', array( $this, 'render_approved_shortcodes' ), PHP_INT_MAX );

        add_filter( 'manage_wpmtk_code_snippets_posts_columns', array( $this, 'add_custom_columns' ) );
        add_action( 'manage_wpmtk_code_snippets_posts_custom_column', array( $this, 'add_custom_columns_data' ), 10, 2 );

        add_action( 'admin_footer-edit.php', array( $this, 'add_button_regenerate_snippet_file' ) );
        add_action( 'admin_init', array( $this, 'regenerate_snippet_file' ) );
		add_action( 'admin_notices', array( $this, 'snippet_approval_notice' ) );

        add_action( 'before_delete_post', array( $this, 'delete_file_on_delete_code_snippet_post' ) );

        // filter post excerpt when saved
        add_filter( 'wp_insert_post_data', array( $this, 'filter_post_data' ), 10, 2 );

        add_filter( 'wpmastertoolkit/folders', array( $this, 'create_folders' ) );
		wpmastertoolkit_register_private_folder( 'code-snippets' );
        
		if ( did_action( 'plugins_loaded' ) ) {
			$this->snippets_loader();
		} else {
			add_action( 'plugins_loaded', array( $this, 'snippets_loader' ), -PHP_INT_MAX );
		}
    }

    /**
     * create_folders
     *
     * @param  mixed $folders
     * @return void
     */
    public function create_folders( $folders ) {
        $folders['wpmastertoolkit']['code-snippets'] = array();
        return $folders;
    }
    
    /**
     * get_code_snippet_types
     *
	 * @param int $post_id Existing snippet ID, or zero for a new snippet.
     * @return array
     */
    public function get_code_snippet_types( $post_id = 0 ){
        $types = array(
            'include'   => array(
                'label'       => __( 'Include file', 'wpmastertoolkit' ),
                'icon'        => 'dashicons-media-default',
                'description' => __("The code will be included in your website. You can used add_action or add_filter in this type of snippet. The code is included before WordPress hooks.", "wpmastertoolkit" )
            ),
            'shortcode' => array(
                'label'       => __( 'Shortcode', 'wpmastertoolkit' ),
                'icon'        => 'dashicons-shortcode',
                'description' => __("The code will be used as a shortcode. Don't use WordPress hooks in this method.", "wpmastertoolkit" )
            ),
        );
        if ( ! $post_id || 'shortcode' !== $this->get_snippet_setting( $post_id, 'type' ) ) {
            unset( $types['shortcode'] );
        }
        return $types;
    }
    
    /**
     * register_cpt_wpmastertoolkit_code_snippets
     *
     * @return void
     */
    public function register_cpt_wpmastertoolkit_code_snippets(){
        $labels = array(
            'name'                  => _x( 'Code Snippets', 'Post Type General Name', 'wpmastertoolkit' ),
            'singular_name'         => _x( 'Code Snippets', 'Post Type Singular Name', 'wpmastertoolkit' ),
            'menu_name'             => __( 'Code Snippets', 'wpmastertoolkit' ),
            'name_admin_bar'        => __( 'Code Snippets', 'wpmastertoolkit' ),
            'archives'              => __( 'Snippet Archives', 'wpmastertoolkit' ),
            'attributes'            => __( 'Snippet Attributes', 'wpmastertoolkit' ),
            'parent_item_colon'     => __( 'Parent Snippet:', 'wpmastertoolkit' ),
            'all_items'             => __( 'All Snippets', 'wpmastertoolkit' ),
            'add_new_item'          => __( 'Add New Snippet', 'wpmastertoolkit' ),
            'add_new'               => __( 'Add New', 'wpmastertoolkit' ),
            'new_item'              => __( 'New Snippet', 'wpmastertoolkit' ),
            'edit_item'             => __( 'Edit Snippet', 'wpmastertoolkit' ),
            'update_item'           => __( 'Update Snippet', 'wpmastertoolkit' ),
            'view_item'             => __( 'View Snippet', 'wpmastertoolkit' ),
            'view_items'            => __( 'View Snippets', 'wpmastertoolkit' ),
            'search_items'          => __( 'Search Snippet', 'wpmastertoolkit' ),
            'not_found'             => __( 'Not found', 'wpmastertoolkit' ),
            'not_found_in_trash'    => __( 'Not found in Trash', 'wpmastertoolkit' ),
            'featured_image'        => __( 'Featured Image', 'wpmastertoolkit' ),
            'set_featured_image'    => __( 'Set featured image', 'wpmastertoolkit' ),
            'remove_featured_image' => __( 'Remove featured image', 'wpmastertoolkit' ),
            'use_featured_image'    => __( 'Use as featured image', 'wpmastertoolkit' ),
            'insert_into_item'      => __( 'Insert into snippet', 'wpmastertoolkit' ),
            'uploaded_to_this_item' => __( 'Uploaded to this snippet', 'wpmastertoolkit' ),
            'items_list'            => __( 'Snippets list', 'wpmastertoolkit' ),
            'items_list_navigation' => __( 'Snippets list navigation', 'wpmastertoolkit' ),
            'filter_items_list'     => __( 'Filter snippet list', 'wpmastertoolkit' ),
        );

        $args = array(
            'label'                 => __( 'Code Snippets', 'wpmastertoolkit' ),
            'description'           => __( 'Add custom code snippets to your website.', 'wpmastertoolkit' ),
            'labels'                => $labels,
            'supports'              => array( 'title' ),
            'taxonomies'            => array(),
            'hierarchical'          => false,
            'public'                => false,
            'show_ui'               => true,
            'show_in_menu'          => true,
            'menu_position'         => 101,
            'menu_icon'             => 'dashicons-editor-code',
            'show_in_admin_bar'     => true,
            'show_in_nav_menus'     => false,
            'can_export'            => true,
            'has_archive'           => false,
            'exclude_from_search'   => true,
            'publicly_queryable'    => false,
            'capability_type'       => 'page',
            'capabilities'          => array(
                'edit_post'          => 'manage_options',
                'read_post'          => 'manage_options',
                'delete_post'        => 'manage_options',
                'edit_posts'         => 'manage_options',
                'edit_others_posts'  => 'manage_options',
                'publish_posts'      => 'manage_options',
                'read_private_posts' => 'manage_options',
            ),
            'show_in_rest'          => false,
            'rewrite'               => false,
        );
        register_post_type( 'wpmtk_code_snippets', $args );
    }
    
    /**
     * add_metaboxes
     *
     * @return void
     */
    public function add_metaboxes(){
        $php_logo = file_get_contents( WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/images/php-logo.svg' );

        add_meta_box(
            'wpmtk_code_snippets_metabox',
            $php_logo . __( 'Code editor', 'wpmastertoolkit' ),
            array( $this, 'render_code_snippets_metabox' ),
            'wpmtk_code_snippets',
            'normal',
            'high'
        );
        
        add_meta_box(
            'wpmtk_code_snippets_informations_metabox',
            'ℹ️ ' . __( 'Informations', 'wpmastertoolkit' ),
            array( $this, 'render_code_snippets_informations_metabox' ),
            'wpmtk_code_snippets',
            'normal',
            'default'
        );

        remove_meta_box( 'submitdiv', 'wpmtk_code_snippets', 'side' );

        add_meta_box(
            'submitdiv',
            __( 'Settings', 'wpmastertoolkit' ),
            array( $this, 'post_submit_meta_box' ),
            'wpmtk_code_snippets',
            'side',
            'high'
        );

        // add excerpt metabox with custom title
        add_meta_box(
            'postexcerpt',
            __( 'Snippet Description', 'wpmastertoolkit' ),
            'post_excerpt_meta_box',
            'wpmtk_code_snippets',
            'side',
            'default'
        );
    }
    
    /**
     * render_code_snippets_metabox
     *
     * @param  mixed $post
     * @return void
     */
    public function render_code_snippets_metabox( $post ){
		wp_nonce_field( 'wpmastertoolkit_save_code_snippet_' . $post->ID, 'wpmastertoolkit_code_snippet_nonce' );
        $code_snippet       = get_post_field( 'post_content', $post->ID, 'raw' );
		// fallback for older versions
		if ( ! $code_snippet ) {
			$code_snippet = get_post_meta( $post->ID, 'code_snippet', true );
		}
        $code_snippet_error = get_post_meta( $post->ID, 'code_snippet_error', true );
        if( !empty($code_snippet_error) ){
            // add notice
            $line = $code_snippet_error->get_error_data()['line'] ?? 1;
            ?>
            <div class="notice notice-error is-dismissible">
                <p><?php esc_html_e( "Snippet Error:", "wpmastertoolkit" ); ?> <?php echo esc_html( $code_snippet_error->get_error_message() ); ?> <b><?php printf( esc_html( "on line %s.", "wpmastertoolkit" ), (int) $line - 1 ); ?></b></p>
            </div>
            <?php
        }
        $placeholder = "// ". __('Exemple of Include file content', "wpmastertoolkit" ) ."\n";
        $placeholder .= "add_action('wp_head', 'my_custom_function');\n";
        $placeholder .= "function my_custom_function(){\n";
        $placeholder .= "    echo 'Hello World';\n";
        $placeholder .= "}\n";
        $placeholder .= "// ". __('END Exemple of Include file content', "wpmastertoolkit" ) ."\n\n";
        $placeholder .= "// ". __('Exemple of Shortcode content', "wpmastertoolkit" ) ."\n";
        $placeholder .= "echo 'Hello World';\n";
        $placeholder .= "// ". __('END Exemple of Shortcode content', "wpmastertoolkit" );

        ?>
        <div class="wpmtk-code-editor-wrap">
            <button type="button" class="wpmtk-code-editor-fullscreen-btn" title="<?php esc_attr_e( 'Toggle fullscreen', 'wpmastertoolkit' ); ?>">
                <span class="dashicons dashicons-fullscreen-alt wpmtk-icon-expand"></span>
                <span class="dashicons dashicons-fullscreen-exit-alt wpmtk-icon-compress"></span>
            </button>
            <textarea name="code_snippet" id="code_snippet" placeholder="<?php echo esc_attr( $placeholder ); ?>" class="widefat" rows="10"><?php echo esc_textarea( $code_snippet ); ?></textarea>
        </div>
        <?php
    }
    
    /**
     * post_submit_meta_box
     *
     * @param  mixed $post
     * @return void
     */
    public function post_submit_meta_box( $post ){
        $publish_label = 'publish' === $post->post_status ? __( 'Update' ) : __( 'Publish' );// phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		$snippet_type  = $this->get_snippet_setting( $post->ID, 'type' );
        ?>
        <div class="wp-mastertoolkit-code-snippets__settings">
            <div class="wp-mastertoolkit-code-snippets__settings__snippet-status-container">
                <label for="snippet-status"><?php esc_html_e( 'Status', 'wpmastertoolkit' ); ?></label>
                <label class="wp-mastertoolkit__toggle">
                    <input type="hidden" name="snippet_status" value="0">
					<input id="snippet-status" type="checkbox" name="snippet_status" value="1" <?php checked( $this->get_snippet_setting( $post->ID, 'status' ), '1' ); ?>>
                    <span class="wp-mastertoolkit__toggle__slider round"></span>
                </label> 
            </div>
            <div class="wp-mastertoolkit-code-snippets__settings__snippet-type-container">
                <label for="snippet_type"><?php esc_html_e( 'Snippet Type', 'wpmastertoolkit' ); ?></label>
                <select name="snippet_type" id="snippet_type">
                    <?php foreach( $this->get_code_snippet_types( $post->ID ) as $type => $data ): ?>
                        <option value="<?php echo esc_attr( $type ); ?>" <?php selected( $snippet_type, $type ); ?>><?php echo esc_html( $data['label'] ); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if( $snippet_type === 'shortcode' ): ?>
				<p id="wpmtk-shortcode-deprecation" role="note"><?php esc_html_e( 'Shortcode snippets are deprecated for security reasons. Migrate this snippet to Include file as soon as possible. Include-file snippets run during plugin loading, not at the shortcode location; update your code to use appropriate WordPress hooks before switching. After saving as Include file, the Shortcode option will no longer be available.', 'wpmastertoolkit' ); ?></p>
				<p><?php esc_html_e( 'Existing shortcode placements must be reviewed and saved again by an administrator. Only approved post and page content is supported; widgets, page-builder fields, and direct shortcode calls are not supported.', 'wpmastertoolkit' ); ?></p>
				<label for="wpmtk-snippet-shortcode"><?php esc_html_e( 'Legacy shortcode', 'wpmastertoolkit' ); ?></label>
                <input id="wpmtk-snippet-shortcode" type="text" readonly aria-describedby="wpmtk-shortcode-deprecation" value="[wpmtk_code_snippets id='<?php echo esc_attr( $post->ID ); ?>']">
            <?php endif; ?>
        </div>
        <div class="submitbox" id="submitpost">
            <div id="major-publishing-actions">
                    <div id="delete-action">
                        <a class="submitdelete deletion" href="<?php echo esc_attr( get_delete_post_link( $post->ID, '', true ) ); ?>">
							<?php esc_html_e( 'Delete' );// phpcs:ignore WordPress.WP.I18n.MissingArgDomain ?>
						</a>
                    </div>

                <div id="publishing-action">
                    <span class="spinner"></span>
                    <input name="original_publish" type="hidden" id="original_publish" value="<?php esc_attr_e( 'Publish' );// phpcs:ignore WordPress.WP.I18n.MissingArgDomain ?>">
                    <input type="submit" name="publish" id="publish" class="button button-primary button-large" value="<?php echo esc_attr( $publish_label ); ?>">
                </div>
                <div class="clear"></div>
            </div>

        </div>
        <?php
    }
    
    /**
     * render_code_snippets_informations_metabox
     *
     * @param  mixed $post
     * @return void
     */
    public function render_code_snippets_informations_metabox( $post ){
        ?>
        <p><?php esc_html_e( "⚠️ Warning: Please be careful when adding custom code snippets. Incorrect code can break your website.", 'wpmastertoolkit' ); ?></p>
		<p><?php esc_html_e( 'New snippets use Include file. The deprecated Shortcode type is available only for existing shortcode snippets.', 'wpmastertoolkit' ); ?></p>
        <ul>
            <?php foreach( $this->get_code_snippet_types( $post->ID ) as $type => $data ): ?>
                <li>
                    <span class="dashicons <?php echo esc_attr( $data['icon'] ?? '' ); ?>"></span> <?php echo esc_html( $data['label'] ?? '' ); ?> : <?php echo esc_html( $data['description'] ?? '' ); ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <p><?php esc_html_e( 'You can use JS in <script> tag or CSS in <style> tag in your snippet.', 'wpmastertoolkit' ); ?></p>
        <?php
    }

    /**
     * admin_body_class
     *
     * @param  mixed $classes
     * @return void
     */
    public function admin_body_class( $classes ) {
        global $pagenow;
		//phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( $pagenow === 'edit.php' && isset( $_GET['post_type'] ) && $_GET['post_type'] === $this->post_type ) {
            $classes .= ' wpmtk-modern-post-list';
        }
        return $classes;
    }

    /**
     * enqueue_scripts
     *
     * @param  mixed $hook_suffix
     * @return void
     */
    public function enqueue_scripts( $hook_suffix ){
        if ( $hook_suffix === 'edit.php' ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ( get_post_type() !== $this->post_type && ( isset($_GET['post_type']) && $_GET['post_type'] !== $this->post_type ) ) return;

            $assets = include( WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/assets/build/core/modern-post-list.asset.php' );
            wp_enqueue_style( 'WPMastertoolkit_modern_post_list', WPMASTERTOOLKIT_PLUGIN_URL . 'admin/assets/build/core/modern-post-list.css', array(), $assets['version'], 'all' );
        }
        if ( ($hook_suffix === 'post-new.php' || $hook_suffix === 'post.php') && get_post_type() === $this->post_type ){
            
            $code_editor = wp_enqueue_code_editor( array( 
                'type' => 'php',
                'codemirror' => array( 
                    'mode'          => array(
                        "name" => 'php',
                        "startOpen" =>true
                    ),
                    'inputStyle'    => 'textarea',
                    'matchBrackets' => true,
                    'extraKeys'     => [
                        'Alt-F'      => 'findPersistent',
                        'Ctrl-Space' => 'autocomplete',
                        'Ctrl-/'     => 'toggleComment',
                        'Cmd-/'      => 'toggleComment',
                        'Alt-Up'     => 'swapLineUp',
                        'Alt-Down'   => 'swapLineDown',
                    ],
                    // 'gutters'       => [ 'CodeMirror-lint-markers', 'CodeMirror-foldgutter' ],
                    'lint'          => true,
                    'direction'     => 'ltr',
                    'colorpicker'   => [ 'mode' => 'edit' ],
                    'foldOptions'   => [ 'widget' => '...' ],
                    'theme'         => 'wpmastertoolkit',
                    'continueComments' => true,
                ),
            ) );

            $assets = include( WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/assets/build/core/code-snippets.asset.php' );
            wp_enqueue_script( 'wpmastertoolkit-code-snippets', WPMASTERTOOLKIT_PLUGIN_URL . 'admin/assets/build/core/code-snippets.js', $assets['dependencies'], $assets['version'], true );
            wp_enqueue_style( 'wpmastertoolkit-code-snippets', WPMASTERTOOLKIT_PLUGIN_URL . 'admin/assets/build/core/code-snippets.css', array(), $assets['version'], 'all' );
            wp_localize_script( 'wpmastertoolkit-code-snippets', 'wpmastertoolkit_code_snippets', array(
                'code_editor' => $code_editor,
            ) );
        }
    }
    
    /**
     * save_code_snippet
     *
     * @param  mixed $post_id
     * @return void
     */
    public function save_code_snippet( $post_id ){
		global $wpdb;

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['action'] ) || 'editpost' !== $_POST['action'] || 'wpmtk_code_snippets' !== get_post_type( $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['wpmastertoolkit_code_snippet_nonce'] ) || ! is_string( $_POST['wpmastertoolkit_code_snippet_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpmastertoolkit_code_snippet_nonce'] ) ), 'wpmastertoolkit_save_code_snippet_' . $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['code_snippet'], $_POST['snippet_status'], $_POST['snippet_type'] ) || ! is_string( $_POST['code_snippet'] ) || ! is_string( $_POST['snippet_status'] ) || ! is_string( $_POST['snippet_type'] ) ) {
			return;
		}

		$status       = sanitize_text_field( wp_unslash( $_POST['snippet_status'] ) );
		$snippet_type = sanitize_text_field( wp_unslash( $_POST['snippet_type'] ) );
        if ( ! in_array( $status, array( '0', '1' ), true ) || ! array_key_exists( $snippet_type, $this->get_code_snippet_types( $post_id ) ) ) {
			return;
		}

		delete_post_meta( $post_id, '_wpmtk_snippet_approval' );
		delete_post_meta( $post_id, '_wpmtk_snippet_file_hash' );
		update_post_meta( $post_id, '_wpmtk_snippet_type', $snippet_type );

        require_once WPMASTERTOOLKIT_PLUGIN_PATH . 'admin/class-php-code-validator.php';

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Authorized PHP source must be preserved for non-executing parser validation.
        $code_snippet = wp_unslash( $_POST['code_snippet'] );
        $code_snippet = preg_replace('/^<\?php/', '', $code_snippet);

        // remove empty line from the beginning
        $code_snippet = preg_replace('/^\s*[\r\n]/', '', $code_snippet);

        // remove empty line from the end
        $code_snippet = preg_replace('/[\r\n]\s*$/', '', $code_snippet);

        $validator  = new WPMastertoolkit_PHP_Code_Validator( '<?php' . PHP_EOL . $code_snippet );
        $validation = $validator->validate();

        if ( is_wp_error($validation) ) {
            update_post_meta( $post_id, 'code_snippet_error', $validation );
        } else {
            delete_post_meta( $post_id, 'code_snippet_error' );
        }

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$updated = $wpdb->update(
			$wpdb->posts,
			array( 'post_content' => $code_snippet ),
			array( 'ID' => $post_id ),
			array( '%s' ),
			array( '%d' )
		);
		clean_post_cache( $post_id );

		if ( is_wp_error( $validation ) || false === $updated ) {
            $status = 0;
        }

		update_post_meta( $post_id, '_wpmtk_snippet_status', (int) $status );
		delete_post_meta( $post_id, 'snippet_type' );
		delete_post_meta( $post_id, 'snippet_status' );
		if ( ! is_wp_error( $validation ) && false !== $updated ) {
			update_post_meta( $post_id, '_wpmtk_snippet_approval', $this->get_snippet_approval( get_post( $post_id ) ) );
		}

        if( $status == 1 ){
            $this->generate_snippet_file( $post_id );
        } else {
            $this->delete_snippet_file( $post_id );
        }
        $this->delete_all_non_active_snippet_file();
    }
    
    /**
     * filter_post_data
     *
     * @param  mixed $data
     * @param  mixed $postarr
     * @return void
     */
    public function filter_post_data( $data, $postarr ){
        if( isset($data['post_type'] ) && $data['post_type'] === 'wpmtk_code_snippets' ){
            if( isset( $data['post_excerpt']) ) {
                $data['post_excerpt'] = self::remove_unauthorized_caracters( $data['post_excerpt'] );
            }

            if( isset( $data['post_title']) ) {
                $data['post_title'] = self::remove_unauthorized_caracters( $data['post_title'] );
            }
        }
        return $data;
    }
    
    /**
     * remove_unauthorized_caracters
     *
     * @param  mixed $string
     * @return string
     */
    public function remove_unauthorized_caracters( $string ):string {
        $unauthorized = array( 
            '/*', 
            '*/',
            '#',
            '//',
            '<?php', 
        );
        return trim( str_replace( $unauthorized, '', $string ) );
    }
    
    /**
     * get_code_snippets_folder_path
     *
	 * @return string
     */
    public function get_code_snippets_folder_path(){
        if( !empty($this->code_snippets_folder_path) ){
            return $this->code_snippets_folder_path;
        }
		return WP_CONTENT_DIR . '/wpmastertoolkit/code-snippets';
    }
    
    /**
     * get_snippet_file_path
     *
	 * @param mixed       $post_id Snippet post ID.
	 * @param string|null $type Snippet type.
	 * @return string
     */
    public function get_snippet_file_path( $post_id, $type = null ) {
        $code_snippets_folder_path = $this->get_code_snippets_folder_path();
		$type                      = ! empty( $type ) ? $type : get_post_meta( $post_id, '_wpmtk_snippet_type', true );
		if ( ! in_array( $type, array( 'include', 'shortcode' ), true ) || absint( $post_id ) < 1 ) {
			return '';
		}
		return $code_snippets_folder_path . '/' . $type . '-' . absint( $post_id ) . '.php';
	}

	/**
	 * Read legacy settings only for display until an administrator saves them.
	 *
	 * @param int    $post_id Snippet post ID.
	 * @param string $setting Setting name.
	 * @return mixed
	 */
	private function get_snippet_setting( $post_id, $setting ) {
		$key = '_wpmtk_snippet_' . $setting;
		if ( metadata_exists( 'post', $post_id, $key ) ) {
			return get_post_meta( $post_id, $key, true );
		}
		return get_post_meta( $post_id, 'snippet_' . $setting, true );
    }

    /**
     * Format a dynamic value for the generated snippet docblock.
     *
     * @param string $label Field label.
     * @param mixed  $value Field value.
     * @return string
     */
    private function format_snippet_docblock_field( $label, $value ) {
        $value = str_replace( array( "\r\n", "\r" ), "\n", (string) $value );

        if ( '' === trim( $value ) ) {
            return '';
        }

        $value = str_replace( '*/', '* /', $value );
        $lines = explode( "\n", $value );
        $field = ' * ' . $label . array_shift( $lines ) . PHP_EOL;

        foreach ( $lines as $line ) {
            $field .= ' * ' . $line . PHP_EOL;
        }

        return $field;
    }

    /**
     * Get the raw snippet description without display typography filters.
     *
     * @param int $post_id Snippet post ID.
     * @return string
     */
    private function get_snippet_description( $post_id ) {
        $post = get_post( $post_id );

        if ( ! $post instanceof WP_Post ) {
            return '';
        }

        if ( empty( $post->post_excerpt ) ) {
            return '';
		}

        return $post->post_excerpt;
    }
        
	/**
	 * Identify the exact source approved by an administrator.
	 *
	 * @param WP_Post $post Snippet post.
	 * @return string
	 */
	private function get_snippet_approval( $post ) {
		$source = array(
			(int) $post->ID,
			(int) $post->post_author,
			hash( 'sha256', $post->post_content ),
			get_post_meta( $post->ID, '_wpmtk_snippet_type', true ),
		);
		return hash( 'sha256', wp_json_encode( $source ) );
	}

	/**
	 * Get an active snippet whose current source has been approved.
	 *
	 * @param int         $post_id Snippet post ID.
	 * @param string|null $type Required snippet type.
	 * @return WP_Post|false
	 */
	private function get_trusted_snippet( $post_id, $type = null ) {
		if ( $post_id <= 0 ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || $this->post_type !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}

		$author = new WP_User( (int) $post->post_author );
		if ( ! $author->has_cap( 'manage_options' ) ) {
			return false;
		}

		$snippet_type = get_post_meta( $post_id, '_wpmtk_snippet_type', true );
		if ( ! in_array( $snippet_type, array( 'include', 'shortcode' ), true ) || ( null !== $type && $type !== $snippet_type ) || '1' !== get_post_meta( $post_id, '_wpmtk_snippet_status', true ) ) {
			return false;
		}

		$approval = get_post_meta( $post_id, '_wpmtk_snippet_approval', true );
		if ( ! is_string( $approval ) || ! hash_equals( $this->get_snippet_approval( $post ), $approval ) ) {
			return false;
		}

		return $post;
	}

	/**
	 * Verify that the generated file still matches its approved build.
	 *
	 * @param int    $post_id Snippet post ID.
	 * @param string $file_path Generated file path.
	 * @return bool
	 */
	private function is_trusted_snippet_file( $post_id, $file_path ) {
		$expected = get_post_meta( $post_id, '_wpmtk_snippet_file_hash', true );
		if ( ! is_string( $expected ) || '' === $expected || ! is_file( $file_path ) || ! is_readable( $file_path ) || is_link( $file_path ) ) {
			return false;
		}
		$actual = hash_file( 'sha256', $file_path );
		return is_string( $actual ) && hash_equals( $expected, $actual );
	}

    /**
     * generate_snippet_file
     *
	 * @param mixed $post_id Snippet post ID.
	 * @return int|false
     */
    public function generate_snippet_file( $post_id ){
		global $wp_filesystem;

		if ( ! is_admin() || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) || ! $this->get_trusted_snippet( $post_id ) ) {
			return false;
		}

		delete_post_meta( $post_id, '_wpmtk_snippet_file_hash' );
		if ( ! wpmastertoolkit_protect_private_folder( 'code-snippets' ) ) {
			return false;
		}

		$type        = get_post_meta( $post_id, '_wpmtk_snippet_type', true );
        $title       = get_post_field( 'post_title', $post_id, 'raw' );
        $description = $this->get_snippet_description( $post_id );
        
        if( $type == 'shortcode' ){
            $usage = 'Paste this shortcode [wpmtk_code_snippets id="' . $post_id . '"]';
        } else {
            $usage = 'This snippet is included in your website. You can used add_action or add_filter in this type of snippet. The code is included before WordPress hooks.';
        }

		$code_snippet = get_post_field( 'post_content', $post_id, 'raw' );
        $code_snippet = preg_replace('/^<\?php/', '', $code_snippet);
        $code_snippet = preg_replace('/^\s*[\r\n]/', '', $code_snippet);
        $code_snippet = preg_replace('/[\r\n]\s*$/', '', $code_snippet);
        $file_content = '<?php' . PHP_EOL;
        $file_content .= '/**' . PHP_EOL;
        $file_content .= $this->format_snippet_docblock_field( 'Snippet Title: ', $title );
        $file_content .= $this->format_snippet_docblock_field( 'Snippet ID: ', (int) $post_id );
        $file_content .= $this->format_snippet_docblock_field( 'Snippet Description: ', $description );
        $file_content .= $this->format_snippet_docblock_field( 'Snippet type: ', $type );
        $file_content .= $this->format_snippet_docblock_field( 'Usage: ', $usage );
        $file_content .= $this->format_snippet_docblock_field( 'Generated at: ', wp_date('Y-m-d H:i:s') );
        $file_content .= ' *' . PHP_EOL;
        $file_content .= ' * @author This code snippet is generated by WPMasterToolkit' . PHP_EOL;
        $file_content .= $this->format_snippet_docblock_field( '@link ', get_edit_post_link( $post_id, '' ) );
        $file_content .= $this->format_snippet_docblock_field( '@since ', WPMASTERTOOLKIT_VERSION );
        $file_content .= ' *' . PHP_EOL;
        $file_content .= '**/' . PHP_EOL;
        $file_content .= $code_snippet;

        $file_path = $this->get_snippet_file_path( $post_id, $type );
		if ( is_link( $file_path ) || ! $wp_filesystem->put_contents( $file_path, $file_content, FS_CHMOD_FILE ) || $file_content !== $wp_filesystem->get_contents( $file_path ) ) {
			return false;
		}
		update_post_meta( $post_id, '_wpmtk_snippet_file_hash', hash( 'sha256', $file_content ) );
		return strlen( $file_content );
    }
    
    /**
     * delete_snippet_file
     *
     * @param  mixed $post_id
     * @return void
     */
    public function delete_snippet_file( $post_id ){
		delete_post_meta( $post_id, '_wpmtk_snippet_file_hash' );
		foreach ( array( 'include', 'shortcode' ) as $type ) {
			$file_path = $this->get_snippet_file_path( $post_id, $type );
			if ( is_file( $file_path ) ) {
				wp_delete_file( $file_path );
			}
        }
    }
    
    /**
     * generate_all_active_snippets
     *
     * @return void
     */
    public function generate_all_active_snippets() {
        $args = array(
            'post_type' => 'wpmtk_code_snippets',
            'post_status' => 'publish',
            'posts_per_page' => -1,
			//phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query' => array(
                array(
					'key'     => '_wpmtk_snippet_status',
                    'value' => '1',
                    'compare' => '='
                )
            ),
            'fields' => 'ids'
        );
        $snippets = get_posts( $args );
        foreach( $snippets as $snippet_id ){
            $this->generate_snippet_file( $snippet_id );
        }
    }
    
    /**
     * delete_all_files_in_code_snippets_folder
     *
     * @return void
     */
    public function delete_all_non_active_snippet_file(){
        $code_snippets_folder_path = $this->get_code_snippets_folder_path();
        $files = glob( $code_snippets_folder_path . '/*' );
        $args = array(
            'post_type' => 'wpmtk_code_snippets',
            'post_status' => 'publish',
            'posts_per_page' => -1,
			//phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query' => array(
                array(
					'key'     => '_wpmtk_snippet_status',
                    'value' => '1',
                    'compare' => '='
                )
            ),
            'fields' => 'ids'
        );
        $snippets = get_posts( $args );
        $active_snippet_files = array();
        foreach( $snippets as $snippet_id ){
			if ( $this->get_trusted_snippet( $snippet_id ) ) {
				$active_snippet_files[] = $this->get_snippet_file_path( $snippet_id );
			}
        }
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			if ( preg_match( '/^(include|shortcode)-\d+\.php$/', basename( $file ) ) && ! in_array( $file, $active_snippet_files, true ) ) {
                wp_delete_file( $file );
            }
        }
    }
    
    /**
     * snippets_loader
     *
     * @return void
     */
    public function snippets_loader(){
        /**
         * Prevent load on post edit action to avoid already defined function error
         */
        if( 
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
            sanitize_text_field( wp_unslash( $_POST['post_type'] ?? '' ) )  === 'wpmtk_code_snippets' && sanitize_text_field( wp_unslash( $_POST['action'] ?? '' ) ) === 'editpost'
        ) return;

        if( defined('WPMASTERTOOLKIT_SNIPPETS_SAFE_MODE') && WPMASTERTOOLKIT_SNIPPETS_SAFE_MODE === true ) return;
        $code_snippets_folder_path = $this->get_code_snippets_folder_path();
        $files = glob( $code_snippets_folder_path . '/include-*.php' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
            $file_name = str_replace('.php', '', basename( $file ));
			if ( preg_match( '/^include-(\d+)$/', $file_name, $matches ) && $this->get_trusted_snippet( (int) $matches[1], 'include' ) && $this->is_trusted_snippet_file( (int) $matches[1], $file ) ) {
                require_once $file;
            }
        }
    }
    
	/**
	 * Reject shortcode calls without verified containing content.
	 *
	 * @param array $atts Untrusted shortcode attributes.
	 * @return string
	 */
	public function shortcode_wpmtk_code_snippets( $atts ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Direct calls have no verified containing content.
		return '';
	}

	/**
	 * Approve the exact containing content on an authorized save.
	 *
	 * @param int     $post_id Saved post ID.
	 * @param WP_Post $post Saved post.
	 * @return void
	 */
	public function approve_shortcode_content( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}

		delete_post_meta( $post_id, '_wpmtk_shortcode_content_approval' );
		if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) || ! has_shortcode( $post->post_content, 'wpmtk_code_snippets' ) ) {
			return;
		}

		$user_id = get_current_user_id();
		update_post_meta(
			$post_id,
			'_wpmtk_shortcode_content_approval',
			array(
				'user_id' => $user_id,
				'hash'    => $this->get_shortcode_content_hash( $post, $user_id ),
			)
		);
	}

	/**
	 * Sign content approval so writable metadata alone cannot grant execution.
	 *
	 * @param WP_Post $post Containing post.
	 * @param int     $user_id Approving user ID.
	 * @return string
	 */
	private function get_shortcode_content_hash( $post, $user_id ) {
		return hash_hmac( 'sha256', wp_json_encode( array( (int) $post->ID, (int) $user_id, $post->post_content ) ), wp_salt( 'auth' ) );
	}

	/**
	 * Check the saved content and the approving user's current capability.
	 *
	 * @param WP_Post|null $post Containing post.
	 * @return bool
	 */
	private function is_approved_shortcode_content( $post ) {
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return false;
		}

		$approval = get_post_meta( $post->ID, '_wpmtk_shortcode_content_approval', true );
		return is_array( $approval ) && isset( $approval['user_id'], $approval['hash'] ) && is_int( $approval['user_id'] ) && is_string( $approval['hash'] ) && user_can( $approval['user_id'], 'manage_options' ) && hash_equals( $this->get_shortcode_content_hash( $post, $approval['user_id'] ), $approval['hash'] );
	}

	/**
	 * Replace verified source occurrences before blocks and other filters run.
	 *
	 * @param string $content Unfiltered containing content.
	 * @return string
	 */
	public function prepare_approved_shortcodes( $content ) {
		$post = get_post();
		if ( ! $this->is_approved_shortcode_content( $post ) || $post->post_content !== $content ) {
			return $content;
		}

		$replace_occurrence = function ( $matches ) use ( $post ) {
			if ( '[' === $matches[1] || ']' === $matches[6] ) {
				return $matches[0];
			}
				$marker = 'wpmtk-approved-' . wp_generate_password( 48, false, false );
				$this->approved_shortcode_occurrences[ $marker ] = array(
					'post_id' => $post->ID,
					'hash'    => hash( 'sha256', $post->post_content ),
					'atts'    => shortcode_parse_atts( $matches[3] ),
				);
				return $marker;
		};
		$parts              = wp_html_split( $content );
		foreach ( $parts as &$part ) {
			if ( '' !== $part && '<' !== $part[0] ) {
				$part = preg_replace_callback( '/' . get_shortcode_regex( array( 'wpmtk_code_snippets' ) ) . '/s', $replace_occurrence, $part );
			}
		}
		unset( $part );
		return implode( '', $parts );
	}

	/**
	 * Render only markers created from approved source, never injected calls.
	 *
	 * @param string $content Filtered containing content.
	 * @return string
	 */
	public function render_approved_shortcodes( $content ) {
		foreach ( $this->approved_shortcode_occurrences as $marker => $occurrence ) {
			if ( false === strpos( $content, $marker ) ) {
				continue;
			}
			unset( $this->approved_shortcode_occurrences[ $marker ] );
			$post   = get_post( $occurrence['post_id'] );
			$output = '';
			if ( $this->is_approved_shortcode_content( $post ) && hash_equals( $occurrence['hash'], hash( 'sha256', $post->post_content ) ) ) {
				$output = $this->execute_approved_shortcode( $occurrence['atts'] );
			}
			$content = preg_replace( '#<p>\s*' . preg_quote( $marker, '#' ) . '\s*</p>#', $marker, $content );
			$content = str_replace( $marker, $output, $content );
		}
		return $content;
	}

	/**
	 * Execute a verified occurrence using the existing snippet trust checks.
	 *
	 * @param array $atts Verified shortcode attributes.
	 * @return string
	 */
	private function execute_approved_shortcode( $atts ) {
		if ( defined( 'WPMASTERTOOLKIT_SNIPPETS_SAFE_MODE' ) && true === WPMASTERTOOLKIT_SNIPPETS_SAFE_MODE ) {
			return '';
		}

		$atts = shortcode_atts(
			array( 'id' => '' ),
			$atts,
			'wpmtk_code_snippets'
		);

		if ( empty( $atts['id'] ) ) {
			return '';
		}

		if ( ! is_scalar( $atts['id'] ) ) {
			return '';
		}

		$post_id = absint( $atts['id'] );
		if ( ! $this->get_trusted_snippet( $post_id, 'shortcode' ) ) {
			return '';
		}

		$file_path = $this->get_snippet_file_path( $post_id, 'shortcode' );
		if ( ! $this->is_trusted_snippet_file( $post_id, $file_path ) ) {
			return '';
		}

		ob_start();
		include $file_path;
		return ob_get_clean();
	}

    /**
     * add_custom_columns
     *
     * @param  mixed $columns
     * @return void
     */
    public function add_custom_columns( $columns ){
        // add excerpt column
        $columns['snippet_description'] = __( 'Description', 'wpmastertoolkit' );
        $columns['snippet_type']   = __( 'Type', 'wpmastertoolkit' );
        $columns['snippet_status'] = __( 'Status', 'wpmastertoolkit' );
        return $columns;
    }

    /**
     * add_custom_columns_data
     *
     * @param  mixed $column
     * @param  mixed $post_id
     * @return void
     */
    public function add_custom_columns_data( $column, $post_id ){
        switch( $column ){
            case 'snippet_description':
				if ( has_excerpt( $post_id ) ) {
					echo esc_html( get_the_excerpt( $post_id ) );
				}
                break;
            case 'snippet_status':
				$status   = $this->get_trusted_snippet( $post_id ) ? '1' : '0';
                $dashicon = $status === '1' ? 'dashicons-yes' : 'dashicons-no';
                $color    = $status === '1' ? 'green' : 'red';
                ?>
                <div>
                    <span class="dashicons <?php echo esc_attr( $dashicon ); ?>" style="color: <?php echo esc_attr( $color ); ?>"></span>
                </div>
                <?php
                break;
            case 'snippet_type':
				$snippet_type = $this->get_snippet_setting( $post_id, 'type' );
                foreach( $this->get_code_snippet_types( $post_id ) as $type => $data ){
                    if( $snippet_type === $type ){
                        ?>
                        <div>
                            <span class="dashicons <?php echo esc_attr( $data['icon'] ?? '' ); ?>"></span> <?php echo esc_html( $data['label'] ); ?>
                        </div>
                        <?php
                    }
                }
                break;
            default:
                break;
        }
    }
    
    /**
     * add_button_regenerate_snippet_file
     *
     * @return void
     */
    public function add_button_regenerate_snippet_file(){
        global $post_type;
        if( $post_type === 'wpmtk_code_snippets' ){
            $button_label = __( 'Regenerate Snippets Files', 'wpmastertoolkit' );
            ?>
            <script>
                jQuery(document).ready(function($){
                    const add_new_button = $('.page-title-action');
                    const url = new URL(window.location.href);
                    url.searchParams.set('regenerate_snippet_file', 'true');
                    url.searchParams.set('_wpnonce', '<?php echo esc_attr( wp_create_nonce( 'regenerate_snippet_file' ) ); ?>');
                    const regenerate = $('<a href="'+url.href+'" class="page-title-action"><?php echo wp_kses_post( $button_label ); ?></a>');
                    add_new_button.after(regenerate);
                });
            </script>
            <?php
        }
    }

    /**
     * regenerate_snippet_file
     *
     * @return void
     */
    public function regenerate_snippet_file(){
        if( !isset($_GET['post_type']) || $_GET['post_type'] !== 'wpmtk_code_snippets' ) return;

        if ( ! current_user_can( 'manage_options' ) ) return;

        if( isset($_GET['regenerate_snippet_file']) && $_GET['regenerate_snippet_file'] === 'true' ){
            $nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
            if ( ! wp_verify_nonce( $nonce, 'regenerate_snippet_file' ) ) return;

            $this->delete_all_non_active_snippet_file();
            $this->generate_all_active_snippets();

            wp_safe_redirect( admin_url( 'edit.php?post_type=wpmtk_code_snippets&regenerated=true' ) );
            exit;
        }

        if( isset($_GET['regenerated']) && $_GET['regenerated'] === 'true' ){
            add_action( 'admin_notices', function(){
                ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e( 'All active snippets have been regenerated.', 'wpmastertoolkit' ); ?></p>
                </div>
                <?php
            });
        }
    }

	/**
	 * Explain why an active snippet is not currently executable.
	 *
	 * @return void
	 */
	public function snippet_approval_notice() {
		$screen = get_current_screen();
		if ( ! current_user_can( 'manage_options' ) || ! $screen || $this->post_type !== $screen->post_type ) {
			return;
		}

		$snippets = get_posts(
			array(
				'post_type'      => $this->post_type,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $snippets as $post_id ) {
			if ( '1' !== $this->get_snippet_setting( $post_id, 'status' ) ) {
				continue;
			}
			if ( ! $this->get_trusted_snippet( $post_id ) || ! $this->is_trusted_snippet_file( $post_id, $this->get_snippet_file_path( $post_id ) ) ) {
				?>
				<div class="notice notice-warning" role="status">
					<p><?php esc_html_e( 'Some active snippets are not running. Review and save each snippet to approve its current code. Snippets must be published and their authors must have permission to manage site options. For approved snippets with missing or modified files, use Regenerate Snippets Files.', 'wpmastertoolkit' ); ?></p>
				</div>
				<?php
				return;
			}
		}
	}

    /**
     * delete_file_on_delete_code_snippet_post
     *
     * @param  mixed $post_id
     * @return void
     */
    public function delete_file_on_delete_code_snippet_post( $post_id ){
        if( get_post_type( $post_id ) === 'wpmtk_code_snippets' ){
            $this->delete_snippet_file( $post_id );
        }
    }
}
