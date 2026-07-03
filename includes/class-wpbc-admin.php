<?php
declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

class WPBC_Admin {

	private const MENU            = 'wp-bunny-connector';
	private const OPT             = 'wpbc_settings';
	private const KEY_PLACEHOLDER = '••••••••';

	public function __construct() {
		add_action( 'admin_menu',            [ $this, 'add_menu'          ] );
		add_action( 'admin_init',            [ $this, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets'    ] );
		add_filter( 'plugin_action_links_' . plugin_basename( WPBC_FILE ), [ $this, 'action_links' ] );

		// AJAX
		foreach ( [
			'wpbc_test_connection', 'wpbc_fetch_zones',    'wpbc_fetch_stats',
			'wpbc_warm_now',        'wpbc_deploy_rules',   'wpbc_update_rules',
			'wpbc_remove_rules',    'wpbc_sync_status',    'wpbc_test_perma',
			'wpbc_cleanup_perma',   'wpbc_fetch_dns_zones','wpbc_fetch_dns_stats',
			'wpbc_test_sitemap',    'wpbc_save_settings',  'wpbc_purge_url',
			'wpbc_clear_log',       'wpbc_warmer_status',
		] as $action ) {
			add_action( 'wp_ajax_' . $action, [ $this, 'ajax_' . $action ] );
		}
	}

	public function add_menu(): void {
		add_options_page(
			'WP Cache Connector for Bunny.net',
			'Bunny Connector',
			'manage_options',
			self::MENU,
			[ $this, 'render_page' ]
		);
	}

	public function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::MENU ) ) . '">' . __( 'Settings', 'nahnu-cache-connector-bunny-net' ) . '</a>' );
		return $links;
	}

	public function register_settings(): void {
		register_setting( 'wpbc_group', self::OPT, [ 'sanitize_callback' => [ $this, 'sanitize' ] ] );
	}

	public function sanitize( mixed $raw ): array {
		$raw      = is_array( $raw ) ? $raw : [];
		$existing = get_option( self::OPT, [] );

		// API key: never save if constant-locked. If placeholder submitted, keep existing DB value.
		if ( WPBC_API::api_key_is_constant() ) {
			$api_key = $existing['api_key'] ?? '';
		} else {
			$submitted = sanitize_text_field( $raw['api_key'] ?? '' );
			$api_key   = ( $submitted === '' || $submitted === self::KEY_PLACEHOLDER )
				? ( $existing['api_key'] ?? '' )
				: $submitted;
		}

		// Pull zone: constant-locked fields keep existing DB value
		if ( WPBC_API::pull_zone_is_constant() ) {
			$pull_zone_id   = $existing['pull_zone_id']   ?? '';
			$pull_zone_name = $existing['pull_zone_name'] ?? '';
		} else {
			$pull_zone_id   = sanitize_text_field( $raw['pull_zone_id']   ?? '' );
			$pull_zone_name = sanitize_text_field( $raw['pull_zone_name'] ?? '' );
		}

		// DNS zone ID: constant-locked or form value
		$dns_zone_id = WPBC_API::dns_zone_is_constant()
			? ( $existing['dns_zone_id'] ?? '' )
			: sanitize_text_field( $raw['dns_zone_id'] ?? '' );

		// Perma-Cache zone name: constant-locked or form value
		$perma_zone_name = WPBC_Perma_Cache::zone_name_is_constant()
			? ( $existing['perma_cache_zone_name'] ?? '' )
			: sanitize_text_field( $raw['perma_cache_zone_name'] ?? '' );

		// Perma-Cache password: constant-locked, or placeholder-protect, or new value
		if ( WPBC_Perma_Cache::zone_password_is_constant() ) {
			$perma_password = $existing['perma_cache_zone_password'] ?? '';
		} else {
			$submitted_pass = trim( (string) ( $raw['perma_cache_zone_password'] ?? '' ) );
			$perma_password = ( $submitted_pass === '' || $submitted_pass === self::KEY_PLACEHOLDER )
				? ( $existing['perma_cache_zone_password'] ?? '' )
				: $submitted_pass;
		}

		// Perma-Cache region: constant-locked or form value
		$perma_region = WPBC_Perma_Cache::region_is_constant()
			? ( $existing['perma_cache_region'] ?? 'de' )
			: sanitize_key( $raw['perma_cache_region'] ?? 'de' );

		return [
			'api_key'                   => $api_key,
			'pull_zone_id'              => $pull_zone_id,
			'pull_zone_name'            => $pull_zone_name,
			'dns_zone_id'               => $dns_zone_id,
			'trigger_post_save'         => ! empty( $raw['trigger_post_save'] ),
			'trigger_plugin_update'     => ! empty( $raw['trigger_plugin_update'] ),
			'enable_admin_bar'          => ! empty( $raw['enable_admin_bar'] ),
			'enable_logging'            => ! empty( $raw['enable_logging'] ),
			'enable_warmer'             => ! empty( $raw['enable_warmer'] ),
			'debug_mode'                => ! empty( $raw['debug_mode'] ),
			'warmer_batch_size'         => max( 1, min( 50,  (int) ( $raw['warmer_batch_size']  ?? 5  ) ) ),
			'warmer_batch_delay'        => max( 5, min( 300, (int) ( $raw['warmer_batch_delay'] ?? 30 ) ) ),
			'sitemap_url'               => esc_url_raw( $raw['sitemap_url'] ?? '' ),
			'post_types'                => array_filter( array_map( 'sanitize_key', (array) ( $raw['post_types'] ?? [] ) ) ),
			'force_cache_mode'          => in_array( $raw['force_cache_mode'] ?? 'respect', [ 'respect', 'force' ], true )
			                               ? $raw['force_cache_mode']
			                               : 'respect',
			'custom_bypass_paths'       => sanitize_textarea_field( $raw['custom_bypass_paths'] ?? '' ),
			'shield_bypass_ips'         => sanitize_textarea_field( $raw['shield_bypass_ips']   ?? '' ),
			'waf_bypass_roles'          => array_values( array_filter( array_map( 'sanitize_key', (array) ( $raw['waf_bypass_roles'] ?? [] ) ) ) ),
			'enabled_rules'             => is_array( $raw['enabled_rules'] ?? null )
											? array_map( 'sanitize_key', $raw['enabled_rules'] )
											: null,
			'perma_cache_enabled'       => ! empty( $raw['perma_cache_enabled'] ),
			'perma_cache_zone_name'     => $perma_zone_name,
			'perma_cache_zone_password' => $perma_password,
			'perma_cache_region'        => $perma_region,
			'perma_cache_keep'          => max( 1, min( 5, (int) ( $raw['perma_cache_keep'] ?? 1 ) ) ),
		];
	}

	public function enqueue_assets( string $hook ): void {
		if ( $hook !== 'settings_page_' . self::MENU ) {
			return;
		}
		$opts = get_option( self::OPT, [] );
		wp_enqueue_style( 'wpbc-admin',  WPBC_URL . 'assets/admin.css', [], WPBC_VERSION );
		wp_enqueue_script( 'wpbc-admin', WPBC_URL . 'assets/admin.js',  [], WPBC_VERSION, true );
		wp_add_inline_script( 'wpbc-admin', "
document.addEventListener('DOMContentLoaded', function() {
	var cfg = window.wpbc || {};
	if (!cfg.debugMode) return;
	var debug = document.getElementById('wpbc-debug');
	if (!debug) return;
	debug.style.display = '';
	var lines = [
		'=== WP Bunny Debug ===',
		'document.readyState : ' + document.readyState,
		'cfg.savedZoneId     : ' + JSON.stringify(cfg.savedZoneId) + ' (type: ' + typeof cfg.savedZoneId + ')',
		'cfg.hasZone         : ' + JSON.stringify(cfg.hasZone) + ' (type: ' + typeof cfg.hasZone + ')',
		'cfg.apiKeySet       : ' + JSON.stringify(cfg.apiKeySet) + ' (type: ' + typeof cfg.apiKeySet + ')',
		'cfg.rulesDeployed   : ' + JSON.stringify(cfg.rulesDeployed),
		'cfg.savedDnsZoneId  : ' + JSON.stringify(cfg.savedDnsZoneId),
		'!!cfg.savedZoneId   : ' + !!cfg.savedZoneId,
		'!!cfg.hasZone       : ' + !!cfg.hasZone,
		'Stats tab active?   : ' + (document.querySelector('#wpbc-tab-stats.active') ? 'YES' : 'NO'),
		'Stats tab hidden?   : ' + (document.getElementById('wpbc-tab-stats')?.hidden ? 'YES' : 'NO'),
	];
	debug.textContent = lines.join('\\n');
});
" );
		wp_add_inline_script( 'wpbc-admin', "
document.addEventListener('DOMContentLoaded', function() {
	var cfg = window.wpbc || {};
	if (!cfg.debugMode) return;
	var debug = document.getElementById('wpbc-debug');
	if (!debug) return;
	debug.style.display = '';
	var lines = [
		'=== WP Bunny Debug ===',
		'document.readyState : ' + document.readyState,
		'cfg.savedZoneId     : ' + JSON.stringify(cfg.savedZoneId) + ' (type: ' + typeof cfg.savedZoneId + ')',
		'cfg.hasZone         : ' + JSON.stringify(cfg.hasZone) + ' (type: ' + typeof cfg.hasZone + ')',
		'cfg.apiKeySet       : ' + JSON.stringify(cfg.apiKeySet) + ' (type: ' + typeof cfg.apiKeySet + ')',
		'cfg.rulesDeployed   : ' + JSON.stringify(cfg.rulesDeployed),
		'cfg.savedDnsZoneId  : ' + JSON.stringify(cfg.savedDnsZoneId),
		'!!cfg.savedZoneId   : ' + !!cfg.savedZoneId,
		'!!cfg.hasZone       : ' + !!cfg.hasZone,
		'Stats tab active?   : ' + (document.querySelector('#wpbc-tab-stats.active') ? 'YES' : 'NO'),
		'Stats tab hidden?   : ' + (document.getElementById('wpbc-tab-stats')?.hidden ? 'YES' : 'NO'),
	];
	debug.textContent = lines.join('\\n');
});
" );
		wp_localize_script( 'wpbc-admin', 'wpbc', [
			'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
			'noncePurge'       => wp_create_nonce( 'wpbc_manual_purge' ),
			'nonceBarPurge'    => wp_create_nonce( 'wpbc_admin_bar_purge' ),
			'nonceTest'        => wp_create_nonce( 'wpbc_test_connection' ),
			'nonceZones'       => wp_create_nonce( 'wpbc_fetch_zones' ),
			'nonceStats'       => wp_create_nonce( 'wpbc_fetch_stats' ),
			'nonceWarm'        => wp_create_nonce( 'wpbc_warm_now' ),
			'nonceDeploy'      => wp_create_nonce( 'wpbc_deploy_rules' ),
			'nonceUpdate'      => wp_create_nonce( 'wpbc_update_rules' ),
			'nonceRemove'      => wp_create_nonce( 'wpbc_remove_rules' ),
			'noncePerma'       => wp_create_nonce( 'wpbc_manual_purge' ),
			'nonceDns'         => wp_create_nonce( 'wpbc_fetch_stats' ),
			'nonceSitemap'     => wp_create_nonce( 'wpbc_test_sitemap' ),
			'nonceSave'        => wp_create_nonce( 'wpbc_save_settings' ),
			'noncePurgeUrl'    => wp_create_nonce( 'wpbc_purge_url' ),
			'nonceClearLog'    => wp_create_nonce( 'wpbc_clear_log' ),
			// Pre-load data so JS can auto-populate on page load
			'savedZoneId'      => $opts['pull_zone_id'] ?? '',
			'savedDnsZoneId'   => WPBC_API::get_dns_zone_id(),
			'apiKeySet'        => WPBC_API::api_key_is_constant() || ! empty( $opts['api_key'] ),
			'hasZone'          => ! empty( $opts['pull_zone_id'] ),
			'rulesDeployed'    => count( ( new WPBC_Edge_Rules() )->get_deployed_guids() ),
			'debugMode'        => ! empty( $opts['debug_mode'] ),
		] );
	}

	// ══════════════════════════════════════════════════════════════════════════
	// AJAX HANDLERS
	// ══════════════════════════════════════════════════════════════════════════

	public function ajax_wpbc_test_connection(): void {
		check_ajax_referer( 'wpbc_test_connection', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$zones = ( new WPBC_API() )->get_pull_zones();
		if ( is_wp_error( $zones ) ) { wp_send_json_error( [ 'message' => $zones->get_error_message() ] ); return; }
		wp_send_json_success( [ 'message' => sprintf( _n( '%d pull zone found', '%d pull zones found', count( $zones ), 'nahnu-cache-connector-bunny-net' ), count( $zones ) ) ] );
	}

	public function ajax_wpbc_fetch_zones(): void {
		check_ajax_referer( 'wpbc_fetch_zones', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$zones = ( new WPBC_API() )->get_pull_zones();
		if ( is_wp_error( $zones ) ) { wp_send_json_error( [ 'message' => $zones->get_error_message() ] ); return; }
		$out = [];
		foreach ( $zones as $z ) {
			$hostnames = array_column( $z['Hostnames'] ?? [], 'Value' );
			$out[] = [ 'id' => $z['Id'], 'name' => $z['Name'], 'hostnames' => $hostnames ];
		}
		wp_send_json_success( $out );
	}

	public function ajax_wpbc_fetch_stats(): void {
		check_ajax_referer( 'wpbc_fetch_stats', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$days      = absint( wp_unslash( $_POST['days'] ?? 7 ) );
		$stats_obj = new WPBC_Stats();
		$stats     = $stats_obj->get( $days );
		if ( is_wp_error( $stats ) ) { wp_send_json_error( [ 'message' => $stats->get_error_message() ] ); return; }
		$bunny_last  = get_option( 'wpbc_last_purge', '' );
		$plugin_last = get_option( 'wpbc_cache_plugin_last_purge', '' );
		$in_sync     = $bunny_last && $plugin_last && ( abs( strtotime( $bunny_last ) - strtotime( $plugin_last ) ) <= 30 );
		wp_send_json_success( [
			'stats'       => $stats,
			'bunny_last'  => $bunny_last,
			'plugin_last' => $plugin_last,
			'in_sync'     => $in_sync,
		] );
	}

	public function ajax_wpbc_sync_status(): void {
		check_ajax_referer( 'wpbc_fetch_stats', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$bunny_last  = get_option( 'wpbc_last_purge', '' );
		$plugin_last = get_option( 'wpbc_cache_plugin_last_purge', '' );
		$in_sync     = $bunny_last && $plugin_last && ( abs( strtotime( $bunny_last ) - strtotime( $plugin_last ) ) <= 30 );
		wp_send_json_success( [ 'bunny_last' => $bunny_last, 'plugin_last' => $plugin_last, 'in_sync' => $in_sync ] );
	}

	public function ajax_wpbc_warm_now(): void {
		check_ajax_referer( 'wpbc_warm_now', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		WPBC_Warmer::schedule( 0 );
		wp_send_json_success( [ 'message' => sprintf( __( 'Warming started, %d URLs queued.', 'nahnu-cache-connector-bunny-net' ), WPBC_Warmer::get_queue_count() ) ] );
	}

	public function ajax_wpbc_deploy_rules(): void {
		check_ajax_referer( 'wpbc_deploy_rules', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$settings = get_option( self::OPT, [] );
		$ttl         = absint( wp_unslash( $_POST['ttl'] ?? get_option( 'wpbc_edge_ttl', 604800 ) ) );
		$force_cache = ( ( $settings['force_cache_mode'] ?? 'respect' ) === 'force' );
		$settings['custom_bypass_paths']     = sanitize_textarea_field( wp_unslash( $_POST['custom_bypass_paths'] ?? '' ) );
		$raw_rules = wp_unslash( $_POST['enabled_rules'] ?? null );
		$settings['enabled_rules']           = is_array( $raw_rules ) ? array_map( 'sanitize_key', $raw_rules ) : null;
		update_option( self::OPT, $settings, false );
		update_option( 'wpbc_edge_ttl', $ttl, false );
		$result = ( new WPBC_Edge_Rules() )->deploy( $ttl, $force_cache );
		$result['success'] ? wp_send_json_success( $result ) : wp_send_json_error( $result );
	}

	public function ajax_wpbc_update_rules(): void {
		check_ajax_referer( 'wpbc_update_rules', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$settings = get_option( self::OPT, [] );
		$ttl         = absint( wp_unslash( $_POST['ttl'] ?? get_option( 'wpbc_edge_ttl', 604800 ) ) );
		$force_cache = ( ( $settings['force_cache_mode'] ?? 'respect' ) === 'force' );
		$settings['custom_bypass_paths']     = sanitize_textarea_field( wp_unslash( $_POST['custom_bypass_paths'] ?? '' ) );
		$raw_rules = wp_unslash( $_POST['enabled_rules'] ?? null );
		$settings['enabled_rules']           = is_array( $raw_rules ) ? array_map( 'sanitize_key', $raw_rules ) : null;
		update_option( self::OPT, $settings, false );
		$result = ( new WPBC_Edge_Rules() )->deploy( $ttl, $force_cache );
		$result['success'] ? wp_send_json_success( $result ) : wp_send_json_error( $result );
	}

	public function ajax_wpbc_remove_rules(): void {
		check_ajax_referer( 'wpbc_remove_rules', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$result = ( new WPBC_Edge_Rules() )->remove_all();
		$result['success'] ? wp_send_json_success( $result ) : wp_send_json_error( $result );
	}

	public function ajax_wpbc_test_perma(): void {
		check_ajax_referer( 'wpbc_manual_purge', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$pc     = new WPBC_Perma_Cache( sanitize_text_field( wp_unslash( $_POST['zone_name'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['zone_password'] ?? '' ) ), sanitize_key( wp_unslash( $_POST['region'] ?? 'de' ) ) );
		$result = $pc->test_connection();
		if ( is_wp_error( $result ) ) { wp_send_json_error( [ 'message' => $result->get_error_message() ] ); return; }
		wp_send_json_success( [ 'message' => sprintf( __( 'Connected. Found %d Perma-Cache folder(s).', 'nahnu-cache-connector-bunny-net' ), $result['folders_found'] ) ] );
	}

	public function ajax_wpbc_cleanup_perma(): void {
		check_ajax_referer( 'wpbc_manual_purge', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$pc      = new WPBC_Perma_Cache( sanitize_text_field( wp_unslash( $_POST['zone_name'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['zone_password'] ?? '' ) ), sanitize_key( wp_unslash( $_POST['region'] ?? 'de' ) ) );
		$keep    = max( 1, min( 5, (int) wp_unslash( $_POST['keep'] ?? 1 ) ) );
		$results = $pc->cleanup( $keep );
		if ( ! empty( $results['errors'] ) ) { wp_send_json_error( [ 'message' => implode( ' ', $results['errors'] ) ] ); return; }
		wp_send_json_success( [ 'message' => sprintf( __( 'Deleted %d old folder(s).', 'nahnu-cache-connector-bunny-net' ), count( $results['deleted'] ) ) ] );
	}

	public function ajax_wpbc_fetch_dns_zones(): void {
		check_ajax_referer( 'wpbc_fetch_stats', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$zones = ( new WPBC_API() )->get_dns_zones();
		if ( is_wp_error( $zones ) ) { wp_send_json_error( [ 'message' => $zones->get_error_message() ] ); return; }
		$out = [];
		foreach ( $zones as $z ) {
			$out[] = [ 'id' => (string) $z['Id'], 'domain' => $z['Domain'] ?? '' ];
		}
		wp_send_json_success( $out );
	}

	public function ajax_wpbc_fetch_dns_stats(): void {
		check_ajax_referer( 'wpbc_fetch_stats', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$zone_id = sanitize_text_field( wp_unslash( $_POST['zone_id'] ?? '' ) );
		$days    = absint( wp_unslash( $_POST['days'] ?? 7 ) );
		if ( ! $zone_id ) { wp_send_json_error( [ 'message' => 'No DNS zone selected.' ] ); return; }
		$raw = ( new WPBC_API() )->get_dns_stats( $zone_id, $days );
		if ( is_wp_error( $raw ) ) { wp_send_json_error( [ 'message' => $raw->get_error_message() ] ); return; }
		$total_queries = (int) ( $raw['TotalQueriesServed'] ?? array_sum( (array) ( $raw['QueriesServedChart'] ?? [] ) ) );
		wp_send_json_success( [ 'total_queries' => number_format( $total_queries ), 'raw' => $raw ] );
	}

	public function ajax_wpbc_test_sitemap(): void {
		check_ajax_referer( 'wpbc_test_sitemap', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		$url = esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) );
		if ( ! $url ) { wp_send_json_error( [ 'message' => __( 'No URL provided.', 'nahnu-cache-connector-bunny-net' ) ] ); return; }
		$saved = get_option( self::OPT, [] );
		$saved['sitemap_url'] = $url;
		update_option( self::OPT, $saved, false );
		$urls = WPBC_Warmer::collect_urls();
		wp_send_json_success( [ 'count' => count( $urls ), 'message' => sprintf( __( 'Found %d URLs.', 'nahnu-cache-connector-bunny-net' ), count( $urls ) ) ] );
	}

	public function ajax_wpbc_save_settings(): void {
		check_ajax_referer( 'wpbc_save_settings', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'nahnu-cache-connector-bunny-net' ) ] );
			return;
		}
		$raw       = wp_unslash( $_POST['wpbc_settings'] ?? [] );
		$sanitized = $this->sanitize( is_array( $raw ) ? $raw : [] );
		update_option( self::OPT, $sanitized );
		wp_send_json_success( [
			'message'      => __( 'Settings saved.', 'nahnu-cache-connector-bunny-net' ),
			'pull_zone_id' => $sanitized['pull_zone_id'] ?? '',
			'api_key_set'  => WPBC_API::api_key_is_constant() || ! empty( $sanitized['api_key'] ),
			'has_zone'     => ! empty( $sanitized['pull_zone_id'] ),
			'dns_zone_id'  => $sanitized['dns_zone_id'] ?? '',
			'configured'   => ! empty( $sanitized['pull_zone_id'] ) && ( WPBC_API::api_key_is_constant() || ! empty( $sanitized['api_key'] ) ),
		] );
	}

	public function ajax_wpbc_purge_url(): void {
		check_ajax_referer( 'wpbc_purge_url', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'nahnu-cache-connector-bunny-net' ) ] );
			return;
		}
		$url = esc_url_raw( trim( wp_unslash( $_POST['url'] ?? '' ) ) );
		if ( $url === '' ) {
			wp_send_json_error( [ 'message' => __( 'Please enter a URL.', 'nahnu-cache-connector-bunny-net' ) ] );
			return;
		}
		$api    = new WPBC_API();
		$result = $api->purge_url( $url );

		// Log it
		$log = get_option( 'wpbc_purge_log', [] );
		array_unshift( $log, [
			'time'    => current_time( 'mysql' ),
			'context' => 'url-purge',
			'success' => ! is_wp_error( $result ),
			'message' => is_wp_error( $result ) ? $result->get_error_message() : 'Purged: ' . $url,
		] );
		update_option( 'wpbc_purge_log', array_slice( $log, 0, 20 ), false );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
			return;
		}
		wp_send_json_success( [ 'message' => sprintf( __( 'Purged: %s', 'nahnu-cache-connector-bunny-net' ), $url ) ] );
	}

	public function ajax_wpbc_clear_log(): void {
		check_ajax_referer( 'wpbc_clear_log', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'nahnu-cache-connector-bunny-net' ) ] );
			return;
		}
		delete_option( 'wpbc_purge_log' );
		wp_send_json_success( [ 'message' => __( 'Log cleared.', 'nahnu-cache-connector-bunny-net' ) ] );
	}

	public function ajax_wpbc_warmer_status(): void {
		check_ajax_referer( 'wpbc_warmer_status', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); return; }
		wp_send_json_success( [
			'warming' => WPBC_Warmer::is_warming(),
			'queue'   => WPBC_Warmer::get_queue_count(),
		] );
	}

	// ══════════════════════════════════════════════════════════════════════════
	// PAGE RENDER
	// ══════════════════════════════════════════════════════════════════════════

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$opts          = get_option( self::OPT, [] );
		$api           = new WPBC_API();
		$er            = new WPBC_Edge_Rules();
		$log           = get_option( 'wpbc_purge_log', [] );
		$deployed      = $er->get_deployed_guids();
		$is_deployed   = ! empty( $deployed );
		$saved_ttl     = (int) get_option( 'wpbc_edge_ttl', 604800 );
		$active_cache    = WPBC_Integrations::detect_active();
		$active_seo      = WPBC_Integrations::detect_active_seo();
		$active_ecom     = WPBC_Integrations::detect_active_ecommerce();
		$active_multi    = WPBC_Integrations::detect_active_multilingual();
		$active_member   = WPBC_Integrations::detect_active_membership();
		$cache_cat       = WPBC_Integrations::catalogue();
		$seo_cat         = WPBC_Integrations::seo_catalogue();
		$ecom_cat        = WPBC_Integrations::ecommerce_catalogue();
		$multi_cat       = WPBC_Integrations::multilingual_catalogue();
		$member_cat      = WPBC_Integrations::membership_catalogue();
		$active_feb      = WPBC_Integrations::detect_active_forum_event_booking();
		$feb_cat         = WPBC_Integrations::forum_event_booking_catalogue();
		$active_compat   = WPBC_Integrations::detect_active_compatible();
		$compat_cat      = WPBC_Integrations::compatible_catalogue();
		$active_lms      = WPBC_Integrations::detect_active_lms();
		$lms_cat         = WPBC_Integrations::lms_catalogue();

		$bunny_last  = get_option( 'wpbc_last_purge', '' );
		$plugin_last = get_option( 'wpbc_cache_plugin_last_purge', '' );
		$in_sync     = $bunny_last && $plugin_last && ( abs( strtotime( $bunny_last ) - strtotime( $plugin_last ) ) <= 30 );
		?>
		<div class="wpbc-wrap">

		<!-- Header -->
		<div class="wpbc-header">
			<div class="wpbc-header-left">
				<div class="wpbc-logo">
					<img src="<?php echo esc_url( WPBC_URL . 'assets/logo.jpg' ); ?>" alt="WP Cache Connector for Bunny.net" style="width:42px;height:42px;border-radius:50%;object-fit:cover;display:block">
				</div>
				<div>
					<h1 class="wpbc-title"><?php esc_html_e( 'WP Cache Connector for Bunny.net', 'nahnu-cache-connector-bunny-net' ); ?></h1>
				</div>
			</div>
			<div class="wpbc-header-badges">
				<span class="wpbc-badge wpbc-badge-version">v<?php echo esc_html( WPBC_VERSION ); ?></span>
				<?php
				$_has_key   = $api->has_api_key();
				$_has_zone  = ! empty( $opts['pull_zone_id'] );
				$_has_rules = ! empty( $deployed );
				?>
				<span id="wpbc-badge-api" class="wpbc-badge <?php echo $_has_key ? 'wpbc-badge-ok' : 'wpbc-badge-warn'; ?>">
					<?php if ( $_has_key ) : ?><span class="wpbc-status-dot"></span><?php endif; ?>
					<?php echo $_has_key ? esc_html__( 'API connected', 'nahnu-cache-connector-bunny-net' ) : esc_html__( 'API not configured', 'nahnu-cache-connector-bunny-net' ); ?>
				</span>
				<span id="wpbc-badge-zone" class="wpbc-badge <?php echo $_has_zone ? 'wpbc-badge-ok' : 'wpbc-badge-warn'; ?>">
					<?php if ( $_has_zone ) : ?><span class="wpbc-status-dot"></span><?php endif; ?>
					<?php echo $_has_zone ? esc_html__( 'Pull zone set', 'nahnu-cache-connector-bunny-net' ) : esc_html__( 'No pull zone configured', 'nahnu-cache-connector-bunny-net' ); ?>
				</span>
				<span id="wpbc-badge-rules" class="wpbc-badge <?php echo $_has_rules ? 'wpbc-badge-ok' : 'wpbc-badge-warn'; ?>">
					<?php if ( $_has_rules ) : ?><span class="wpbc-status-dot"></span><?php endif; ?>
					<?php echo $_has_rules ? esc_html( sprintf( __( '%d rules active', 'nahnu-cache-connector-bunny-net' ), count( $deployed ) ) ) : esc_html__( 'Rules not deployed', 'nahnu-cache-connector-bunny-net' ); ?>
				</span>
			</div>
		</div>

		<!-- Tabs -->
		<div class="wpbc-tabs-bar" role="tablist">
			<?php
			$tabs = [
				'stats'        => __( 'Stats', 'nahnu-cache-connector-bunny-net' ),
				'settings'     => __( 'Settings', 'nahnu-cache-connector-bunny-net' ),
				'edge'         => __( 'Edge Rules', 'nahnu-cache-connector-bunny-net' ),
				'purge'        => __( 'Manual Purge', 'nahnu-cache-connector-bunny-net' ),
				'log'          => __( 'Purge Log', 'nahnu-cache-connector-bunny-net' ),
				'integrations' => __( 'Integrations', 'nahnu-cache-connector-bunny-net' ),
				'about'        => __( 'About', 'nahnu-cache-connector-bunny-net' ),
				'more'         => __( 'More', 'nahnu-cache-connector-bunny-net' ),
			];
			foreach ( $tabs as $id => $label ) :
			?>
				<button class="wpbc-tab-btn<?php echo esc_attr( $id === 'stats' ? ' active' : '' ); ?>"
					data-tab="<?php echo esc_attr( $id ); ?>"
					role="tab"
					aria-selected="<?php echo esc_attr( $id === 'stats' ? 'true' : 'false' ); ?>">
					<?php echo esc_html( $label ); ?>
					<?php if ( $id === 'edge' ) : ?>
					<?php $deployed_count = count( $deployed ); ?>
					<?php if ( $deployed_count > 0 ) : ?>
						<span class="wpbc-tab-count"><?php echo esc_html( $deployed_count ); ?></span>
					<?php endif; ?>
				<?php endif; ?>
				</button>
			<?php endforeach; ?>
		</div>

		<!-- ══════════════ STATS ══════════════ -->
		<div id="wpbc-tab-stats" class="wpbc-panel active">

			<!-- DEBUG PANEL — shown only when Debug panel is enabled in Settings -->
			<div id="wpbc-debug" style="background:#1e1e1e;color:#d4d4d4;font-family:monospace;font-size:12px;padding:12px 16px;border-radius:6px;margin-bottom:16px;white-space:pre-wrap;line-height:1.6;display:none">Waiting for JS...</div>
			<!-- END DEBUG PANEL -->

			<div class="wpbc-section-label"><?php esc_html_e( 'CDN Performance', 'nahnu-cache-connector-bunny-net' ); ?></div>
			<div class="wpbc-health-bar" id="js-health-bar">
				<a href="https://speedvitals.com/ttfb-test" target="_blank" rel="noopener" class="wpbc-ttfb-link">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
					<?php esc_html_e( 'Test TTFB &amp; cache headers at SpeedVitals', 'nahnu-cache-connector-bunny-net' ); ?>
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="11" height="11"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
				</a>
			</div>
			<div class="wpbc-stats-grid" id="js-stats-grid">
				<div class="wpbc-stat-card wpbc-stat-accent">
					<div class="wpbc-stat-label"><?php esc_html_e( 'Cache hit rate', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<div class="wpbc-stat-val" id="stat-hit-rate">&#8212;</div>
					<div class="wpbc-stat-sub" id="stat-hit-sub"></div>
				</div>
				<div class="wpbc-stat-card">
					<div class="wpbc-stat-label"><?php esc_html_e( 'Bandwidth served', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<div class="wpbc-stat-val" id="stat-bw">&#8212;</div>
					<div class="wpbc-stat-sub" id="stat-bw-sub"></div>
				</div>
				<div class="wpbc-stat-card wpbc-stat-success">
					<div class="wpbc-stat-label"><?php esc_html_e( 'Requests served', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<div class="wpbc-stat-val" id="stat-req">&#8212;</div>
				</div>
				<div class="wpbc-stat-card wpbc-stat-warn">
					<div class="wpbc-stat-label"><?php esc_html_e( 'Avg origin time', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<div class="wpbc-stat-val" id="stat-origin">&#8212;</div>
				</div>
			</div>
			<div class="wpbc-stats-controls" style="margin-bottom:16px;display:flex;gap:8px;align-items:center">
				<select id="js-stats-days">
					<option value="1"><?php esc_html_e( 'Last 24 hours', 'nahnu-cache-connector-bunny-net' ); ?></option>
					<option value="7" selected><?php esc_html_e( 'Last 7 days', 'nahnu-cache-connector-bunny-net' ); ?></option>
					<option value="30"><?php esc_html_e( 'Last 30 days', 'nahnu-cache-connector-bunny-net' ); ?></option>
				</select>
				<button class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-refresh-stats"><?php esc_html_e( 'Refresh', 'nahnu-cache-connector-bunny-net' ); ?></button>
				<span id="js-stats-status" class="wpbc-inline"></span>
			</div>

			<div class="wpbc-section-label"><?php esc_html_e( 'Cache sync status', 'nahnu-cache-connector-bunny-net' ); ?></div>
			<div class="wpbc-card" style="padding:16px 20px;margin-bottom:16px">
				<div class="wpbc-sync-row">
					<div class="wpbc-sync-item">
						<div class="wpbc-sync-lbl"><?php esc_html_e( 'Bunny CDN last purged', 'nahnu-cache-connector-bunny-net' ); ?></div>
						<div class="wpbc-sync-time" id="wpbc-sync-bunny"><?php echo $bunny_last ? esc_html( $bunny_last ) : '&#8212;'; ?></div>
					</div>
					<div class="wpbc-sync-arrow">&rarr;</div>
					<div class="wpbc-sync-item">
						<div class="wpbc-sync-lbl"><?php esc_html_e( 'Cache plugin last cleared', 'nahnu-cache-connector-bunny-net' ); ?></div>
						<div class="wpbc-sync-time" id="wpbc-sync-plugin"><?php echo $plugin_last ? esc_html( $plugin_last ) : '&#8212;'; ?></div>
					</div>
					<div class="wpbc-sync-badge <?php echo esc_attr( $in_sync ? 'wpbc-sync-ok' : ( $bunny_last && $plugin_last ? 'wpbc-sync-warn' : '' ) ); ?>" id="wpbc-sync-result">
						<?php if ( $in_sync ) : ?>&#10003; <?php esc_html_e( 'In sync', 'nahnu-cache-connector-bunny-net' ); ?>
						<?php elseif ( $bunny_last && $plugin_last ) : ?>&#9888; <?php esc_html_e( 'Out of sync', 'nahnu-cache-connector-bunny-net' ); ?>
						<?php else : ?>&#8212;<?php endif; ?>
					</div>
				</div>
			</div>

			<div class="wpbc-section-label"><?php esc_html_e( 'DNS stats', 'nahnu-cache-connector-bunny-net' ); ?></div>
			<div class="wpbc-dns-grid">
				<div class="wpbc-stat-card">
					<div class="wpbc-stat-label"><?php esc_html_e( 'DNS queries (7d)', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<div class="wpbc-stat-val" id="stat-dns-queries">&#8212;</div>
				</div>
				<div class="wpbc-stat-card">
					<div class="wpbc-stat-label"><?php esc_html_e( 'Smart DNS queries (7d)', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<div class="wpbc-stat-val" id="stat-dns-smart">&#8212;</div>
					<div class="wpbc-stat-sub"><?php esc_html_e( 'Geo-routed queries', 'nahnu-cache-connector-bunny-net' ); ?></div>
				</div>
			</div>
			<div class="wpbc-unofficial"><?php esc_html_e( 'WP Cache Connector for Bunny.net is an unofficial plugin and is not affiliated with or endorsed by Bunny.net.', 'nahnu-cache-connector-bunny-net' ); ?></div>
		</div>

		<!-- ══════════════ SETTINGS ══════════════ -->
		<div id="wpbc-tab-settings" class="wpbc-panel" hidden>
			<form method="post" action="options.php">
				<?php settings_fields( 'wpbc_group' ); ?>

				<div class="wpbc-card">
					<div class="wpbc-card-title"><?php esc_html_e( 'Bunny API configuration', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<p class="wpbc-card-desc"><?php esc_html_e( 'Connect to your Bunny.net account. Your API key is found under Account → API in the Bunny dashboard.', 'nahnu-cache-connector-bunny-net' ); ?></p>

					<?php
					$key_via_constant  = WPBC_API::api_key_is_constant();
					$zone_via_constant = WPBC_API::pull_zone_is_constant();
					$key_is_set        = $key_via_constant || ! empty( $opts['api_key'] );
					?>

					<?php if ( $key_via_constant ) : ?>
					<div class="wpbc-const-banner">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
						<?php esc_html_e( 'API key is set via WPBC_API_KEY in wp-config.php and cannot be changed here.', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<?php endif; ?>

					<div class="wpbc-field-row">
						<div>
							<div class="wpbc-field-label"><?php esc_html_e( 'Account API key', 'nahnu-cache-connector-bunny-net' ); ?></div>
							<div class="wpbc-field-hint">
								<?php if ( $key_via_constant ) : ?>
									<?php esc_html_e( 'Defined via WPBC_API_KEY constant', 'nahnu-cache-connector-bunny-net' ); ?>
								<?php else : ?>
									<?php esc_html_e( 'Read/Write key from your Bunny account settings', 'nahnu-cache-connector-bunny-net' ); ?>
								<?php endif; ?>
							</div>
						</div>
						<div class="wpbc-field-ctrl">
							<?php if ( $key_via_constant ) : ?>
								<div class="wpbc-locked-field">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
									<span><?php esc_html_e( 'Locked, set via wp-config.php', 'nahnu-cache-connector-bunny-net' ); ?></span>
								</div>
							<?php else : ?>
								<div class="wpbc-row-flex">
									<?php
									// Never echo the real key into the HTML.
									// If a key is stored, show the placeholder so the user knows it's set.
									// An empty input on save = keep existing key.
									$key_placeholder_val = $key_is_set ? self::KEY_PLACEHOLDER : '';
									?>
									<input type="password"
										name="<?php echo esc_attr( self::OPT ); ?>[api_key]"
										value="<?php echo esc_attr( $key_placeholder_val ); ?>"
										class="regular-text"
										autocomplete="off"
										placeholder="<?php echo $key_is_set ? esc_attr__( 'Leave blank to keep current key', 'nahnu-cache-connector-bunny-net' ) : esc_attr__( 'Paste your Bunny API key', 'nahnu-cache-connector-bunny-net' ); ?>">
									<button type="button" class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-test-connection"><?php esc_html_e( 'Test', 'nahnu-cache-connector-bunny-net' ); ?></button>
								</div>
								<?php if ( $key_is_set ) : ?>
									<div class="wpbc-field-hint" style="color:var(--wpbc-green)">
										<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
										<?php esc_html_e( 'Key saved. Enter a new key to replace it.', 'nahnu-cache-connector-bunny-net' ); ?>
									</div>
								<?php endif; ?>
							<?php endif; ?>
							<span id="js-test-result" class="wpbc-inline" aria-live="polite"></span>
						</div>
					</div>

					<div class="wpbc-field-row">
						<div>
							<div class="wpbc-field-label"><?php esc_html_e( 'Pull zone', 'nahnu-cache-connector-bunny-net' ); ?></div>
							<div class="wpbc-field-hint">
								<?php if ( $zone_via_constant ) : ?>
									<?php esc_html_e( 'Defined via WPBC_PULL_ZONE_ID constant', 'nahnu-cache-connector-bunny-net' ); ?>
								<?php else : ?>
									<?php esc_html_e( 'The Pull Zone fronting your WordPress site', 'nahnu-cache-connector-bunny-net' ); ?>
								<?php endif; ?>
							</div>
						</div>
						<div class="wpbc-field-ctrl">
							<?php if ( $zone_via_constant ) : ?>
								<div class="wpbc-locked-field">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
									<span><?php esc_html_e( 'Locked, set via wp-config.php', 'nahnu-cache-connector-bunny-net' ); ?></span>
								</div>
							<?php else : ?>
								<div class="wpbc-row-flex">
									<div class="wpbc-zone-picker" id="wpbc-zone-picker-wrap" style="flex:1">
										<div class="wpbc-zone-picker-trigger" id="wpbc-zone-trigger" tabindex="0">
											<span id="wpbc-zone-label"><?php echo ! empty( $opts['pull_zone_id'] ) ? esc_html( $opts['pull_zone_name'] ?? 'Zone #' . $opts['pull_zone_id'] ) : esc_html__( '- Select a Pull Zone -', 'nahnu-cache-connector-bunny-net' ); ?></span>
											<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><polyline points="6 9 12 15 18 9"/></svg>
										</div>
										<div class="wpbc-zone-picker-dropdown" id="wpbc-zone-dropdown" hidden>
											<div class="wpbc-zone-search-wrap">
												<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
												<input type="text" id="wpbc-zone-search" placeholder="<?php esc_attr_e( 'Search zones...', 'nahnu-cache-connector-bunny-net' ); ?>" autocomplete="off">
											</div>
											<div class="wpbc-zone-list" id="wpbc-zone-list">
												<div class="wpbc-zone-empty"><?php esc_html_e( 'Click Refresh to load zones', 'nahnu-cache-connector-bunny-net' ); ?></div>
											</div>
										</div>
										<!-- Hidden select keeps the actual form value -->
										<select name="<?php echo esc_attr( self::OPT ); ?>[pull_zone_id]" id="wpbc-pull-zone-select" style="display:none">
											<option value=""><?php esc_html_e( '- Select a Pull Zone -', 'nahnu-cache-connector-bunny-net' ); ?></option>
											<?php if ( ! empty( $opts['pull_zone_id'] ) ) : ?>
												<option value="<?php echo esc_attr( $opts['pull_zone_id'] ); ?>" selected><?php echo esc_html( $opts['pull_zone_name'] ?? 'Zone #' . $opts['pull_zone_id'] ); ?></option>
											<?php endif; ?>
										</select>
									</div>
									<button type="button" class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-load-zones"><?php esc_html_e( 'Refresh', 'nahnu-cache-connector-bunny-net' ); ?></button>
								</div>
							<?php endif; ?>
						</div>
					</div>

					<!-- wp-config.php constants notice -->
					<div class="wpbc-wpconfig-notice">
						<div class="wpbc-wpconfig-notice-title">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
							<?php esc_html_e( 'Tip: define credentials in wp-config.php', 'nahnu-cache-connector-bunny-net' ); ?>
						</div>
						<p><?php esc_html_e( 'You can define any credential as a PHP constant in wp-config.php. Constants take priority over settings and are never stored in the database or exposed in page source.', 'nahnu-cache-connector-bunny-net' ); ?></p>
						<div class="wpbc-code-block"><code><?php echo implode( '<br>', [
							"define( 'WPBC_API_KEY',             'your-bunny-api-key-here' );",
							"define( 'WPBC_PULL_ZONE_ID',        '123456' );",
							"define( 'WPBC_DNS_ZONE_ID',         '789012' );",
							"define( 'WPBC_PERMA_ZONE_NAME',     'your-storage-zone' );",
							"define( 'WPBC_PERMA_ZONE_PASSWORD', 'storage-zone-password' );",
							"define( 'WPBC_PERMA_REGION',        'de' );",
						] ); ?></code></div>
						<p><?php esc_html_e( 'Add these lines to wp-config.php before the "That\'s all, stop editing!" line. You only need the constants relevant to your setup.', 'nahnu-cache-connector-bunny-net' ); ?></p>
					</div>
				</div>

				<!-- DNS zone, separate card -->
				<div class="wpbc-card">
					<div class="wpbc-card-title"><?php esc_html_e( 'Bunny DNS', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<p class="wpbc-card-desc"><?php esc_html_e( 'Optional. Select your Bunny DNS zone to enable DNS query stats on the Stats tab. Leave blank if you are not using Bunny DNS.', 'nahnu-cache-connector-bunny-net' ); ?></p>

					<?php $dns_via_constant = WPBC_API::dns_zone_is_constant(); ?>

					<?php if ( $dns_via_constant ) : ?>
					<div class="wpbc-const-banner">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
						<?php esc_html_e( 'DNS Zone ID is set via WPBC_DNS_ZONE_ID in wp-config.php and cannot be changed here.', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<?php endif; ?>

					<div class="wpbc-field-row" style="border-bottom:none">
						<div>
							<div class="wpbc-field-label"><?php esc_html_e( 'DNS Zone ID', 'nahnu-cache-connector-bunny-net' ); ?></div>
							<div class="wpbc-field-hint">
								<?php if ( $dns_via_constant ) : ?>
									<?php esc_html_e( 'Defined via WPBC_DNS_ZONE_ID constant', 'nahnu-cache-connector-bunny-net' ); ?>
								<?php else : ?>
									<?php esc_html_e( 'Numeric ID from your Bunny DNS dashboard URL', 'nahnu-cache-connector-bunny-net' ); ?>
								<?php endif; ?>
							</div>
						</div>
						<div class="wpbc-field-ctrl">
							<?php if ( $dns_via_constant ) : ?>
								<div class="wpbc-locked-field">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
									<span><?php esc_html_e( 'Locked, set via wp-config.php', 'nahnu-cache-connector-bunny-net' ); ?></span>
								</div>
							<?php else : ?>
								<div class="wpbc-row-flex">
									<input type="text"
										name="<?php echo esc_attr( self::OPT ); ?>[dns_zone_id]"
										id="wpbc-dns-zone-id-input"
										value="<?php echo esc_attr( $opts['dns_zone_id'] ?? '' ); ?>"
										placeholder="12345678"
										style="flex:1">
									<button type="button" class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-load-dns-zones"><?php esc_html_e( 'Find zone', 'nahnu-cache-connector-bunny-net' ); ?></button>
								</div>
								<div id="js-dns-zone-picker-wrap" style="display:none;margin-top:8px">
									<div class="wpbc-zone-picker" id="wpbc-dns-zone-picker-ui">
										<div class="wpbc-zone-search-wrap">
											<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
											<input type="text" id="wpbc-dns-zone-search" placeholder="<?php esc_attr_e( 'Search DNS zones...', 'nahnu-cache-connector-bunny-net' ); ?>" autocomplete="off">
										</div>
										<div class="wpbc-zone-list" id="wpbc-dns-zone-list"></div>
									</div>
								</div>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<div class="wpbc-card">
					<div class="wpbc-card-title"><?php esc_html_e( 'Purge triggers', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<?php $this->toggle( 'trigger_post_save',     $opts, __( 'Post publish / update', 'nahnu-cache-connector-bunny-net' ),         __( 'Purge on post/page save, classic editor and REST-based editors (Gutenberg, Bricks Builder)', 'nahnu-cache-connector-bunny-net' ) ); ?>
					<?php $this->toggle( 'trigger_plugin_update', $opts, __( 'Plugin / theme updates', 'nahnu-cache-connector-bunny-net' ),         __( 'Purge on plugin/theme/core updates, theme switch, plugin activate/deactivate', 'nahnu-cache-connector-bunny-net' ) ); ?>
					<?php $this->toggle( 'enable_admin_bar',      $opts, __( 'Admin bar purge button', 'nahnu-cache-connector-bunny-net' ),         __( 'Adds a Purge Bunny button to the WordPress admin bar', 'nahnu-cache-connector-bunny-net' ) ); ?>
					<?php $this->toggle( 'enable_logging',        $opts, __( 'Enable debug logging', 'nahnu-cache-connector-bunny-net' ),           __( 'Log API errors to PHP error_log (requires WP_DEBUG_LOG). Successful purges are not logged.', 'nahnu-cache-connector-bunny-net' ) ); ?>
					<?php $this->toggle( 'debug_mode',            $opts, __( 'Debug panel', 'nahnu-cache-connector-bunny-net' ),                    __( 'Shows a debug info panel on the Stats tab with JS config values. Useful for troubleshooting.', 'nahnu-cache-connector-bunny-net' ) ); ?>

					<?php if ( ! empty( $opts['trigger_post_save'] ) ) : ?>
					<div class="wpbc-divider"></div>
					<div class="wpbc-field-row">
						<div>
							<div class="wpbc-field-label"><?php esc_html_e( 'Post types to watch', 'nahnu-cache-connector-bunny-net' ); ?></div>
							<div class="wpbc-field-hint"><?php esc_html_e( 'Purge fires when these post types are published or updated', 'nahnu-cache-connector-bunny-net' ); ?></div>
						</div>
						<div class="wpbc-field-ctrl">
							<div style="display:flex;flex-wrap:wrap;gap:10px">
								<?php
								$saved_types = (array) ( $opts['post_types'] ?? [] );
								if ( empty( $saved_types ) ) {
									$saved_types = [ 'post', 'page' ];
								}
								foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $pt ) :
								?>
									<label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
										<input type="checkbox"
											name="<?php echo esc_attr( self::OPT ); ?>[post_types][]"
											value="<?php echo esc_attr( $pt->name ); ?>"
											<?php checked( in_array( $pt->name, $saved_types, true ) ); ?>>
										<?php echo esc_html( $pt->label ); ?>
										<code style="font-size:10px;background:var(--wpbc-surface-3);padding:1px 5px;border-radius:3px"><?php echo esc_html( $pt->name ); ?></code>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
					</div>
					<?php endif; ?>
				</div>

				<div class="wpbc-card">
					<div class="wpbc-card-title"><?php esc_html_e( 'Cache-Control mode', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<p class="wpbc-card-desc"><?php esc_html_e( 'Controls how Bunny interprets the Cache-Control headers your server sends. Applied to the Pull Zone on next Deploy.', 'nahnu-cache-connector-bunny-net' ); ?></p>
					<?php $force_mode = $opts['force_cache_mode'] ?? 'respect'; ?>
					<div style="display:flex;flex-direction:column;gap:10px">
						<label class="wpbc-mode-option <?php echo esc_attr( $force_mode === 'respect' ? 'is-selected' : '' ); ?>" style="display:flex;align-items:flex-start;gap:12px;padding:12px 14px;border:1.5px solid <?php echo esc_attr( $force_mode === 'respect' ? 'var(--wpbc-orange)' : 'var(--wpbc-border)' ); ?>;border-radius:var(--wpbc-r);cursor:pointer">
							<input type="radio" name="<?php echo esc_attr( self::OPT ); ?>[force_cache_mode]" value="respect" <?php checked( $force_mode, 'respect' ); ?> style="margin-top:2px;flex-shrink:0">
							<div>
								<div style="font-size:13px;font-weight:600;color:var(--wpbc-text-1)"><?php esc_html_e( 'Respect origin headers', 'nahnu-cache-connector-bunny-net' ); ?></div>
								<div style="font-size:12px;color:var(--wpbc-text-2);margin-top:2px"><?php esc_html_e( 'Bunny obeys the Cache-Control header your server sends. Use this if your cache plugin sends a public, cacheable header.', 'nahnu-cache-connector-bunny-net' ); ?></div>
							</div>
						</label>
						<label class="wpbc-mode-option <?php echo esc_attr( $force_mode === 'force' ? 'is-selected' : '' ); ?>" style="display:flex;align-items:flex-start;gap:12px;padding:12px 14px;border:1.5px solid <?php echo esc_attr( $force_mode === 'force' ? 'var(--wpbc-orange)' : 'var(--wpbc-border)' ); ?>;border-radius:var(--wpbc-r);cursor:pointer">
							<input type="radio" name="<?php echo esc_attr( self::OPT ); ?>[force_cache_mode]" value="force" <?php checked( $force_mode, 'force' ); ?> style="margin-top:2px;flex-shrink:0">
							<div>
								<div style="font-size:13px;font-weight:600;color:var(--wpbc-text-1)"><?php esc_html_e( 'Force cache (override origin headers)', 'nahnu-cache-connector-bunny-net' ); ?><?php if ( $force_mode === 'force' ) : ?> <span style="font-size:10px;background:var(--wpbc-orange-light);color:var(--wpbc-orange-dark);padding:1px 7px;border-radius:4px;font-weight:600"><?php esc_html_e( 'Active', 'nahnu-cache-connector-bunny-net' ); ?></span><?php endif; ?></div>
								<div style="font-size:12px;color:var(--wpbc-text-2);margin-top:2px"><?php esc_html_e( 'Bunny ignores the origin Cache-Control header and caches for the TTL set in Edge Rules. Use this if your origin sends no-cache or no-store.', 'nahnu-cache-connector-bunny-net' ); ?></div>
							</div>
						</label>
					</div>
					<div class="wpbc-field-hint" style="margin-top:10px"><?php esc_html_e( 'Changes take effect on next Save & deploy in the Edge Rules tab.', 'nahnu-cache-connector-bunny-net' ); ?></div>
				</div>

				<div class="wpbc-card">
					<div class="wpbc-card-title"><?php esc_html_e( 'WAF bypass, role restriction', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<p class="wpbc-card-desc"><?php esc_html_e( 'Controls which roles get the Shield/WAF bypass cookie (wpbc_role). Applies to both the WP admin area (rule 2) and REST API calls (rule 3). Users without the cookie, including lower roles who somehow reach wp-admin, are still inspected by Shield.', 'nahnu-cache-connector-bunny-net' ); ?></p>

					<?php
					$all_roles      = wp_roles()->roles;
					$bypass_roles   = (array) ( $opts['waf_bypass_roles'] ?? [] );
					$all_selected   = empty( $bypass_roles );
					?>

					<div class="wpbc-field-row" style="align-items:flex-start;gap:8px;flex-direction:column">
						<label class="wpbc-checkbox-label" style="display:flex;align-items:center;gap:8px;cursor:pointer">
							<input type="checkbox" id="wpbc-waf-all-roles"
								<?php checked( $all_selected ); ?>
								style="margin:0">
							<span style="font-size:13px;font-weight:600"><?php esc_html_e( 'All logged-in users (default)', 'nahnu-cache-connector-bunny-net' ); ?></span>
						</label>
						<div class="wpbc-field-hint" style="margin-bottom:8px"><?php esc_html_e( 'Or select specific roles below, uncheck "All" first:', 'nahnu-cache-connector-bunny-net' ); ?></div>

						<div id="wpbc-role-list" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:6px 16px;opacity:<?php echo $all_selected ? '0.4' : '1'; ?>;pointer-events:<?php echo $all_selected ? 'none' : 'auto'; ?>">
							<?php foreach ( $all_roles as $role_key => $role_data ) : ?>
							<label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:13px">
								<input type="checkbox"
									name="wpbc_settings[waf_bypass_roles][]"
									value="<?php echo esc_attr( $role_key ); ?>"
									<?php checked( in_array( $role_key, $bypass_roles, true ) || $all_selected ); ?>
									style="margin:0">
								<?php echo esc_html( translate_user_role( $role_data['name'] ) ); ?>
							</label>
							<?php endforeach; ?>
						</div>
					</div>
					<div class="wpbc-field-hint" style="margin-top:10px"><?php esc_html_e( 'Affects rules 2 and 3. No redeploy needed, the cookie is checked at request time, so role changes take effect on next login.', 'nahnu-cache-connector-bunny-net' ); ?></div>
				</div>


				<div class="wpbc-card">
					<div class="wpbc-card-title"><?php esc_html_e( 'Cache warmer', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<p class="wpbc-card-desc"><?php esc_html_e( 'After every full purge, crawl your sitemap via WP cron to pre-populate the CDN edge. Detects your active SEO plugin sitemap automatically.', 'nahnu-cache-connector-bunny-net' ); ?></p>
					<?php $this->toggle( 'enable_warmer', $opts, __( 'Enable cache warmer', 'nahnu-cache-connector-bunny-net' ), __( 'Detects Yoast, Rank Math, AIOSEO, SEOPress, SlimSEO, The SEO Framework, WP core sitemap', 'nahnu-cache-connector-bunny-net' ) ); ?>
					<div class="wpbc-divider"></div>
					<div class="wpbc-field-row">
						<div><div class="wpbc-field-label"><?php esc_html_e( 'Batch size', 'nahnu-cache-connector-bunny-net' ); ?></div><div class="wpbc-field-hint"><?php esc_html_e( 'URLs per WP cron batch (1–50)', 'nahnu-cache-connector-bunny-net' ); ?></div></div>
						<div class="wpbc-field-ctrl"><input type="number" name="<?php echo esc_attr( self::OPT ); ?>[warmer_batch_size]" value="<?php echo esc_attr( $opts['warmer_batch_size'] ?? 5 ); ?>" min="1" max="50" style="width:100px"></div>
					</div>
					<div class="wpbc-field-row">
						<div><div class="wpbc-field-label"><?php esc_html_e( 'Delay between batches', 'nahnu-cache-connector-bunny-net' ); ?></div><div class="wpbc-field-hint"><?php esc_html_e( 'Seconds between each batch run (5–300)', 'nahnu-cache-connector-bunny-net' ); ?></div></div>
						<div class="wpbc-field-ctrl"><input type="number" name="<?php echo esc_attr( self::OPT ); ?>[warmer_batch_delay]" value="<?php echo esc_attr( $opts['warmer_batch_delay'] ?? 30 ); ?>" min="5" max="300" style="width:100px"></div>
					</div>
				</div>

				<div class="wpbc-card">
					<div class="wpbc-card-title"><?php esc_html_e( 'Perma-Cache cleanup', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<p class="wpbc-card-desc"><?php esc_html_e( 'Automatically deletes stale Perma-Cache directories via Bunny Storage API after every purge. Old directories accumulate and cost storage money.', 'nahnu-cache-connector-bunny-net' ); ?></p>
					<?php $this->toggle( 'perma_cache_enabled', $opts, __( 'Enable Perma-Cache cleanup', 'nahnu-cache-connector-bunny-net' ), __( 'Requires a Bunny Storage Zone connected to your Pull Zone\'s Perma-Cache feature', 'nahnu-cache-connector-bunny-net' ) ); ?>

					<?php
					$perma_name_const = WPBC_Perma_Cache::zone_name_is_constant();
					$perma_pass_const = WPBC_Perma_Cache::zone_password_is_constant();
					$perma_reg_const  = WPBC_Perma_Cache::region_is_constant();
					$any_perma_const  = $perma_name_const || $perma_pass_const || $perma_reg_const;
					?>

					<?php if ( $any_perma_const ) : ?>
					<div class="wpbc-const-banner" style="margin-top:14px">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
						<?php esc_html_e( 'One or more Perma-Cache credentials are set via wp-config.php constants.', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<?php endif; ?>

					<div class="wpbc-divider"></div>

					<!-- Storage zone name -->
					<div class="wpbc-field-row">
						<div>
							<div class="wpbc-field-label"><?php esc_html_e( 'Storage zone name', 'nahnu-cache-connector-bunny-net' ); ?></div>
							<?php if ( $perma_name_const ) : ?>
								<div class="wpbc-field-hint"><?php esc_html_e( 'Defined via WPBC_PERMA_ZONE_NAME', 'nahnu-cache-connector-bunny-net' ); ?></div>
							<?php endif; ?>
						</div>
						<div class="wpbc-field-ctrl">
							<?php if ( $perma_name_const ) : ?>
								<div class="wpbc-locked-field">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
									<span><?php esc_html_e( 'Locked, set via wp-config.php', 'nahnu-cache-connector-bunny-net' ); ?></span>
								</div>
							<?php else : ?>
								<input type="text" name="<?php echo esc_attr( self::OPT ); ?>[perma_cache_zone_name]" value="<?php echo esc_attr( $opts['perma_cache_zone_name'] ?? '' ); ?>" placeholder="your-storage-zone">
							<?php endif; ?>
						</div>
					</div>

					<!-- Storage zone password -->
					<div class="wpbc-field-row">
						<div>
							<div class="wpbc-field-label"><?php esc_html_e( 'Storage zone password', 'nahnu-cache-connector-bunny-net' ); ?></div>
							<div class="wpbc-field-hint">
								<?php if ( $perma_pass_const ) : ?>
									<?php esc_html_e( 'Defined via WPBC_PERMA_ZONE_PASSWORD', 'nahnu-cache-connector-bunny-net' ); ?>
								<?php else : ?>
									<?php esc_html_e( 'FTP & API Access password, different from your account API key', 'nahnu-cache-connector-bunny-net' ); ?>
								<?php endif; ?>
							</div>
						</div>
						<div class="wpbc-field-ctrl">
							<?php if ( $perma_pass_const ) : ?>
								<div class="wpbc-locked-field">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
									<span><?php esc_html_e( 'Locked, set via wp-config.php', 'nahnu-cache-connector-bunny-net' ); ?></span>
								</div>
							<?php else : ?>
								<?php $perma_pass_set = ! empty( $opts['perma_cache_zone_password'] ); ?>
								<input type="password"
									name="<?php echo esc_attr( self::OPT ); ?>[perma_cache_zone_password]"
									value="<?php echo $perma_pass_set ? esc_attr( self::KEY_PLACEHOLDER ) : ''; ?>"
									autocomplete="off"
									placeholder="<?php echo $perma_pass_set ? esc_attr__( 'Leave blank to keep current password', 'nahnu-cache-connector-bunny-net' ) : esc_attr__( 'Storage zone password', 'nahnu-cache-connector-bunny-net' ); ?>">
								<?php if ( $perma_pass_set ) : ?>
									<div class="wpbc-field-hint" style="color:var(--wpbc-green);display:flex;align-items:center;gap:4px">
										<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
										<?php esc_html_e( 'Password saved. Enter a new one to replace it.', 'nahnu-cache-connector-bunny-net' ); ?>
									</div>
								<?php endif; ?>
							<?php endif; ?>
						</div>
					</div>

					<!-- Storage region -->
					<div class="wpbc-field-row">
						<div>
							<div class="wpbc-field-label"><?php esc_html_e( 'Storage region', 'nahnu-cache-connector-bunny-net' ); ?></div>
							<?php if ( $perma_reg_const ) : ?>
								<div class="wpbc-field-hint"><?php esc_html_e( 'Defined via WPBC_PERMA_REGION', 'nahnu-cache-connector-bunny-net' ); ?></div>
							<?php endif; ?>
						</div>
						<div class="wpbc-field-ctrl">
							<?php if ( $perma_reg_const ) : ?>
								<div class="wpbc-locked-field">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
									<span><?php printf( esc_html__( 'Locked, %s via wp-config.php', 'nahnu-cache-connector-bunny-net' ), esc_html( strtoupper( (string) WPBC_PERMA_REGION ) ) ); ?></span>
								</div>
							<?php else : ?>
								<select name="<?php echo esc_attr( self::OPT ); ?>[perma_cache_region]">
									<?php foreach ( WPBC_Perma_Cache::REGIONS as $code => $host ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $opts['perma_cache_region'] ?? 'de', $code ); ?>><?php echo esc_html( strtoupper( $code ) . ', ' . $host ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php endif; ?>
						</div>
					</div>

					<!-- Directories to keep + action buttons -->
					<div class="wpbc-field-row">
						<div><div class="wpbc-field-label"><?php esc_html_e( 'Directories to keep', 'nahnu-cache-connector-bunny-net' ); ?></div><div class="wpbc-field-hint"><?php esc_html_e( '1 = keep only the active directory (recommended)', 'nahnu-cache-connector-bunny-net' ); ?></div></div>
						<div class="wpbc-field-ctrl">
							<div class="wpbc-row-flex">
								<input type="number" name="<?php echo esc_attr( self::OPT ); ?>[perma_cache_keep]" value="<?php echo esc_attr( $opts['perma_cache_keep'] ?? 1 ); ?>" min="1" max="5" style="width:80px">
								<button type="button" class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-test-perma"><?php esc_html_e( 'Test connection', 'nahnu-cache-connector-bunny-net' ); ?></button>
								<button type="button" class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-cleanup-perma"><?php esc_html_e( 'Run cleanup now', 'nahnu-cache-connector-bunny-net' ); ?></button>
							</div>
							<span id="js-perma-result" class="wpbc-inline" aria-live="polite"></span>
						</div>
					</div>
				</div>

				<div class="wpbc-save-bar">
					<span class="wpbc-save-hint"><?php esc_html_e( 'Changes apply immediately on save.', 'nahnu-cache-connector-bunny-net' ); ?></span>
					<div class="wpbc-save-bar-actions">
						<span id="js-save-result" class="wpbc-inline" aria-live="polite"></span>
						<button type="button" class="wpbc-btn wpbc-btn-secondary" id="js-save-only">
							<?php esc_html_e( 'Save only', 'nahnu-cache-connector-bunny-net' ); ?>
						</button>
						<button type="button" class="wpbc-btn wpbc-btn-primary" id="js-save-and-test">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
							<?php esc_html_e( 'Save &amp; Test', 'nahnu-cache-connector-bunny-net' ); ?>
						</button>
					</div>
				</div>
			</form>
			<div class="wpbc-unofficial"><?php esc_html_e( 'WP Cache Connector for Bunny.net is an unofficial plugin and is not affiliated with or endorsed by Bunny.net.', 'nahnu-cache-connector-bunny-net' ); ?></div>
		</div>

		<!-- ══════════════ EDGE RULES ══════════════ -->
		<div id="wpbc-tab-edge" class="wpbc-panel" hidden>

			<!-- Buttons row -->
			<div class="wpbc-edge-header">
				<div class="wpbc-edge-header-left">
					<div class="wpbc-btn-group" style="margin:0">
						<button class="wpbc-btn wpbc-btn-primary wpbc-btn-sm" id="js-deploy-save" <?php disabled( ! $api->is_configured() ); ?>><?php esc_html_e( 'Save & deploy', 'nahnu-cache-connector-bunny-net' ); ?></button>
						<button class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-update" <?php disabled( ! $api->is_configured() ); ?>><?php esc_html_e( 'Update', 'nahnu-cache-connector-bunny-net' ); ?></button>
						<button class="wpbc-btn wpbc-btn-danger wpbc-btn-sm" id="js-remove" <?php disabled( ! $api->is_configured() ); ?>><?php esc_html_e( 'Remove all', 'nahnu-cache-connector-bunny-net' ); ?></button>
						<button class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-save-rules-only"><?php esc_html_e( 'Save only', 'nahnu-cache-connector-bunny-net' ); ?></button>
					</div>
					<span id="js-deploy-result" class="wpbc-inline" aria-live="polite"></span>
				</div>
				<div class="wpbc-edge-header-right">
					<span class="wpbc-edge-status-text" id="js-edge-status-text">
						<?php
						$enabled_count = 0;
						$enabled_rules_opt = $opts['enabled_rules'] ?? null;
						foreach ( $rule_defs_count = [
							self::RULE_FORCE_SSL, self::RULE_DISABLE_SHIELD_ADMIN, self::RULE_DISABLE_SHIELD_REST_LOGGEDIN, self::RULE_BYPASS_LOGGED_IN,
							self::RULE_BYPASS_ADMIN, self::RULE_ADMIN_BYPASS_PC, self::RULE_ADMIN_DISABLE_OPT,
							self::RULE_BYPASS_CRON, self::RULE_BYPASS_REST, self::RULE_BYPASS_POST,
							self::RULE_BYPASS_FEEDS, self::RULE_CUSTOM_BYPASS, self::RULE_CACHE_HTML,
							self::RULE_NO_BROWSER_CACHE, self::RULE_STATIC_BROWSER_CACHE,
							self::RULE_STATIC_IGNORE_QS, self::RULE_SECURITY_HEADERS,
						] as $rk ) {
							if ( $enabled_rules_opt === null || in_array( $rk, $enabled_rules_opt, true ) ) {
								$enabled_count++;
							}
						}
						// WooCommerce rules
						if ( class_exists( 'WooCommerce' ) ) {
							foreach ( [ self::RULE_BYPASS_WOO, self::RULE_BYPASS_WOO_COOKIE ] as $rk ) {
								if ( $enabled_rules_opt === null || in_array( $rk, $enabled_rules_opt, true ) ) {
									$enabled_count++;
								}
							}
						}
						// SureCart rules
						if ( class_exists( 'SureCart' ) ) {
							foreach ( [ self::RULE_BYPASS_SC, self::RULE_BYPASS_SC_COOKIE ] as $rk ) {
								if ( $enabled_rules_opt === null || in_array( $rk, $enabled_rules_opt, true ) ) {
									$enabled_count++;
								}
							}
						}
						// FluentCart rules
						if ( defined( 'FLUENTCART_VERSION' ) ) {
							foreach ( [ self::RULE_BYPASS_FC, self::RULE_BYPASS_FC_COOKIE ] as $rk ) {
								if ( $enabled_rules_opt === null || in_array( $rk, $enabled_rules_opt, true ) ) {
									$enabled_count++;
								}
							}
						}
						if ( $is_deployed ) {
							printf( esc_html__( '%d rules deployed', 'nahnu-cache-connector-bunny-net' ), count( $deployed ) );
						} else {
							printf( esc_html__( '%d rules ready to deploy', 'nahnu-cache-connector-bunny-net' ), $enabled_count );
						}
						?>
					</span>
					<span class="wpbc-edge-status-dot <?php echo esc_attr( $is_deployed ? 'is-ok' : 'is-idle' ) ?>"></span>
				</div>
			</div>

			<!-- Deploy results (hidden until deploy runs) -->
			<div id="js-deploy-table" hidden class="wpbc-card wpbc-deploy-results-card">
				<div class="wpbc-deploy-results-header">
					<div class="wpbc-card-title" style="margin:0"><?php esc_html_e( 'Deployment results', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<span id="js-deploy-count" class="wpbc-deploy-count"></span>
				</div>
				<table class="widefat striped" style="font-size:12px;margin-top:10px"><thead><tr><th><?php esc_html_e( 'Rule', 'nahnu-cache-connector-bunny-net' ); ?></th><th><?php esc_html_e( 'Status', 'nahnu-cache-connector-bunny-net' ); ?></th><th><?php esc_html_e( 'Message', 'nahnu-cache-connector-bunny-net' ); ?></th></tr></thead><tbody id="js-deploy-rows"></tbody></table>
			</div>

			<!-- TTL -->
			<div class="wpbc-card" style="margin-bottom:16px">
				<div class="wpbc-card-title"><?php esc_html_e( 'Edge cache TTL', 'nahnu-cache-connector-bunny-net' ); ?></div>
				<select id="js-ttl">
					<?php foreach ( [ 3600 => __( '1 hour', 'nahnu-cache-connector-bunny-net' ), 86400 => __( '1 day', 'nahnu-cache-connector-bunny-net' ), 604800 => __( '1 week (recommended)', 'nahnu-cache-connector-bunny-net' ), 2592000 => __( '30 days', 'nahnu-cache-connector-bunny-net' ) ] as $val => $label ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $saved_ttl, $val ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<!-- Rules table -->
			<div class="wpbc-card" style="padding:0;overflow:hidden">
				<table class="wpbc-rules-table">
					<colgroup><col style="width:46px"><col><col style="width:80px"></colgroup>
					<thead><tr><th>#</th><th><?php esc_html_e( 'Rule', 'nahnu-cache-connector-bunny-net' ); ?></th><th style="text-align:center"><?php esc_html_e( 'Enabled', 'nahnu-cache-connector-bunny-net' ); ?></th></tr></thead>
					<tbody>
					<?php
					$rule_defs = [
						[ self::RULE_FORCE_SSL,            1,  __( 'Force SSL',                      'nahnu-cache-connector-bunny-net' ), __( 'HTTP → HTTPS at the CDN edge', 'nahnu-cache-connector-bunny-net' ),                                       true ],
						[ self::RULE_DISABLE_SHIELD_ADMIN,         2,  __( 'Disable Shield & WAF: admin',       'nahnu-cache-connector-bunny-net' ), __( '/wp-admin/* with wpbc_role cookie, role-restricted, same as REST rule. Optimizer is separate (rule 7) and applies to everyone.', 'nahnu-cache-connector-bunny-net' ), true ],
					[ self::RULE_DISABLE_SHIELD_REST_LOGGEDIN, 3,  __( 'Disable Shield & WAF: REST (role-restricted)', 'nahnu-cache-connector-bunny-net' ), __( '/wp-json/* with wpbc_role cookie, WAF bypass only for roles selected in Settings. Public REST requests keep WAF.', 'nahnu-cache-connector-bunny-net' ), true ],
						[ self::RULE_BYPASS_LOGGED_IN,     4,  __( 'Bypass: logged-in users',         'nahnu-cache-connector-bunny-net' ), __( 'wordpress_logged_in_*, comment_author_*, wp-postpass_*', 'nahnu-cache-connector-bunny-net' ),             true ],
						[ self::RULE_BYPASS_ADMIN,         5,  __( 'Bypass: WP admin & PHP',          'nahnu-cache-connector-bunny-net' ), __( '/wp-admin/* and *.php requests', 'nahnu-cache-connector-bunny-net' ),                                    true ],
						[ self::RULE_ADMIN_BYPASS_PC,      6,  __( 'Bypass Perma-Cache: admin',       'nahnu-cache-connector-bunny-net' ), __( 'Admin responses never stored in Perma-Cache', 'nahnu-cache-connector-bunny-net' ),                       true ],
						[ self::RULE_ADMIN_DISABLE_OPT,    7,  __( 'Disable Optimizer: admin',        'nahnu-cache-connector-bunny-net' ), __( '/wp-admin/* and /wp-login.php, applies to all visitors regardless of role', 'nahnu-cache-connector-bunny-net' ), true ],
						[ self::RULE_BYPASS_CRON,          8,  __( 'Bypass: wp-cron.php',             'nahnu-cache-connector-bunny-net' ), __( 'Cron must always hit origin fresh', 'nahnu-cache-connector-bunny-net' ),                                 true ],
						[ self::RULE_BYPASS_REST,          9,  __( 'Bypass: REST API',                'nahnu-cache-connector-bunny-net' ), __( '/wp-json/* is dynamic, never cached', 'nahnu-cache-connector-bunny-net' ),                              true ],
						[ self::RULE_BYPASS_POST,          10,  __( 'Bypass: POST requests',           'nahnu-cache-connector-bunny-net' ), __( 'All form submissions and AJAX POST bypass cache', 'nahnu-cache-connector-bunny-net' ),                   true ],
						[ self::RULE_BYPASS_FEEDS,         11, __( 'Bypass: RSS/Atom feeds',          'nahnu-cache-connector-bunny-net' ), __( 'Feeds always served fresh from origin', 'nahnu-cache-connector-bunny-net' ),                             true ],
						[ self::RULE_BYPASS_WOO,           12, __( 'Bypass: WooCommerce pages',       'nahnu-cache-connector-bunny-net' ), __( 'Cart, checkout, my-account (auto-resolved)', 'nahnu-cache-connector-bunny-net' ),                        class_exists( 'WooCommerce' ) ],
						[ self::RULE_BYPASS_WOO_COOKIE,    13, __( 'Bypass: WooCommerce cookies',     'nahnu-cache-connector-bunny-net' ), __( 'woocommerce_cart_hash, session cookies', 'nahnu-cache-connector-bunny-net' ),                            class_exists( 'WooCommerce' ) ],
						[ self::RULE_BYPASS_SC,            17, __( 'Bypass: SureCart pages',          'nahnu-cache-connector-bunny-net' ), __( 'Checkout, dashboard, order confirmation', 'nahnu-cache-connector-bunny-net' ),                           class_exists( 'SureCart' ) ],
						[ self::RULE_BYPASS_SC_COOKIE,     16, __( 'Bypass: SureCart cookies',        'nahnu-cache-connector-bunny-net' ), __( 'sc_session, surecart_*, sc_cart', 'nahnu-cache-connector-bunny-net' ),                                   class_exists( 'SureCart' ) ],
						[ self::RULE_BYPASS_FC,            19, __( 'Bypass: FluentCart pages',         'nahnu-cache-connector-bunny-net' ), __( 'Checkout, cart, receipt, shop, account', 'nahnu-cache-connector-bunny-net' ),                            defined( 'FLUENTCART_VERSION' ) ],
						[ self::RULE_BYPASS_FC_COOKIE,     18, __( 'Bypass: FluentCart cookies',       'nahnu-cache-connector-bunny-net' ), __( 'fct_cart_hash', 'nahnu-cache-connector-bunny-net' ),                                                     defined( 'FLUENTCART_VERSION' ) ],
						[ self::RULE_BYPASS_WOO_AJAX,       12, __( 'Bypass: WooCommerce AJAX',          'nahnu-cache-connector-bunny-net' ), __( '/?wc-ajax=* front-end cart operations not covered by PHP rule', 'nahnu-cache-connector-bunny-net' ),            class_exists( 'WooCommerce' ) ],
						[ self::RULE_BYPASS_WOO_ORDER,      15, __( 'Bypass: WooCommerce order pages',    'nahnu-cache-connector-bunny-net' ), __( 'order-received/* and order-pay/* under the checkout path', 'nahnu-cache-connector-bunny-net' ),              class_exists( 'WooCommerce' ) ],
						[ self::RULE_BYPASS_EDD,            20, __( 'Bypass: Easy Digital Downloads',     'nahnu-cache-connector-bunny-net' ), __( 'Checkout, success, failure, purchase history pages', 'nahnu-cache-connector-bunny-net' ),                    false ],
						[ self::RULE_BYPASS_EDD_COOKIE,     21, __( 'Bypass: EDD session cookies',        'nahnu-cache-connector-bunny-net' ), __( 'edd_items_in_cart, edd_user_address', 'nahnu-cache-connector-bunny-net' ),                                   false ],
						[ self::RULE_STRIP_VARY,            56, __( 'Strip Vary header',                  'nahnu-cache-connector-bunny-net' ), __( 'Sets Vary: Accept-Encoding only, improving CDN cache hit rates', 'nahnu-cache-connector-bunny-net' ),         true ],
						[ self::RULE_FORCE_STATIC_CACHE,    57, __( 'Force cache: static assets',         'nahnu-cache-connector-bunny-net' ), __( 'Overrides no-cache on CSS/JS/images from misconfigured origins', 'nahnu-cache-connector-bunny-net' ),        true ],
												[ self::RULE_BYPASS_UM,           22, __( 'Bypass: Ultimate Member',            'nahnu-cache-connector-bunny-net' ), __( 'User, login, register, members, account, password-reset pages', 'nahnu-cache-connector-bunny-net' ),     false ],
						[ self::RULE_BYPASS_SWPM,         23, __( 'Bypass: Simple Membership',          'nahnu-cache-connector-bunny-net' ), __( 'Login, registration, join, profile pages', 'nahnu-cache-connector-bunny-net' ),                         false ],
						[ self::RULE_BYPASS_SWPM_COOKIE,  24, __( 'Bypass: Simple Membership cookies',  'nahnu-cache-connector-bunny-net' ), __( 'simple_wp_membership_*, swpm_in_use, wp_swpm_in_use', 'nahnu-cache-connector-bunny-net' ),              false ],
						[ self::RULE_BYPASS_PMS,          25, __( 'Bypass: Paid Member Subscriptions',  'nahnu-cache-connector-bunny-net' ), __( 'Login, register, account, success, lost password pages', 'nahnu-cache-connector-bunny-net' ),           false ],
												[ self::RULE_BYPASS_UR,            26, __( 'Bypass: User Registration pages',    'nahnu-cache-connector-bunny-net' ), __( 'Login, myaccount, registration, lost password, thank you pages', 'nahnu-cache-connector-bunny-net' ),  false ],
						[ self::RULE_BYPASS_UR_COOKIE,     27, __( 'Bypass: User Registration cookie',   'nahnu-cache-connector-bunny-net' ), __( 'wp_user_registration_session_* session cookie', 'nahnu-cache-connector-bunny-net' ),                   false ],
						[ self::RULE_BYPASS_WPMEM,         28, __( 'Bypass: WP-Members pages',           'nahnu-cache-connector-bunny-net' ), __( 'Login, register, user profile pages', 'nahnu-cache-connector-bunny-net' ),                            false ],
												[ self::RULE_BYPASS_WCFMVM,        29, __( 'Bypass: WCFMvm vendor pages',        'nahnu-cache-connector-bunny-net' ), __( 'Vendor membership and registration pages', 'nahnu-cache-connector-bunny-net' ),                          false ],
						[ self::RULE_BYPASS_RCP,           30, __( 'Bypass: Restrict Content pages',     'nahnu-cache-connector-bunny-net' ), __( 'Registration, account, login redirect pages', 'nahnu-cache-connector-bunny-net' ),                    false ],
						[ self::RULE_BYPASS_PPRESS,        31, __( 'Bypass: ProfilePress pages',         'nahnu-cache-connector-bunny-net' ), __( 'Checkout, success, failure, profile, terms pages', 'nahnu-cache-connector-bunny-net' ),               false ],
						[ self::RULE_BYPASS_PPRESS_COOKIE, 32, __( 'Bypass: ProfilePress session cookie','nahnu-cache-connector-bunny-net' ), __( 'ppwp_wp_session cookie', 'nahnu-cache-connector-bunny-net' ),                                         false ],
												[ self::RULE_BYPASS_EM,            33, __( 'Bypass: Events Manager pages',    'nahnu-cache-connector-bunny-net' ), __( 'Events, locations, bookings, edit pages', 'nahnu-cache-connector-bunny-net' ),                          false ],
						[ self::RULE_BYPASS_EM_COOKIE,     34, __( 'Bypass: Events Manager cookies',  'nahnu-cache-connector-bunny-net' ), __( 'em_notices, em_search_events', 'nahnu-cache-connector-bunny-net' ),                                     false ],
						[ self::RULE_BYPASS_AMELIA,        35, __( 'Bypass: Amelia cabinet pages',    'nahnu-cache-connector-bunny-net' ), __( 'Customer, employee, manager panel pages', 'nahnu-cache-connector-bunny-net' ),                          false ],
						[ self::RULE_BYPASS_AMELIA_COOKIE, 36, __( 'Bypass: Amelia auth cookies',    'nahnu-cache-connector-bunny-net' ), __( 'ameliaToken, ameliaUserEmail', 'nahnu-cache-connector-bunny-net' ),                                     false ],
												[ self::RULE_BYPASS_LATEPOINT,       37, __( 'Bypass: LatePoint cabinet page',       'nahnu-cache-connector-bunny-net' ), __( 'Customer cabinet page (latepoint_page_customer-cabinet)', 'nahnu-cache-connector-bunny-net' ),            false ],
						[ self::RULE_BYPASS_LATEPOINT_COOKIE, 38, __( 'Bypass: LatePoint cookies',            'nahnu-cache-connector-bunny-net' ), __( 'latepoint_customer_logged_in_*, latepoint_cart_*', 'nahnu-cache-connector-bunny-net' ),                    false ],
						[ self::RULE_BYPASS_WPEM,            39, __( 'Bypass: WP Event Manager pages',       'nahnu-cache-connector-bunny-net' ), __( 'Submit, dashboard, login pages', 'nahnu-cache-connector-bunny-net' ),                                      false ],
						[ self::RULE_BYPASS_WPEM_COOKIE,     40, __( 'Bypass: WP Event Manager cookies',    'nahnu-cache-connector-bunny-net' ), __( 'wp-event-manager-submitting-* (event, organizer, venue)', 'nahnu-cache-connector-bunny-net' ),              false ],
												[ self::RULE_BYPASS_IHC,            41, __( 'Bypass: IHC Membership pages',    'nahnu-cache-connector-bunny-net' ), __( 'Login, register, lost pass, user, checkout, thank-you pages', 'nahnu-cache-connector-bunny-net' ),            defined( 'IHC_PATH' ) ],
						[ self::RULE_BYPASS_IHC_COOKIE,     42, __( 'Bypass: IHC Membership cookies',  'nahnu-cache-connector-bunny-net' ), __( 'ihc_register (social login data), ihc_cheat_off (concurrent login)', 'nahnu-cache-connector-bunny-net' ),      defined( 'IHC_PATH' ) ],
						[ self::RULE_BYPASS_PMPRO,          43, __( 'Bypass: PMPro pages',              'nahnu-cache-connector-bunny-net' ), __( 'Account, billing, cancel, checkout, confirmation, invoice, levels, login, profile', 'nahnu-cache-connector-bunny-net' ), defined( 'PMPRO_VERSION' ) ],
						[ self::RULE_BYPASS_ARM,            44, __( 'Bypass: ARMember pages',           'nahnu-cache-connector-bunny-net' ), __( 'Login, register, change password, guest, thank-you, member panel and more', 'nahnu-cache-connector-bunny-net' ),  defined( 'MEMBERSHIP_DIR' ) ],
						[ self::RULE_BYPASS_MEPR,           45, __( 'Bypass: MemberPress pages',        'nahnu-cache-connector-bunny-net' ), __( 'Account, login, thank-you, coaching, unauthorized pages', 'nahnu-cache-connector-bunny-net' ),                   defined( 'MEPR_VERSION' ) ],
						[ self::RULE_BYPASS_MEPR_COOKIE,    46, __( 'Bypass: MemberPress paywall cookie', 'nahnu-cache-connector-bunny-net' ), __( 'mp3pi141592pw — paywall view-counter (MemberPress documents CDNs must not cache)', 'nahnu-cache-connector-bunny-net' ), defined( 'MEPR_VERSION' ) ],
						[ self::RULE_BYPASS_GIVE,           47, __( 'Bypass: GiveWP pages',              'nahnu-cache-connector-bunny-net' ), __( 'Success, failure, donation history, donor dashboard pages', 'nahnu-cache-connector-bunny-net' ),                defined( 'GIVE_VERSION' ) ],
						[ self::RULE_BYPASS_GIVE_COOKIE,    48, __( 'Bypass: GiveWP session cookies',    'nahnu-cache-connector-bunny-net' ), __( 'wp-give_session_* and wp-give_session_reset_nonce_*', 'nahnu-cache-connector-bunny-net' ),                      defined( 'GIVE_VERSION' ) ],
						[ self::RULE_BYPASS_WPUF,           49, __( 'Bypass: WP User Frontend pages',   'nahnu-cache-connector-bunny-net' ), __( 'Login, registration, account, subscription, payment pages', 'nahnu-cache-connector-bunny-net' ),             defined( 'WPUF_VERSION' ) ],
						[ self::RULE_BYPASS_WPUF_COOKIE,    50, __( 'Bypass: WPUF guest upload cookie', 'nahnu-cache-connector-bunny-net' ), __( 'wpuf_guest_upload — anonymous file upload session token', 'nahnu-cache-connector-bunny-net' ),               defined( 'WPUF_VERSION' ) ],
						[ self::RULE_BYPASS_STM,            51, __( 'Bypass: MasterStudy LMS pages',    'nahnu-cache-connector-bunny-net' ), __( 'Student account, checkout, wishlist, instructor/membership pages', 'nahnu-cache-connector-bunny-net' ),      defined( 'MS_LMS_VERSION' ) ],
						[ self::RULE_BYPASS_STM_COOKIE,     52, __( 'Bypass: MasterStudy LMS cookies',  'nahnu-cache-connector-bunny-net' ), __( 'stm_lms_notauth_cart, stm_lms_course_buy — guest cart session', 'nahnu-cache-connector-bunny-net' ),          defined( 'MS_LMS_VERSION' ) ],
						[ self::RULE_BYPASS_MASTERIYO,      53, __( 'Bypass: Masteriyo LMS pages',      'nahnu-cache-connector-bunny-net' ), __( 'Account, checkout, learn, instructor registration, course list pages', 'nahnu-cache-connector-bunny-net' ),   defined( 'MASTERIYO_VERSION' ) ],
						[ self::RULE_BYPASS_MASTERIYO_COOKIE, 54, __( 'Bypass: Masteriyo session cookie', 'nahnu-cache-connector-bunny-net' ), __( 'wp_masteriyo_session_* — course cart session', 'nahnu-cache-connector-bunny-net' ),                         defined( 'MASTERIYO_VERSION' ) ],
						[ self::RULE_BYPASS_LEARNDASH,      55, __( 'Bypass: LearnDash pages',          'nahnu-cache-connector-bunny-net' ), __( 'Registration and profile shortcode pages ([ld_registration], [ld_profile])', 'nahnu-cache-connector-bunny-net' ), defined( 'LEARNDASH_VERSION' ) ],
						[ self::RULE_BYPASS_SENSEI,         56, __( 'Bypass: Sensei LMS pages',         'nahnu-cache-connector-bunny-net' ), __( 'My courses (student dashboard) and course archive shortcode pages', 'nahnu-cache-connector-bunny-net' ),   defined( 'SENSEI_LMS_VERSION' ) ],
						[ self::RULE_BYPASS_ACADEMY,        57, __( 'Bypass: Academy LMS pages',        'nahnu-cache-connector-bunny-net' ), __( 'Dashboard, course archive, instructor/student registration, login, password reset', 'nahnu-cache-connector-bunny-net' ), defined( 'ACADEMY_VERSION' ) ],
						[ self::RULE_BYPASS_FCOM,           58, __( 'Bypass: FluentCommunity portal',   'nahnu-cache-connector-bunny-net' ), __( 'Entire /{portal_slug}/* path — SPA that sends nocache headers on every request', 'nahnu-cache-connector-bunny-net' ), defined( 'FLUENT_COMMUNITY_PLUGIN_VERSION' ) ],
						[ self::RULE_BYPASS_LLMS,           59, __( 'Bypass: LifterLMS pages',          'nahnu-cache-connector-bunny-net' ), __( 'Checkout, student dashboard, course catalog, memberships catalog', 'nahnu-cache-connector-bunny-net' ),    defined( 'LLMS_PLUGIN_FILE' ) ],
						[ self::RULE_BYPASS_TUTOR,          60, __( 'Bypass: Tutor LMS pages',          'nahnu-cache-connector-bunny-net' ), __( 'Student dashboard, instructor/student registration, table of contents', 'nahnu-cache-connector-bunny-net' ), defined( 'TUTOR_VERSION' ) ],
						[ self::RULE_BYPASS_FAFFILIATE,     72, __( 'Bypass: FluentAffiliate portal',   'nahnu-cache-connector-bunny-net' ), __( 'Affiliate dashboard page ([fluent_affiliate_portal] shortcode)', 'nahnu-cache-connector-bunny-net' ),    defined( 'FLUENT_AFFILIATE_VERSION' ) ],
						[ self::RULE_BYPASS_SUREDASH,       73, __( 'Bypass: SureDash portal pages',    'nahnu-cache-connector-bunny-net' ), __( 'Entire /portal/* CPT slug + login/register pages', 'nahnu-cache-connector-bunny-net' ),                   defined( 'SUREDASHBOARD_VER' ) ],
						[ self::RULE_DISABLE_SHIELD_IP,      74, __( 'Disable Shield: trusted IP whitelist', 'nahnu-cache-connector-bunny-net' ), __( 'Disables WAF for IPs entered in Settings — use for SaaS services, office IPs, staging servers', 'nahnu-cache-connector-bunny-net' ), ! empty( $opts['shield_bypass_ips'] ?? '' ) ],
												[ self::RULE_CUSTOM_BYPASS,        61, __( 'Custom URL exclusions',           'nahnu-cache-connector-bunny-net' ), __( 'Your configured paths from the textarea below', 'nahnu-cache-connector-bunny-net' ),                     true ],
						[ self::RULE_CACHE_HTML,           62, __( 'Cache HTML',                      'nahnu-cache-connector-bunny-net' ), __( 'Cache HTTP 200 responses for anonymous visitors', 'nahnu-cache-connector-bunny-net' ),                    true ],
						[ self::RULE_NO_BROWSER_CACHE,     63, __( 'No browser cache: HTML',          'nahnu-cache-connector-bunny-net' ), __( 'Browsers always refetch fresh after a CDN purge', 'nahnu-cache-connector-bunny-net' ),                   true ],
						[ self::RULE_STATIC_BROWSER_CACHE, 64, __( 'Long browser cache: assets',      'nahnu-cache-connector-bunny-net' ), __( '1-year browser cache for CSS, JS, images, fonts', 'nahnu-cache-connector-bunny-net' ),                   true ],
						[ self::RULE_STATIC_IGNORE_QS,     65, __( 'Ignore query string: CSS/JS',     'nahnu-cache-connector-bunny-net' ), __( '?ver=6.4.1 and ?ver=6.4.2 share one cache entry', 'nahnu-cache-connector-bunny-net' ),                   true ],
						[ self::RULE_SECURITY_HEADERS,     66, __( 'Security headers',                'nahnu-cache-connector-bunny-net' ), __( 'X-Content-Type-Options, X-Frame-Options, X-XSS-Protection, Referrer-Policy, Permissions-Policy', 'nahnu-cache-connector-bunny-net' ), true ],
						[ self::RULE_BYPASS_SEARCH,        67, __( 'Bypass: search results',         'nahnu-cache-connector-bunny-net' ), __( '/?s=*, search is dynamic and must never be cached', 'nahnu-cache-connector-bunny-net' ),                true ],
						[ self::RULE_UPLOADS_DISABLE_OPT,  68, __( 'Disable Optimizer: uploads',     'nahnu-cache-connector-bunny-net' ), __( 'Prevents double-compression when an image optimisation plugin is active', 'nahnu-cache-connector-bunny-net' ), true ],
						[ self::RULE_CORS_ASSETS,          71, __( 'CORS: fonts & static assets',    'nahnu-cache-connector-bunny-net' ), __( 'Access-Control-Allow-Origin: * for fonts, required for cross-origin font loading', 'nahnu-cache-connector-bunny-net' ), true ],
					];
					$enabled_rules = $opts['enabled_rules'] ?? null;
					foreach ( $rule_defs as [ $key, $num, $name, $desc, $show ] ) :
						if ( ! $show ) { continue; }
						$rule_enabled = $enabled_rules === null || in_array( $key, $enabled_rules, true );
						$plugin_aware = in_array( $num, [ 12, 13, 14, 15, 16, 17 ], true );
					?>
						<tr>
							<td><span class="wpbc-rule-num"><?php echo esc_html( $num ); ?></span></td>
							<td>
								<div class="wpbc-rule-name">
									<?php echo esc_html( $name ); ?>
									<?php if ( $plugin_aware ) : ?><span class="wpbc-plugin-badge"><?php esc_html_e( 'plugin-aware', 'nahnu-cache-connector-bunny-net' ); ?></span><?php endif; ?>
								</div>
								<div class="wpbc-rule-desc"><?php echo esc_html( $desc ); ?></div>
							</td>
							<td>
								<div class="wpbc-toggle-cell">
									<label class="wpbc-toggle">
										<input type="checkbox" name="wpbc_rule_enabled[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $rule_enabled ); ?>>
										<div class="wpbc-toggle-track"></div>
										<div class="wpbc-toggle-thumb <?php echo esc_attr( $rule_enabled ? 'is-on' : '' ); ?>"></div>
									</label>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="wpbc-card" style="margin-top:16px">
				<div class="wpbc-card-title"><?php esc_html_e( 'Custom cache exclusions', 'nahnu-cache-connector-bunny-net' ); ?></div>
				<p class="wpbc-card-desc"><?php esc_html_e( 'One path per line. Supports wildcards. Changes take effect on next Deploy or Update.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				<textarea id="wpbc-custom-bypass" name="<?php echo esc_attr( self::OPT ); ?>[custom_bypass_paths]" rows="5" style="width:100%;font-family:monospace;font-size:12px" placeholder="/my-account/*&#10;/checkout/*&#10;/members/*"><?php echo esc_textarea( $opts['custom_bypass_paths'] ?? '' ); ?></textarea>
			</div>

			<div class="wpbc-card" style="margin-top:16px">
				<div class="wpbc-card-title"><?php esc_html_e( 'Shield WAF — trusted IP whitelist', 'nahnu-cache-connector-bunny-net' ); ?></div>
				<p class="wpbc-card-desc"><?php esc_html_e( 'One IP address or CIDR range per line. When Bunny Shield is active, requests from these IPs bypass WAF inspection entirely. Use for SaaS automation services (e.g. OttoKit), office networks, staging servers, or payment gateway callback IPs. Changes take effect on next Deploy or Update.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				<textarea id="wpbc-shield-ips" name="<?php echo esc_attr( self::OPT ); ?>[shield_bypass_ips]" rows="5" style="width:100%;font-family:monospace;font-size:12px" placeholder="192.168.1.1&#10;10.0.0.0/8&#10;203.0.113.42"><?php echo esc_textarea( $opts['shield_bypass_ips'] ?? '' ); ?></textarea>
			</div>

			<div class="wpbc-unofficial"><?php esc_html_e( 'WP Cache Connector for Bunny.net is an unofficial plugin and is not affiliated with or endorsed by Bunny.net.', 'nahnu-cache-connector-bunny-net' ); ?></div>
		</div>

		<!-- ══════════════ MANUAL PURGE ══════════════ -->
		<div id="wpbc-tab-purge" class="wpbc-panel" hidden>

			<div class="wpbc-purge-hero">
				<div class="wpbc-purge-icon">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
				</div>
				<h3><?php esc_html_e( 'Purge Bunny CDN cache', 'nahnu-cache-connector-bunny-net' ); ?></h3>
				<p><?php esc_html_e( 'Instantly clears all cached content from your Bunny Pull Zone. The cache warmer will re-populate the edge after purge.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				<button class="wpbc-btn wpbc-btn-primary" id="js-purge" style="font-size:14px;padding:10px 26px" <?php disabled( ! $api->is_configured() ); ?>>
					<?php esc_html_e( 'Purge all cache now', 'nahnu-cache-connector-bunny-net' ); ?>
				</button>
				<span id="js-purge-result" class="wpbc-inline" style="display:block;margin-top:12px" aria-live="polite"></span>
			</div>

			<?php if ( ! empty( $log[0] ) ) : $last = $log[0]; ?>
			<div class="wpbc-card">
				<div class="wpbc-card-title"><?php esc_html_e( 'Last purge', 'nahnu-cache-connector-bunny-net' ); ?></div>
				<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:16px;margin-top:12px">
					<div><div class="wpbc-stat-label"><?php esc_html_e( 'Time', 'nahnu-cache-connector-bunny-net' ); ?></div><div style="font-size:13px;font-weight:500;font-family:monospace;margin-top:4px"><?php echo esc_html( $last['time'] ); ?></div></div>
					<div><div class="wpbc-stat-label"><?php esc_html_e( 'Triggered by', 'nahnu-cache-connector-bunny-net' ); ?></div><div style="font-size:13px;font-weight:500;margin-top:4px"><?php echo esc_html( $last['context'] ); ?></div></div>
					<div><div class="wpbc-stat-label"><?php esc_html_e( 'Result', 'nahnu-cache-connector-bunny-net' ); ?></div><div style="font-size:13px;font-weight:600;margin-top:4px;color:<?php echo $last['success'] ? 'var(--wpbc-green)' : 'var(--wpbc-red)'; ?>"><?php echo $last['success'] ? esc_html__( 'Success', 'nahnu-cache-connector-bunny-net' ) : esc_html( $last['message'] ); ?></div></div>
				</div>
			</div>
			<?php endif; ?>

			<div class="wpbc-card">
				<div class="wpbc-card-title"><?php esc_html_e( 'Purge a single URL', 'nahnu-cache-connector-bunny-net' ); ?></div>
				<p class="wpbc-card-desc"><?php esc_html_e( 'Purge one specific URL or path from the CDN cache. Supports wildcards, e.g. https://yoursite.com/blog/* to purge all blog pages.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				<div class="wpbc-row-flex">
					<input type="url" id="wpbc-purge-url-input" placeholder="https://yoursite.com/my-page/" style="flex:1" <?php disabled( ! $api->is_configured() ); ?>>
					<button class="wpbc-btn wpbc-btn-secondary" id="js-purge-url" <?php disabled( ! $api->is_configured() ); ?>>
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
						<?php esc_html_e( 'Purge URL', 'nahnu-cache-connector-bunny-net' ); ?>
					</button>
				</div>
				<span id="js-purge-url-result" class="wpbc-inline" style="display:block;margin-top:8px" aria-live="polite"></span>
				<div class="wpbc-field-hint" style="margin-top:8px"><?php esc_html_e( 'Tip: use * at the end to purge all pages under a path, e.g. /blog/*', 'nahnu-cache-connector-bunny-net' ); ?></div>
			</div>

			<div class="wpbc-card">
				<div class="wpbc-card-title"><?php esc_html_e( 'Cache warmer', 'nahnu-cache-connector-bunny-net' ); ?></div>
				<p class="wpbc-card-desc" style="margin-bottom:12px"><?php esc_html_e( 'Crawls your sitemap via WP cron to pre-populate the CDN edge after a purge.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				<button class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-warm-now"><?php esc_html_e( 'Warm cache now', 'nahnu-cache-connector-bunny-net' ); ?></button>
				<span id="js-warm-result" class="wpbc-inline" aria-live="polite"></span>
			</div>

			<div class="wpbc-unofficial"><?php esc_html_e( 'WP Cache Connector for Bunny.net is an unofficial plugin and is not affiliated with or endorsed by Bunny.net.', 'nahnu-cache-connector-bunny-net' ); ?></div>
		</div>

		<!-- ══════════════ PURGE LOG ══════════════ -->
		<div id="wpbc-tab-log" class="wpbc-panel" hidden>
			<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px">
				<div class="wpbc-section-label" style="margin:0">
					<?php printf( esc_html__( 'Last %d purge events', 'nahnu-cache-connector-bunny-net' ), count( $log ) ); ?>
				</div>
				<?php if ( ! empty( $log ) ) : ?>
				<button class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-clear-log">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
					<?php esc_html_e( 'Clear log', 'nahnu-cache-connector-bunny-net' ); ?>
				</button>
				<?php endif; ?>
			</div>
			<?php if ( empty( $log ) ) : ?>
				<p style="color:var(--wpbc-text-2);font-size:13px" id="js-log-empty"><?php esc_html_e( 'No purge events recorded yet.', 'nahnu-cache-connector-bunny-net' ); ?></p>
			<?php else : ?>
				<div class="wpbc-log-list" id="js-log-list">
					<?php foreach ( $log as $entry ) : ?>
					<div class="wpbc-log-item">
						<span class="wpbc-log-time"><?php echo esc_html( $entry['time'] ); ?></span>
						<span class="wpbc-log-src wpbc-log-src-<?php echo esc_attr( str_replace( [ ' ', '-' ], '_', $entry['context'] ) ); ?>"><?php echo esc_html( $entry['context'] ); ?></span>
						<span class="wpbc-log-msg"><?php echo esc_html( $entry['success'] ? $entry['message'] : ( $entry['message'] ?: __( 'Failed', 'nahnu-cache-connector-bunny-net' ) ) ); ?></span>
						<span class="wpbc-log-status <?php echo $entry['success'] ? 'is-ok' : 'is-fail'; ?>" aria-label="<?php echo $entry['success'] ? esc_attr__( 'Success', 'nahnu-cache-connector-bunny-net' ) : esc_attr__( 'Failed', 'nahnu-cache-connector-bunny-net' ); ?>">
							<?php if ( $entry['success'] ) : ?>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="13" height="13" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
								<?php esc_html_e( 'OK', 'nahnu-cache-connector-bunny-net' ); ?>
							<?php else : ?>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="13" height="13" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
								<?php esc_html_e( 'Failed', 'nahnu-cache-connector-bunny-net' ); ?>
							<?php endif; ?>
						</span>
					</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<div class="wpbc-unofficial"><?php esc_html_e( 'WP Cache Connector for Bunny.net is an unofficial plugin and is not affiliated with or endorsed by Bunny.net.', 'nahnu-cache-connector-bunny-net' ); ?></div>
		</div>

		<!-- ══════════════ INTEGRATIONS ══════════════ -->
		<div id="wpbc-tab-integrations" class="wpbc-panel" hidden>

			<?php if ( count( $active_cache ) > 1 ) : ?>
			<div class="wpbc-warn-banner">
				&#9888; <?php esc_html_e( 'Multiple cache plugins detected. Please use only one cache plugin to avoid conflicts.', 'nahnu-cache-connector-bunny-net' ); ?>
			</div>
			<?php endif; ?>

			<?php
			// Shared render helper: outputs a section label + integration rows.
			// $rows = [ slug => meta ], $active = active slugs, $status_fn = callable(slug, meta, is_active) => string
			$render_section = function( string $label, array $rows, array $active, callable $status_fn, string $margin = 'margin-top:24px' ) : void {
			?>
			<div class="wpbc-int-section" style="<?php echo esc_attr( $margin ); ?>">
				<div class="wpbc-int-section-label"><?php echo esc_html( $label ); ?></div>
				<div class="wpbc-int-list">
					<?php foreach ( $rows as $slug => $meta ) :
						$is_active  = in_array( $slug, $active, true );
						$status_txt = $status_fn( $slug, $meta, $is_active );
					?>
					<div class="wpbc-int-row <?php echo esc_attr( $is_active ? 'is-active' : '' ); ?>">
						<div class="wpbc-int-info">
							<span class="wpbc-int-name"><?php echo esc_html( $meta['name'] ); ?></span>
							<?php if ( ! empty( $meta['beta'] ) ) : ?>
							<span class="wpbc-int-beta"><?php esc_html_e( 'Beta', 'nahnu-cache-connector-bunny-net' ); ?></span>
							<?php endif; ?>
							<?php if ( ! empty( $meta['type'] ) ) : ?>
							<span class="wpbc-int-author"><?php echo esc_html( $meta['type'] ); ?></span>
							<?php endif; ?>
							<?php if ( ! empty( $meta['detail'] ) ) : ?>
							<span class="wpbc-int-detail"><?php echo esc_html( $meta['detail'] ); ?></span>
							<?php endif; ?>
						</div>
						<span class="wpbc-int-pill <?php echo esc_attr( $is_active ? 'is-active' : 'is-inactive' ); ?>">
							<span class="wpbc-int-dot"></span><?php echo esc_html( $status_txt ); ?>
						</span>
					</div>
					<?php endforeach; ?>
				</div>
			</div>
			<?php }; ?>

			<?php $render_section(
				__( 'Cache plugins', 'nahnu-cache-connector-bunny-net' ),
				$cache_cat,
				$active_cache,
				fn( $slug, $meta, $active ) => $active
					? __( 'Active', 'nahnu-cache-connector-bunny-net' )
					: __( 'Not detected', 'nahnu-cache-connector-bunny-net' ),
				''
			); ?>

			<?php $render_section(
				__( 'Ecommerce, cart bypass rules', 'nahnu-cache-connector-bunny-net' ),
				$ecom_cat,
				$active_ecom,
				fn( $slug, $meta, $active ) => $active
					? __( 'Detected, rules deploy', 'nahnu-cache-connector-bunny-net' )
					: __( 'Not detected', 'nahnu-cache-connector-bunny-net' )
			); ?>

			<?php $render_section(
				__( 'LMS & community plugins, member page bypass', 'nahnu-cache-connector-bunny-net' ),
				$lms_cat,
				$active_lms,
				fn( $slug, $meta, $active ) => $active
					? __( 'Detected, rules deploy', 'nahnu-cache-connector-bunny-net' )
					: __( 'Not detected', 'nahnu-cache-connector-bunny-net' )
			); ?>

			<?php $render_section(
				__( 'Multilingual, translated URL bypass', 'nahnu-cache-connector-bunny-net' ),
				$multi_cat,
				$active_multi,
				fn( $slug, $meta, $active ) => $active
					? __( 'Detected, translated URLs included', 'nahnu-cache-connector-bunny-net' )
					: __( 'Not detected', 'nahnu-cache-connector-bunny-net' )
			); ?>

			<?php $render_section(
				__( 'Membership plugins, protected page bypass', 'nahnu-cache-connector-bunny-net' ),
				$member_cat,
				$active_member,
				fn( $slug, $meta, $active ) => $active
					? __( 'Detected, pages bypass cache', 'nahnu-cache-connector-bunny-net' )
					: __( 'Not detected', 'nahnu-cache-connector-bunny-net' )
			); ?>

			<?php $render_section(
				__( 'Forum, event &amp; booking plugins', 'nahnu-cache-connector-bunny-net' ),
				$feb_cat,
				$active_feb,
				fn( $slug, $meta, $active ) => $active
					? __( 'Detected', 'nahnu-cache-connector-bunny-net' )
					: __( 'Not detected', 'nahnu-cache-connector-bunny-net' )
			); ?>

			<?php
			// SEO: determine which plugin is actually in use
			$in_use_slug = null;
			foreach ( $seo_cat as $slug => $meta ) {
				if ( $slug === 'wpcore' ) continue;
				if ( in_array( $slug, $active_seo, true ) ) { $in_use_slug = $slug; break; }
			}
			if ( $in_use_slug === null && in_array( 'wpcore', $active_seo, true ) ) {
				$in_use_slug = 'wpcore';
			}
			$render_section(
				__( 'SEO plugins, cache warmer sitemap', 'nahnu-cache-connector-bunny-net' ),
				$seo_cat,
				$active_seo,
				function( $slug, $meta, $active ) use ( $in_use_slug ) {
					if ( $slug === $in_use_slug )                     return __( 'In use', 'nahnu-cache-connector-bunny-net' );
					if ( $active && $slug === 'wpcore' )              return __( 'Fallback only', 'nahnu-cache-connector-bunny-net' );
					if ( $active )                                    return __( 'Detected', 'nahnu-cache-connector-bunny-net' );
					return __( 'Not detected', 'nahnu-cache-connector-bunny-net' );
				}
			); ?>

			<!-- Manual sitemap override -->
			<div class="wpbc-card" style="margin-top:24px">
				<div class="wpbc-card-title"><?php esc_html_e( 'Manual sitemap URL', 'nahnu-cache-connector-bunny-net' ); ?></div>
				<p class="wpbc-card-desc"><?php esc_html_e( 'If your SEO plugin is not listed above or uses a non-standard sitemap path, enter the full URL here. This overrides auto-detection. Leave blank to use auto-detection.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				<div class="wpbc-field-row" style="border-bottom:none;padding-bottom:0">
					<div>
						<div class="wpbc-field-label"><?php esc_html_e( 'Sitemap URL', 'nahnu-cache-connector-bunny-net' ); ?></div>
						<div class="wpbc-field-hint"><?php esc_html_e( 'Sitemap index files are supported, the warmer recurses into child sitemaps.', 'nahnu-cache-connector-bunny-net' ); ?></div>
					</div>
					<div class="wpbc-field-ctrl">
						<div class="wpbc-row-flex">
							<input type="url" id="wpbc-sitemap-url" name="<?php echo esc_attr( self::OPT ); ?>[sitemap_url]" value="<?php echo esc_attr( $opts['sitemap_url'] ?? '' ); ?>" placeholder="https://yoursite.com/sitemap.xml" style="flex:1">
							<button type="button" class="wpbc-btn wpbc-btn-secondary wpbc-btn-sm" id="js-test-sitemap"><?php esc_html_e( 'Test', 'nahnu-cache-connector-bunny-net' ); ?></button>
						</div>
						<span id="js-sitemap-result" class="wpbc-inline" aria-live="polite"></span>
					</div>
				</div>
			</div>

			<?php
			// Compatible plugins: render with conflict variant
			$render_compat = function( string $label, array $rows, array $active, string $margin = 'margin-top:24px' ) : void {
			?>
			<div class="wpbc-int-section" style="<?php echo esc_attr( $margin ); ?>">
				<div class="wpbc-int-section-label"><?php echo esc_html( $label ); ?></div>
				<div class="wpbc-int-list">
					<?php foreach ( $rows as $slug => $meta ) :
						$is_active   = in_array( $slug, $active, true );
						$is_conflict = ! empty( $meta['conflict'] );
						if ( $is_conflict ) {
							$pill_class = $is_active ? 'is-conflict' : 'is-inactive';
							$pill_label = $is_active ? __( 'Conflict warning', 'nahnu-cache-connector-bunny-net' ) : __( 'Not detected', 'nahnu-cache-connector-bunny-net' );
						} else {
							$pill_class = $is_active ? 'is-compat' : 'is-inactive';
							$pill_label = $is_active ? __( 'Active, compatible', 'nahnu-cache-connector-bunny-net' ) : __( 'Not detected', 'nahnu-cache-connector-bunny-net' );
						}
					?>
					<div class="wpbc-int-row <?php echo esc_attr( $is_active ? 'is-active' : '' ); ?>">
						<div class="wpbc-int-info">
							<span class="wpbc-int-name"><?php echo esc_html( $meta['name'] ); ?></span>
							<?php if ( ! empty( $meta['beta'] ) ) : ?>
							<span class="wpbc-int-beta"><?php esc_html_e( 'Beta', 'nahnu-cache-connector-bunny-net' ); ?></span>
							<?php endif; ?>
							<?php if ( ! empty( $meta['type'] ) ) : ?>
							<span class="wpbc-int-author"><?php echo esc_html( $meta['type'] ); ?></span>
							<?php endif; ?>
							<?php if ( ! empty( $meta['detail'] ) ) : ?>
							<span class="wpbc-int-detail"><?php echo esc_html( $meta['detail'] ); ?></span>
							<?php endif; ?>
						</div>
						<span class="wpbc-int-pill <?php echo esc_attr( $pill_class ); ?>">
							<span class="wpbc-int-dot"></span><?php echo esc_html( $pill_label ); ?>
						</span>
					</div>
					<?php endforeach; ?>
				</div>
			</div>
			<?php }; ?>

			<?php $render_compat(
				__( 'Checked, no integration needed', 'nahnu-cache-connector-bunny-net' ),
				$compat_cat,
				$active_compat
			); ?>

			<div class="wpbc-card" style="margin-top:24px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
				<div>
					<div class="wpbc-card-title" style="margin-bottom:4px"><?php esc_html_e( 'Plugin not listed?', 'nahnu-cache-connector-bunny-net' ); ?></div>
					<p class="wpbc-card-desc" style="margin:0"><?php esc_html_e( 'If you use a plugin that is not listed above and want to know whether it needs an integration or is already covered, let us know and we will check it.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				</div>
				<a href="https://www.wpbunnyconnector.com/support/" target="_blank" rel="noopener noreferrer"
				   class="wpbc-btn wpbc-btn-primary" style="white-space:nowrap;flex-shrink:0">
					<?php esc_html_e( 'Request a plugin check', 'nahnu-cache-connector-bunny-net' ); ?>
				</a>
			</div>

			<div class="wpbc-btn-group">
				<button class="wpbc-btn wpbc-btn-primary" id="js-save-integrations"><?php esc_html_e( 'Save', 'nahnu-cache-connector-bunny-net' ); ?></button>
			</div>

			<div class="wpbc-unofficial"><?php esc_html_e( 'WP Cache Connector for Bunny.net is an unofficial plugin and is not affiliated with or endorsed by Bunny.net.', 'nahnu-cache-connector-bunny-net' ); ?></div>
		</div>

		<!-- ══════════════ ABOUT ══════════════ -->
		<div id="wpbc-tab-about" class="wpbc-panel" hidden>
			<div class="wpbc-about-hero">
				<div class="wpbc-about-icon">
					<img src="<?php echo esc_url( WPBC_URL . 'assets/logo.jpg' ); ?>" alt="WP Cache Connector for Bunny.net" style="width:62px;height:62px;border-radius:14px;object-fit:cover;display:block">
				</div>
				<div>
					<h2><?php esc_html_e( 'WP Cache Connector for Bunny.net', 'nahnu-cache-connector-bunny-net' ); ?></h2>
					<p><?php esc_html_e( 'Connects WordPress cache plugins to Bunny.net CDN, automatic purging, 58 edge rules, cache warming, Perma-Cache cleanup, and live CDN stats in one place.', 'nahnu-cache-connector-bunny-net' ); ?></p>
					<p style="font-size:12px;color:#ffffff;margin-top:8px"><?php esc_html_e( 'This plugin is an independent third-party tool designed to help manage and interact with Bunny.net services. It is not affiliated with, endorsed by, or sponsored by Bunny.net.', 'nahnu-cache-connector-bunny-net' ); ?></p>
					<div class="wpbc-about-ver"><?php echo esc_html( 'Version ' . WPBC_VERSION . ' · GPL-2.0+ · Built by Nahnu Plugins' ); ?></div>
				</div>
			</div>

			<div class="wpbc-about-grid">
				<div class="wpbc-about-card">
					<h3><?php esc_html_e( 'Links', 'nahnu-cache-connector-bunny-net' ); ?></h3>
					<a href="https://www.wpbunnyconnector.com/" target="_blank" class="wpbc-about-link"><?php esc_html_e( 'WP Bunny Connector', 'nahnu-cache-connector-bunny-net' ); ?></a>
					<a href="https://www.nahnuplugins.com/" target="_blank" class="wpbc-about-link"><?php esc_html_e( 'Nahnu Plugins', 'nahnu-cache-connector-bunny-net' ); ?></a>
					<a href="https://www.nahnumedia.com/" target="_blank" class="wpbc-about-link"><?php esc_html_e( 'Nahnu Media', 'nahnu-cache-connector-bunny-net' ); ?></a>
					<a href="https://bunny.net" target="_blank" class="wpbc-about-link"><?php esc_html_e( 'Bunny.net Dashboard', 'nahnu-cache-connector-bunny-net' ); ?></a>
					<a href="https://docs.bunny.net" target="_blank" class="wpbc-about-link"><?php esc_html_e( 'Bunny API Docs', 'nahnu-cache-connector-bunny-net' ); ?></a>
				</div>
				<div class="wpbc-about-card">
					<h3><?php esc_html_e( 'System', 'nahnu-cache-connector-bunny-net' ); ?></h3>
					<div class="wpbc-sys-row"><span><?php esc_html_e( 'Plugin version', 'nahnu-cache-connector-bunny-net' ); ?></span><span><?php echo esc_html( WPBC_VERSION ); ?></span></div>
					<div class="wpbc-sys-row"><span>WordPress</span><span><?php echo esc_html( get_bloginfo( 'version' ) ); ?></span></div>
					<div class="wpbc-sys-row"><span>PHP</span><span><?php echo esc_html( PHP_VERSION ); ?></span></div>
					<div class="wpbc-sys-row"><span><?php esc_html_e( 'Bunny API', 'nahnu-cache-connector-bunny-net' ); ?></span><span style="color:<?php echo $api->is_configured() ? 'var(--wpbc-green)' : 'var(--wpbc-red)'; ?>;font-weight:600"><?php echo $api->is_configured() ? esc_html__( 'Connected', 'nahnu-cache-connector-bunny-net' ) : esc_html__( 'Not configured', 'nahnu-cache-connector-bunny-net' ); ?></span></div>
					<div class="wpbc-sys-row"><span><?php esc_html_e( 'Active cache plugins', 'nahnu-cache-connector-bunny-net' ); ?></span><span><?php echo esc_html( empty( $active_cache ) ? __( 'None detected', 'nahnu-cache-connector-bunny-net' ) : implode( ', ', $active_cache ) ); ?></span></div>
				</div>
			</div><!-- /.wpbc-about-grid -->

			<div class="wpbc-unofficial"><?php esc_html_e( 'WP Cache Connector for Bunny.net is an unofficial plugin and is not affiliated with or endorsed by Bunny.net.', 'nahnu-cache-connector-bunny-net' ); ?></div>
		</div><!-- /.wpbc-tab-about -->

		<!-- ══════════════ MORE ══════════════ -->
		<div id="wpbc-tab-more" class="wpbc-panel" hidden>

			<div class="wpbc-section-label"><?php esc_html_e( 'From Nahnu Plugins', 'nahnu-cache-connector-bunny-net' ); ?></div>

			<div class="wpbc-promo-card">
				<div class="wpbc-promo-head">
					<div class="wpbc-promo-icon">
						<img src="<?php echo esc_url( WPBC_URL . 'assets/wp-media-cloud.png' ); ?>" alt="WP Media Cloud" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;display:block">
					</div>
					<div>
						<div class="wpbc-promo-name">WP Media Cloud</div>
						<div class="wpbc-promo-tagline"><?php esc_html_e( 'Offload your WordPress media to Bunny Storage', 'nahnu-cache-connector-bunny-net' ); ?></div>
					</div>
				</div>
				<p class="wpbc-promo-desc"><?php esc_html_e( 'WP Media Cloud connects your WordPress media library directly to Bunny.net Storage zones. Images, videos, and files are automatically offloaded from your server to Bunny Storage and served through your Bunny CDN pull zone, reducing server load, cutting bandwidth costs, and speeding up delivery worldwide.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				<div class="wpbc-promo-features">
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Auto-offload on upload, media goes straight to Bunny Storage', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Bulk migrate existing media library in one click', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'CDN URLs served via your Bunny pull zone for global edge delivery', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( '11 storage regions, DE, NY, LA, SG, SYD, UK, SE, BR, JH, Mumbai, and more', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Works alongside WP Cache Connector for Bunny.net, pair CDN edge caching with media offload', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
				</div>
				<div class="wpbc-promo-actions">
					<a href="https://www.wpmediacloud.com/" target="_blank" rel="noopener" class="wpbc-btn wpbc-btn-primary">
						<?php esc_html_e( 'Get WP Media Cloud', 'nahnu-cache-connector-bunny-net' ); ?>
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
					</a>
				</div>
			</div>

			<div class="wpbc-promo-card">
				<div class="wpbc-promo-head">
					<div class="wpbc-promo-icon">
						<img src="<?php echo esc_url( WPBC_URL . 'assets/wplinkcanvas-icon.png' ); ?>" alt="WP LinkCanvas" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;display:block">
					</div>
					<div>
						<div class="wpbc-promo-name">WP LinkCanvas</div>
						<div class="wpbc-promo-tagline"><?php esc_html_e( 'Your link-in-bio, owned by you', 'nahnu-cache-connector-bunny-net' ); ?></div>
					</div>
				</div>
				<p class="wpbc-promo-desc"><?php esc_html_e( 'Multi-language bio pages with edge geo targeting, 5 beautiful themes, and a self-hosted video player, all inside WordPress. No third-party platform. No monthly fees.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				<div class="wpbc-promo-features">
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Edge geo targeting — show different links to visitors by country', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Multi-language pages with per-country content variations', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Link attribution and click tracking, no third-party scripts', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Self-hosted video player via Bunny Stream, no YouTube required', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( '5 themes, fully customisable, runs entirely inside your WordPress site', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
				</div>
				<div class="wpbc-promo-actions">
					<a href="https://www.wplinkcanvas.com/" target="_blank" rel="noopener" class="wpbc-btn wpbc-btn-primary">
						<?php esc_html_e( 'Visit WP LinkCanvas', 'nahnu-cache-connector-bunny-net' ); ?>
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
					</a>
				</div>
			</div>

			<div class="wpbc-promo-card">
				<div class="wpbc-promo-head">
					<div class="wpbc-promo-icon">
						<img src="<?php echo esc_url( WPBC_URL . 'assets/wpsmartconsent-icon.png' ); ?>" alt="WP Smart Consent" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;display:block">
					</div>
					<div>
						<div class="wpbc-promo-name">WP Smart Consent</div>
						<div class="wpbc-promo-tagline"><?php esc_html_e( 'Geo-aware marketing consent for checkouts and forms', 'nahnu-cache-connector-bunny-net' ); ?></div>
					</div>
				</div>
				<p class="wpbc-promo-desc"><?php esc_html_e( 'Adds a single marketing opt-in to your checkouts and forms, then routes every new subscriber to your CRM in real time. Smart enough to pre-check the box where your local laws allow it, and show it unchecked where they require explicit consent — all driven by the visitor\'s country automatically.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				<div class="wpbc-promo-features">
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Geo-aware opt-in — pre-checked for countries where opt-out consent is legally permitted, unchecked for GDPR countries that require explicit opt-in', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Works with WooCommerce, SureCart, GiveWP, FluentForms, WPForms, Gravity Forms, Contact Form 7, and more', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( '13 cloud CRMs including Mailchimp, Klaviyo, ActiveCampaign, HubSpot, and Brevo — subscriber added the moment they check out', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( '6 WordPress CRMs including FluentCRM, GroundHogg, and WP Fusion — keep everything on your own server if you prefer', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Webhook support — send consent and subscriber data to any endpoint, Zapier, Make, or a custom integration', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Full consent log with timestamp, country, source form, and subscriber details — audit-ready for GDPR and CASL', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
				</div>
				<div class="wpbc-promo-actions">
					<a href="https://www.wpsmartconsent.com/" target="_blank" rel="noopener" class="wpbc-btn wpbc-btn-primary">
						<?php esc_html_e( 'Visit WP Smart Consent', 'nahnu-cache-connector-bunny-net' ); ?>
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
					</a>
				</div>
			</div>

			<div class="wpbc-promo-card">
				<div class="wpbc-promo-head">
					<div class="wpbc-promo-icon">
						<img src="<?php echo esc_url( WPBC_URL . 'assets/smartphonefield-icon.png' ); ?>" alt="Smart Phone Field" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;display:block">
					</div>
					<div>
						<div class="wpbc-promo-name">Smart Phone Field</div>
						<div class="wpbc-promo-tagline"><?php esc_html_e( 'International phone input for WooCommerce', 'nahnu-cache-connector-bunny-net' ); ?></div>
					</div>
				</div>
				<p class="wpbc-promo-desc"><?php esc_html_e( 'Replaces the default WooCommerce phone field with a smart international input. Flag picker, dial codes for 250+ countries, and numbers saved with country code so your CRM and SMS tools can actually use them.', 'nahnu-cache-connector-bunny-net' ); ?></p>
				<div class="wpbc-promo-features">
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Flag picker and dial codes for 250+ countries', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Numbers saved with country code in E.164 format — compatible with Twilio, Klaviyo, and any SMS tool', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Auto-detects country from billing address', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
					<div class="wpbc-promo-feature">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Drop-in replacement, no template changes needed', 'nahnu-cache-connector-bunny-net' ); ?>
					</div>
				</div>
				<div class="wpbc-promo-actions">
					<a href="https://www.smartphonefield.com/" target="_blank" rel="noopener" class="wpbc-btn wpbc-btn-primary">
						<?php esc_html_e( 'Visit Smart Phone Field', 'nahnu-cache-connector-bunny-net' ); ?>
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
					</a>
				</div>
			</div>

			<div class="wpbc-unofficial"><?php esc_html_e( 'WP Cache Connector for Bunny.net is an unofficial plugin and is not affiliated with or endorsed by Bunny.net.', 'nahnu-cache-connector-bunny-net' ); ?></div>
		</div><!-- /.wpbc-tab-more -->

		</div><!-- /.wpbc-wrap -->
		<?php
	}

	// ══════════════════════════════════════════════════════════════════════════
	// HELPERS
	// ══════════════════════════════════════════════════════════════════════════

	private function toggle( string $key, array $opts, string $label, string $hint ): void {
		$checked = ! empty( $opts[ $key ] );
		?>
		<div class="wpbc-toggle-row">
			<div class="wpbc-toggle-info">
				<div class="wpbc-toggle-label"><?php echo esc_html( $label ); ?></div>
				<div class="wpbc-field-hint"><?php echo esc_html( $hint ); ?></div>
			</div>
			<label class="wpbc-toggle">
				<input type="checkbox" name="<?php echo esc_attr( self::OPT . '[' . $key . ']' ); ?>" value="1" <?php checked( $checked ); ?>>
				<div class="wpbc-toggle-track"></div>
				<div class="wpbc-toggle-thumb <?php echo esc_attr( $checked ? 'is-on' : '' ); ?>"></div>
			</label>
		</div>
		<?php
	}

	// Constant forwarding so render_page can use WPBC_Edge_Rules::RULE_* directly
	private const RULE_FORCE_SSL                      = WPBC_Edge_Rules::RULE_FORCE_SSL;
	private const RULE_DISABLE_SHIELD_ADMIN            = WPBC_Edge_Rules::RULE_DISABLE_SHIELD_ADMIN;
	private const RULE_DISABLE_SHIELD_REST_LOGGEDIN    = WPBC_Edge_Rules::RULE_DISABLE_SHIELD_REST_LOGGEDIN;
	private const RULE_BYPASS_LOGGED_IN     = WPBC_Edge_Rules::RULE_BYPASS_LOGGED_IN;
	private const RULE_BYPASS_ADMIN         = WPBC_Edge_Rules::RULE_BYPASS_ADMIN;
	private const RULE_ADMIN_BYPASS_PC      = WPBC_Edge_Rules::RULE_ADMIN_BYPASS_PC;
	private const RULE_ADMIN_DISABLE_OPT    = WPBC_Edge_Rules::RULE_ADMIN_DISABLE_OPT;
	private const RULE_BYPASS_CRON          = WPBC_Edge_Rules::RULE_BYPASS_CRON;
	private const RULE_BYPASS_REST          = WPBC_Edge_Rules::RULE_BYPASS_REST;
	private const RULE_BYPASS_POST          = WPBC_Edge_Rules::RULE_BYPASS_POST;
	private const RULE_BYPASS_FEEDS         = WPBC_Edge_Rules::RULE_BYPASS_FEEDS;
	private const RULE_BYPASS_WOO           = WPBC_Edge_Rules::RULE_BYPASS_WOO;
	private const RULE_BYPASS_WOO_COOKIE    = WPBC_Edge_Rules::RULE_BYPASS_WOO_COOKIE;
	private const RULE_BYPASS_SC            = WPBC_Edge_Rules::RULE_BYPASS_SC;
	private const RULE_BYPASS_SC_COOKIE     = WPBC_Edge_Rules::RULE_BYPASS_SC_COOKIE;
	private const RULE_BYPASS_FC            = WPBC_Edge_Rules::RULE_BYPASS_FC;
	private const RULE_BYPASS_FC_COOKIE     = WPBC_Edge_Rules::RULE_BYPASS_FC_COOKIE;
	private const RULE_CUSTOM_BYPASS        = WPBC_Edge_Rules::RULE_CUSTOM_BYPASS;
	private const RULE_CACHE_HTML           = WPBC_Edge_Rules::RULE_CACHE_HTML;
	private const RULE_NO_BROWSER_CACHE     = WPBC_Edge_Rules::RULE_NO_BROWSER_CACHE;
	private const RULE_STATIC_BROWSER_CACHE = WPBC_Edge_Rules::RULE_STATIC_BROWSER_CACHE;
	private const RULE_STATIC_IGNORE_QS     = WPBC_Edge_Rules::RULE_STATIC_IGNORE_QS;
	private const RULE_SECURITY_HEADERS     = WPBC_Edge_Rules::RULE_SECURITY_HEADERS;
	private const RULE_BYPASS_SEARCH        = WPBC_Edge_Rules::RULE_BYPASS_SEARCH;
	private const RULE_UPLOADS_DISABLE_OPT  = WPBC_Edge_Rules::RULE_UPLOADS_DISABLE_OPT;
	private const RULE_CORS_ASSETS          = WPBC_Edge_Rules::RULE_CORS_ASSETS;
	private const RULE_BYPASS_WOO_AJAX      = WPBC_Edge_Rules::RULE_BYPASS_WOO_AJAX;
	private const RULE_BYPASS_WOO_ORDER     = WPBC_Edge_Rules::RULE_BYPASS_WOO_ORDER;
	private const RULE_BYPASS_EDD           = WPBC_Edge_Rules::RULE_BYPASS_EDD;
	private const RULE_BYPASS_EDD_COOKIE    = WPBC_Edge_Rules::RULE_BYPASS_EDD_COOKIE;
	private const RULE_STRIP_VARY           = WPBC_Edge_Rules::RULE_STRIP_VARY;
	private const RULE_FORCE_STATIC_CACHE   = WPBC_Edge_Rules::RULE_FORCE_STATIC_CACHE;
	private const RULE_BYPASS_UM            = WPBC_Edge_Rules::RULE_BYPASS_UM;
	private const RULE_BYPASS_SWPM         = WPBC_Edge_Rules::RULE_BYPASS_SWPM;
	private const RULE_BYPASS_SWPM_COOKIE  = WPBC_Edge_Rules::RULE_BYPASS_SWPM_COOKIE;
	private const RULE_BYPASS_PMS          = WPBC_Edge_Rules::RULE_BYPASS_PMS;
	private const RULE_BYPASS_UR           = WPBC_Edge_Rules::RULE_BYPASS_UR;
	private const RULE_BYPASS_UR_COOKIE    = WPBC_Edge_Rules::RULE_BYPASS_UR_COOKIE;
	private const RULE_BYPASS_WPMEM        = WPBC_Edge_Rules::RULE_BYPASS_WPMEM;
	private const RULE_BYPASS_WCFMVM       = WPBC_Edge_Rules::RULE_BYPASS_WCFMVM;
	private const RULE_BYPASS_RCP          = WPBC_Edge_Rules::RULE_BYPASS_RCP;
	private const RULE_BYPASS_PPRESS       = WPBC_Edge_Rules::RULE_BYPASS_PPRESS;
	private const RULE_BYPASS_PPRESS_COOKIE= WPBC_Edge_Rules::RULE_BYPASS_PPRESS_COOKIE;
	private const RULE_BYPASS_EM           = WPBC_Edge_Rules::RULE_BYPASS_EM;
	private const RULE_BYPASS_EM_COOKIE    = WPBC_Edge_Rules::RULE_BYPASS_EM_COOKIE;
	private const RULE_BYPASS_AMELIA       = WPBC_Edge_Rules::RULE_BYPASS_AMELIA;
	private const RULE_BYPASS_AMELIA_COOKIE  = WPBC_Edge_Rules::RULE_BYPASS_AMELIA_COOKIE;
	private const RULE_BYPASS_LATEPOINT      = WPBC_Edge_Rules::RULE_BYPASS_LATEPOINT;
	private const RULE_BYPASS_LATEPOINT_COOKIE = WPBC_Edge_Rules::RULE_BYPASS_LATEPOINT_COOKIE;
	private const RULE_BYPASS_WPEM          = WPBC_Edge_Rules::RULE_BYPASS_WPEM;
	private const RULE_BYPASS_WPEM_COOKIE    = WPBC_Edge_Rules::RULE_BYPASS_WPEM_COOKIE;
	private const RULE_BYPASS_IHC            = WPBC_Edge_Rules::RULE_BYPASS_IHC;
	private const RULE_BYPASS_IHC_COOKIE     = WPBC_Edge_Rules::RULE_BYPASS_IHC_COOKIE;
	private const RULE_BYPASS_PMPRO         = WPBC_Edge_Rules::RULE_BYPASS_PMPRO;
	private const RULE_BYPASS_ARM           = WPBC_Edge_Rules::RULE_BYPASS_ARM;
	private const RULE_BYPASS_MEPR         = WPBC_Edge_Rules::RULE_BYPASS_MEPR;
	private const RULE_BYPASS_MEPR_COOKIE  = WPBC_Edge_Rules::RULE_BYPASS_MEPR_COOKIE;
	private const RULE_BYPASS_GIVE         = WPBC_Edge_Rules::RULE_BYPASS_GIVE;
	private const RULE_BYPASS_GIVE_COOKIE  = WPBC_Edge_Rules::RULE_BYPASS_GIVE_COOKIE;
	private const RULE_BYPASS_WPUF         = WPBC_Edge_Rules::RULE_BYPASS_WPUF;
	private const RULE_BYPASS_WPUF_COOKIE  = WPBC_Edge_Rules::RULE_BYPASS_WPUF_COOKIE;
	private const RULE_BYPASS_STM          = WPBC_Edge_Rules::RULE_BYPASS_STM;
	private const RULE_BYPASS_STM_COOKIE   = WPBC_Edge_Rules::RULE_BYPASS_STM_COOKIE;
	private const RULE_BYPASS_MASTERIYO    = WPBC_Edge_Rules::RULE_BYPASS_MASTERIYO;
	private const RULE_BYPASS_MASTERIYO_COOKIE = WPBC_Edge_Rules::RULE_BYPASS_MASTERIYO_COOKIE;
	private const RULE_BYPASS_LEARNDASH    = WPBC_Edge_Rules::RULE_BYPASS_LEARNDASH;
	private const RULE_BYPASS_SENSEI       = WPBC_Edge_Rules::RULE_BYPASS_SENSEI;
	private const RULE_BYPASS_ACADEMY      = WPBC_Edge_Rules::RULE_BYPASS_ACADEMY;
	private const RULE_BYPASS_FCOM         = WPBC_Edge_Rules::RULE_BYPASS_FCOM;
	private const RULE_BYPASS_LLMS         = WPBC_Edge_Rules::RULE_BYPASS_LLMS;
	private const RULE_BYPASS_TUTOR        = WPBC_Edge_Rules::RULE_BYPASS_TUTOR;
	private const RULE_BYPASS_FAFFILIATE   = WPBC_Edge_Rules::RULE_BYPASS_FAFFILIATE;
	private const RULE_BYPASS_SUREDASH     = WPBC_Edge_Rules::RULE_BYPASS_SUREDASH;
	private const RULE_DISABLE_SHIELD_IP   = WPBC_Edge_Rules::RULE_DISABLE_SHIELD_IP;
}
