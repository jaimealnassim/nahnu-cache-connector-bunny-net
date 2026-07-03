<?php
declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

class WPBC_Hooks {

	private WPBC_Purge $purge;

	public function __construct() {
		$this->purge = new WPBC_Purge();
		add_action( 'init', [ $this, 'load_textdomain' ] );
		$this->register();
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'nahnu-cache-connector-bunny-net', false, dirname( plugin_basename( WPBC_FILE ) ) . '/languages' );
	}

	private function register(): void {
		$opts = get_option( 'wpbc_settings', [] );

		if ( ! empty( $opts['trigger_post_save'] ) ) {
			add_action( 'save_post',              [ $this, 'on_post_save' ],          20, 2 );
			add_action( 'transition_post_status', [ $this, 'on_post_status_change' ], 20, 3 );
			add_action( 'deleted_post',           [ $this, 'on_post_delete' ],        20    );

			// REST API saves, Bricks Builder, Gutenberg, all REST-based editors
			add_action( 'rest_after_insert_post', [ $this, 'on_rest_save' ], 20, 1 );
			add_action( 'rest_after_insert_page', [ $this, 'on_rest_save' ], 20, 1 );
			add_action( 'init', [ $this, 'register_cpt_rest_hooks' ], 99 );
		}

		if ( ! empty( $opts['trigger_plugin_update'] ) ) {
			add_action( 'upgrader_process_complete', [ $this, 'on_upgrade' ],  20, 2 );
			add_action( 'switch_theme',              [ $this, 'on_purge_all' ]       );
			add_action( 'activated_plugin',          [ $this, 'on_purge_all' ]       );
			add_action( 'deactivated_plugin',        [ $this, 'on_purge_all' ]       );
		}

		if ( ! empty( $opts['enable_admin_bar'] ) ) {
			add_action( 'admin_bar_menu', [ $this, 'admin_bar_button' ], 100 );
		}

		add_action( 'wp_ajax_wpbc_manual_purge',    [ $this, 'ajax_manual_purge'    ] );
		add_action( 'wp_ajax_wpbc_admin_bar_purge', [ $this, 'ajax_admin_bar_purge' ] );

		// WAF bypass cookie, hook set_auth_cookie to catch ALL login methods:
		// standard form, MainWP one-click, SSO plugins, magic links, etc.
		// wp_login only fires for form logins so it's not sufficient.
		add_action( 'set_auth_cookie', [ $this, 'set_waf_cookie' ], 10, 6 );
		add_action( 'clear_auth_cookie', [ $this, 'clear_waf_cookie' ] );
	}

	public function register_cpt_rest_hooks(): void {
		$built_in = [ 'post', 'page', 'attachment', 'revision', 'nav_menu_item' ];
		foreach ( get_post_types( [ 'public' => true, 'show_in_rest' => true ] ) as $post_type ) {
			if ( ! in_array( $post_type, $built_in, true ) ) {
				add_action( 'rest_after_insert_' . $post_type, [ $this, 'on_rest_save' ], 20, 1 );
			}
		}
	}

	public function on_post_save( int $post_id, WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( $post->post_status !== 'publish' ) {
			return;
		}
		$opts    = get_option( 'wpbc_settings', [] );
		$saved   = (array) ( $opts['post_types'] ?? [] );
		$default = [ 'post', 'page' ];
		$watched = (array) apply_filters( 'wpbc_watched_post_types', empty( $saved ) ? $default : $saved );
		if ( in_array( $post->post_type, $watched, true ) ) {
			$this->purge->purge_post( $post_id );
		}
	}

	public function on_rest_save( WP_Post $post ): void {
		if ( $post->post_status !== 'publish' ) {
			return;
		}
		$this->purge->purge_post( $post->ID );
	}

	public function on_post_status_change( string $new_status, string $old_status, WP_Post $post ): void {
		if ( $old_status === 'publish' && $new_status !== 'publish' ) {
			$this->purge->purge_post( $post->ID );
		}
	}

	public function on_post_delete( int $post_id ): void {
		$post = get_post( $post_id );
		if ( $post instanceof WP_Post && $post->post_status === 'publish' ) {
			$this->purge->purge_post( $post_id );
		}
	}

	public function on_upgrade( WP_Upgrader $upgrader, array $hook_extra ): void {
		if ( isset( $hook_extra['type'] ) && in_array( $hook_extra['type'], [ 'plugin', 'theme', 'core' ], true ) ) {
			$this->purge->purge_all();
		}
	}

	public function on_purge_all(): void {
		$this->purge->purge_all();
	}

	public function admin_bar_button( WP_Admin_Bar $bar ): void {
		if ( ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$opts = get_option( 'wpbc_settings', [] );
		if ( empty( $opts['api_key'] ) || empty( $opts['pull_zone_id'] ) ) {
			return;
		}
		$bar->add_node( [
			'id'    => 'wpbc-purge',
			'title' => '&#9889; Purge Bunny',
			'href'  => '#',
			'meta'  => [ 'title' => 'Purge Bunny CDN Cache' ],
		] );
	}

	public function ajax_manual_purge(): void {
		check_ajax_referer( 'wpbc_manual_purge', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'nahnu-cache-connector-bunny-net' ) ] );
			return;
		}
		$this->purge->purge_all();
		$log  = get_option( 'wpbc_purge_log', [] );
		$last = $log[0] ?? null;
		if ( is_array( $last ) && $last['success'] ) {
			wp_send_json_success( [ 'message' => __( 'Cache purged.', 'nahnu-cache-connector-bunny-net' ) ] );
		} else {
			wp_send_json_error( [ 'message' => is_array( $last ) ? $last['message'] : __( 'Unknown error.', 'nahnu-cache-connector-bunny-net' ) ] );
		}
	}

	public function ajax_admin_bar_purge(): void {
		check_ajax_referer( 'wpbc_admin_bar_purge', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'nahnu-cache-connector-bunny-net' ) ] );
			return;
		}
		$this->purge->purge_all();
		wp_send_json_success();
	}

	/**
	 * Set the wpbc_role cookie when an auth cookie is issued.
	 * Fires on set_auth_cookie, covers all login methods: standard form,
	 * MainWP one-click login, SSO plugins, magic link plugins, etc.
	 *
	 * @param string $auth_cookie Auth cookie value (unused).
	 * @param int    $expire      Cookie expiration timestamp (0 = session).
	 * @param int    $expiration  Auth cookie expiration (unused).
	 * @param int    $user_id     The user being logged in.
	 * @param string $scheme      'auth' or 'secure_auth' (unused).
	 * @param string $token       Session token (unused).
	 */
	public function set_waf_cookie( string $auth_cookie, int $expire, int $expiration, int $user_id, string $scheme, string $token ): void {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			return;
		}

		$opts         = get_option( 'wpbc_settings', [] );
		$bypass_roles = (array) ( $opts['waf_bypass_roles'] ?? [] );

		// Empty list = all roles allowed (default behaviour)
		$role_match = empty( $bypass_roles )
			|| ! empty( array_intersect( $user->roles, $bypass_roles ) );

		if ( ! $role_match ) {
			return;
		}

		// Mirror the expiry of the WP auth cookie so they expire together.
		// $expire = 0 means session cookie (remember-me off).
		setcookie( 'wpbc_role', '1', [
			'expires'  => $expire,
			'path'     => COOKIEPATH,
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Strict',
		] );
	}

	/**
	 * Clear the wpbc_role cookie on logout.
	 */
	public function clear_waf_cookie(): void {
		if ( isset( $_COOKIE['wpbc_role'] ) ) {
			setcookie( 'wpbc_role', '', [
				'expires'  => time() - YEAR_IN_SECONDS,
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Strict',
			] );
		}
	}
}
