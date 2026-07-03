<?php
declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

class WPBC_Edge_Rules {

	private const GUIDS_OPT    = 'wpbc_edge_rule_guids';
	private const MAX_PATTERNS = 5;

	public const RULE_FORCE_SSL              = 'force_ssl';
	public const RULE_DISABLE_SHIELD_ADMIN       = 'disable_shield_admin';
	public const RULE_DISABLE_SHIELD_REST_LOGGEDIN = 'disable_shield_rest_loggedin';
	public const RULE_BYPASS_LOGGED_IN       = 'bypass_logged_in';
	public const RULE_BYPASS_ADMIN           = 'bypass_admin';
	public const RULE_ADMIN_BYPASS_PC        = 'admin_bypass_perma_cache';
	public const RULE_ADMIN_DISABLE_OPT      = 'admin_disable_optimizer';
	public const RULE_BYPASS_CRON            = 'bypass_cron';
	public const RULE_BYPASS_REST            = 'bypass_rest';
	public const RULE_BYPASS_POST            = 'bypass_post';
	public const RULE_BYPASS_FEEDS           = 'bypass_feeds';
	public const RULE_BYPASS_WOO             = 'bypass_woo';
	public const RULE_BYPASS_WOO_COOKIE      = 'bypass_woo_cookie';
	public const RULE_BYPASS_SC              = 'bypass_sc';
	public const RULE_BYPASS_SC_COOKIE       = 'bypass_sc_cookie';
	public const RULE_BYPASS_FC              = 'bypass_fc';
	public const RULE_BYPASS_FC_COOKIE       = 'bypass_fc_cookie';
	public const RULE_CUSTOM_BYPASS          = 'custom_bypass';
	public const RULE_CACHE_HTML             = 'cache_html';
	public const RULE_NO_BROWSER_CACHE       = 'no_browser_cache_html';
	public const RULE_STATIC_BROWSER_CACHE   = 'static_browser_cache';
	public const RULE_STATIC_IGNORE_QS       = 'static_ignore_qs';
	public const RULE_SECURITY_HEADERS       = 'security_headers';
	public const RULE_BYPASS_SEARCH          = 'bypass_search';
	public const RULE_UPLOADS_DISABLE_OPT   = 'uploads_disable_optimizer';
	public const RULE_CORS_ASSETS            = 'cors_assets';
	public const RULE_BYPASS_WOO_AJAX        = 'bypass_woo_ajax';
	public const RULE_BYPASS_WOO_ORDER       = 'bypass_woo_order';
	public const RULE_BYPASS_EDD             = 'bypass_edd';
	public const RULE_BYPASS_EDD_COOKIE      = 'bypass_edd_cookie';
	public const RULE_STRIP_VARY            = 'strip_vary';
	public const RULE_FORCE_STATIC_CACHE    = 'force_static_cache';
	public const RULE_BYPASS_UM             = 'bypass_um';
	public const RULE_BYPASS_SWPM          = 'bypass_swpm';
	public const RULE_BYPASS_SWPM_COOKIE   = 'bypass_swpm_cookie';
	public const RULE_BYPASS_PMS           = 'bypass_pms';
	public const RULE_BYPASS_UR            = 'bypass_ur';
	public const RULE_BYPASS_UR_COOKIE     = 'bypass_ur_cookie';
	public const RULE_BYPASS_WPMEM         = 'bypass_wpmem';
	public const RULE_BYPASS_WCFMVM        = 'bypass_wcfmvm';
	public const RULE_BYPASS_RCP           = 'bypass_rcp';
	public const RULE_BYPASS_PPRESS        = 'bypass_ppress';
	public const RULE_BYPASS_PPRESS_COOKIE = 'bypass_ppress_cookie';
	public const RULE_BYPASS_EM            = 'bypass_em';
	public const RULE_BYPASS_EM_COOKIE     = 'bypass_em_cookie';
	public const RULE_BYPASS_AMELIA        = 'bypass_amelia';
	public const RULE_BYPASS_AMELIA_COOKIE  = 'bypass_amelia_cookie';
	public const RULE_BYPASS_LATEPOINT      = 'bypass_latepoint';
	public const RULE_BYPASS_LATEPOINT_COOKIE = 'bypass_latepoint_cookie';
	public const RULE_BYPASS_WPEM          = 'bypass_wpem';
	public const RULE_BYPASS_WPEM_COOKIE    = 'bypass_wpem_cookie';
	public const RULE_BYPASS_IHC            = 'bypass_ihc';
	public const RULE_BYPASS_IHC_COOKIE     = 'bypass_ihc_cookie';
	public const RULE_BYPASS_PMPRO         = 'bypass_pmpro';
	public const RULE_BYPASS_ARM           = 'bypass_arm';
	public const RULE_BYPASS_MEPR         = 'bypass_mepr';
	public const RULE_BYPASS_MEPR_COOKIE  = 'bypass_mepr_cookie';
	public const RULE_BYPASS_GIVE         = 'bypass_give';
	public const RULE_BYPASS_GIVE_COOKIE  = 'bypass_give_cookie';
	public const RULE_BYPASS_WPUF         = 'bypass_wpuf';
	public const RULE_BYPASS_WPUF_COOKIE  = 'bypass_wpuf_cookie';
	public const RULE_BYPASS_STM          = 'bypass_stm';
	public const RULE_BYPASS_STM_COOKIE   = 'bypass_stm_cookie';
	public const RULE_BYPASS_MASTERIYO    = 'bypass_masteriyo';
	public const RULE_BYPASS_MASTERIYO_COOKIE = 'bypass_masteriyo_cookie';
	public const RULE_BYPASS_LEARNDASH    = 'bypass_learndash';
	public const RULE_BYPASS_SENSEI       = 'bypass_sensei';
	public const RULE_BYPASS_ACADEMY      = 'bypass_academy';
	public const RULE_BYPASS_FCOM         = 'bypass_fcom';
	public const RULE_BYPASS_LLMS         = 'bypass_llms';
	public const RULE_BYPASS_TUTOR        = 'bypass_tutor';
	public const RULE_BYPASS_FAFFILIATE      = 'bypass_faffiliate';
	public const RULE_BYPASS_SUREDASH        = 'bypass_suredash';
	public const RULE_DISABLE_SHIELD_IP      = 'disable_shield_ip';


	private const STATIC_EXTS = [ 'css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico', 'woff', 'woff2', 'ttf', 'eot', 'otf' ];

	private WPBC_API     $api;
	private string       $host;
	private string       $host_www;
	private array|null   $enabled_rules_cache = null; // loaded once per deploy

	public function __construct() {
		$this->api      = new WPBC_API();
		$parsed         = wp_parse_url( home_url() );
		$this->host     = $parsed['host'] ?? '';
		$this->host_www = str_starts_with( $this->host, 'www.' )
			? $this->host
			: 'www.' . $this->host;
	}

	public function deploy( int $ttl = 604800, bool $force_cache = false ): array {
		if ( ! $this->api->is_configured() ) {
			return [ 'success' => false, 'results' => [ [ 'label' => 'Error', 'success' => false, 'message' => __( 'Configure API key and Pull Zone first.', 'nahnu-cache-connector-bunny-net' ) ] ] ];
		}

		$results  = [];
		$settings = get_option( 'wpbc_settings', [] );
		$this->enabled_rules_cache = $settings['enabled_rules'] ?? null;

		// ── Step 1: Wipe every [WP Bunny] rule from Bunny ────────────────────
		// This includes tracked GUIDs, orphans from failed deploys, and anything
		// left over from previous versions. A clean slate avoids all slot conflicts.
		$live_rules = $this->api->get_edge_rules();
		if ( ! is_wp_error( $live_rules ) && is_array( $live_rules ) ) {
			foreach ( $live_rules as $rule ) {
				$guid = $rule['Guid'] ?? '';
				$desc = $rule['Description'] ?? '';
				if ( $guid && str_starts_with( $desc, '[WP Bunny]' ) ) {
					$this->api->delete_edge_rule( $guid );
				}
			}
		}

		// Clear stored GUIDs, all rules are being recreated from scratch.
		delete_option( self::GUIDS_OPT );
		$guids = [];

		// Wait for Bunny to propagate deletions before creating new rules.
		// 2 seconds is enough for edge propagation without timing out PHP.
		// Extend execution time for large country lists (37+ rules).
		if ( ! ini_get( 'safe_mode' ) ) {
			set_time_limit( 120 );
		}
		sleep( 2 );

		// ── Step 2: Pull Zone settings ────────────────────────────────────────
		$pz = $this->api->update_pull_zone( [
			'DisableSmartCache'          => true,
			'EnableCacheSlice'           => false,
			'IgnoreQueryStrings'         => false,
			'EnableQueryStringOrdering'  => true,
			'DisableCookies'             => false,
			'CacheControlMaxAgeOverride' => $force_cache ? $ttl : -1,
			'BrowserCacheTime'           => 0,
		] );
		$results['pull_zone_settings'] = [
			'label'   => 'Pull Zone settings',
			'success' => ! is_wp_error( $pz ),
			'message' => is_wp_error( $pz ) ? $pz->get_error_message() : 'Applied',
		];

		$h    = $this->host;
		$hwww = $this->host_www;

		// 1: Force SSL
		$guids = $this->upsert( self::RULE_FORCE_SSL, [
			'OrderIndex' => 1, 'ActionType' => 0, 'ActionParameter1' => '',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] Force SSL: redirect HTTP to HTTPS',
			'Enabled' => true,
			'Triggers' => [ [ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [ "http://{$h}/*", "http://{$hwww}/*" ] ) ), 'PatternMatchingType' => 0 ] ],
		], $guids, $results );

		// 2: Disable Shield & WAF for WP admin
		// 2: Disable Shield & WAF for WP admin, role-restricted via wpbc_role cookie.
		// Same cookie logic as rule 3, only roles selected in Settings get the bypass.
		// TriggerMatchingType 1 = ALL triggers must match (URL AND cookie).
		$guids = $this->upsert( self::RULE_DISABLE_SHIELD_ADMIN, [
			'OrderIndex' => 2, 'ActionType' => 27, 'ActionParameter1' => '',
			'TriggerMatchingType' => 1,
			'Description' => '[WP Bunny] Disable Shield & WAF: WP admin (role-restricted)',
			'Enabled' => true,
			'Triggers' => [
				[ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [
					"https://{$h}/wp-admin/*",
					"https://{$hwww}/wp-admin/*",
				] ) ), 'PatternMatchingType' => 0 ],
				[ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [ '*wpbc_role*' ], 'PatternMatchingType' => 0 ],
			],
			'ExtraActions' => [ [ 'ActionType' => 23, 'ActionParameter1' => '', 'ActionParameter2' => '', 'ActionParameter3' => '' ] ],
		], $guids, $results );

		// 2b: Disable Shield & WAF for REST API, role-scoped cookie
		// The wpbc_role cookie is set on login only for roles the admin selects.
		// TriggerMatchingType 1 = ALL triggers must match (URL AND cookie).
		$guids = $this->upsert( self::RULE_DISABLE_SHIELD_REST_LOGGEDIN, [
			'OrderIndex' => 3, 'ActionType' => 27, 'ActionParameter1' => '',
			'TriggerMatchingType' => 1,
			'Description' => '[WP Bunny] Disable Shield & WAF: REST API (role-restricted)',
			'Enabled' => true,
			'Triggers' => [
				[ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [
					"https://{$h}/wp-json/*",
					"https://{$hwww}/wp-json/*",
				] ) ), 'PatternMatchingType' => 0 ],
				[ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [ '*wpbc_role*' ], 'PatternMatchingType' => 0 ],
			],
			'ExtraActions' => [ [ 'ActionType' => 23, 'ActionParameter1' => '', 'ActionParameter2' => '', 'ActionParameter3' => '' ] ],
		], $guids, $results );

		// 4: Bypass logged-in users
		$guids = $this->upsert( self::RULE_BYPASS_LOGGED_IN, [
			'OrderIndex' => 4, 'ActionType' => 3, 'ActionParameter1' => '0',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] Bypass: logged-in users',
			'Enabled' => true,
			'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [ '*wordpress_logged_in_*', '*wp-postpass_*' ], 'PatternMatchingType' => 0 ] ],
		], $guids, $results );

		// 5: Bypass WP admin & PHP
		$admin_patterns = $this->both_hosts( [ '/wp-admin/*', '/*.php*' ] );
		$guids = $this->upsert_batches( self::RULE_BYPASS_ADMIN, '[WP Bunny] Bypass: WP admin & PHP', '0', $admin_patterns, $guids, $results, 5 );

		// 6: Bypass Perma-Cache for admin
		$guids = $this->upsert( self::RULE_ADMIN_BYPASS_PC, [
			'OrderIndex' => 6, 'ActionType' => 15, 'ActionParameter1' => '',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] Bypass Perma-Cache: WP admin & PHP',
			'Enabled' => true,
			'Triggers' => [ [ 'Type' => 0, 'PatternMatches' => array_values( array_unique( $admin_patterns ) ), 'PatternMatchingType' => 0 ] ],
		], $guids, $results );

		// 7: Disable Optimizer for admin & login
		$guids = $this->upsert( self::RULE_ADMIN_DISABLE_OPT, [
			'OrderIndex' => 7, 'ActionType' => 12, 'ActionParameter1' => '',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] Disable Optimizer: WP admin & login',
			'Enabled' => true,
			'Triggers' => [ [ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [ "https://{$h}/wp-admin/*", "https://{$hwww}/wp-admin/*", "https://{$h}/wp-login.php*", "https://{$hwww}/wp-login.php*" ] ) ), 'PatternMatchingType' => 0 ] ],
		], $guids, $results );

		// 8: Bypass wp-cron.php
		$guids = $this->upsert( self::RULE_BYPASS_CRON, [
			'OrderIndex' => 8, 'ActionType' => 3, 'ActionParameter1' => '0',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] Bypass: wp-cron.php',
			'Enabled' => true,
			'Triggers' => [ [ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [ "https://{$h}/wp-cron.php*", "https://{$hwww}/wp-cron.php*" ] ) ), 'PatternMatchingType' => 0 ] ],
		], $guids, $results );

		// 9: Bypass REST API
		$guids = $this->upsert( self::RULE_BYPASS_REST, [
			'OrderIndex' => 9, 'ActionType' => 3, 'ActionParameter1' => '0',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] Bypass: REST API',
			'Enabled' => true,
			'Triggers' => [ [ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [ "https://{$h}/wp-json/*", "https://{$hwww}/wp-json/*" ] ) ), 'PatternMatchingType' => 0 ] ],
		], $guids, $results );

		// 10: Bypass POST requests
		$guids = $this->upsert( self::RULE_BYPASS_POST, [
			'OrderIndex' => 10, 'ActionType' => 3, 'ActionParameter1' => '0',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] Bypass: POST requests (forms/AJAX)',
			'Enabled' => true,
			'Triggers' => [ [ 'Type' => 6, 'PatternMatches' => [ 'POST' ], 'PatternMatchingType' => 0 ] ],
		], $guids, $results );

		// 11: Bypass feeds
		$guids = $this->upsert( self::RULE_BYPASS_FEEDS, [
			'OrderIndex' => 11, 'ActionType' => 3, 'ActionParameter1' => '0',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] Bypass: RSS/Atom feeds',
			'Enabled' => true,
			'Triggers' => [ [ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [ "https://{$h}/feed/*", "https://{$hwww}/feed/*", "https://{$h}/*/feed/*", "https://{$hwww}/*/feed/*" ] ) ), 'PatternMatchingType' => 0 ] ],
		], $guids, $results );

		// 12-15: WooCommerce
		if ( class_exists( 'WooCommerce' ) ) {
			// 12: WooCommerce front-end AJAX — add to cart, update cart, apply coupon, etc.
			// /?wc-ajax=* is not covered by the /*.php* rule (that only hits admin).
			$guids = $this->upsert( self::RULE_BYPASS_WOO_AJAX, [
				'OrderIndex' => 12, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: WooCommerce AJAX (wc-ajax)',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [
					"https://{$h}/?wc-ajax=*",
					"https://{$hwww}/?wc-ajax=*",
				] ) ), 'PatternMatchingType' => 0 ] ],
			], $guids, $results );

			// 13: WooCommerce pages — cart, checkout, my-account, shop
			$woo = $this->both_hosts( $this->get_woo_paths() );
			$guids = $this->upsert_batches( self::RULE_BYPASS_WOO, '[WP Bunny] Bypass: WooCommerce pages', '0', $woo, $guids, $results, 13 );

			// 14: WooCommerce session cookies — bypass when cart has items
			// Removed woocommerce_items_in_cart: set for all sessions, over-bypasses.
			$guids = $this->upsert( self::RULE_BYPASS_WOO_COOKIE, [
				'OrderIndex' => 14, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: WooCommerce session cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [ '*woocommerce_cart_hash*', '*woocommerce_session_*' ], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );

			// 15: WooCommerce order-received & order-pay — dynamic, never cache.
			// Checkout path is configurable so we build from the checkout page slug.
			$checkout_url = wc_get_page_permalink( 'checkout' );
			$checkout_path = $checkout_url ? rtrim( wp_parse_url( $checkout_url, PHP_URL_PATH ), '/' ) : '/checkout';
			$guids = $this->upsert( self::RULE_BYPASS_WOO_ORDER, [
				'OrderIndex' => 15, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: WooCommerce order received & pay',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [
					"https://{$h}{$checkout_path}/order-received/*",
					"https://{$hwww}{$checkout_path}/order-received/*",
					"https://{$h}{$checkout_path}/order-pay/*",
					"https://{$hwww}{$checkout_path}/order-pay/*",
				] ) ), 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 16-17: SureCart
		if ( class_exists( 'SureCart' ) ) {
			$sc = $this->both_hosts( $this->get_surecart_paths() );
			if ( ! empty( $sc ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_SC, '[WP Bunny] Bypass: SureCart pages', '0', $sc, $guids, $results, 17 );
			}
			$guids = $this->upsert( self::RULE_BYPASS_SC_COOKIE, [
				'OrderIndex' => 16, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: SureCart session cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [ '*sc_session*', '*surecart_*', '*sc_cart*', '*sc_customer*' ], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 16-17: FluentCart
		if ( defined( 'FLUENTCART_VERSION' ) ) {
			$fc = $this->both_hosts( $this->get_fluentcart_paths() );
			if ( ! empty( $fc ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_FC, '[WP Bunny] Bypass: FluentCart pages', '0', $fc, $guids, $results, 19 );
			}
			$guids = $this->upsert( self::RULE_BYPASS_FC_COOKIE, [
				'OrderIndex' => 18, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: FluentCart session cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [ '*fct_cart_hash*' ], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 20-21: Easy Digital Downloads
		if ( class_exists( 'Easy_Digital_Downloads' ) || defined( 'EDD_VERSION' ) ) {
			$edd_page_ids = array_filter( [
				(int) edd_get_option( 'purchase_page',         0 ),
				(int) edd_get_option( 'success_page',          0 ),
				(int) edd_get_option( 'failure_page',          0 ),
				(int) edd_get_option( 'purchase_history_page', 0 ),
				(int) edd_get_option( 'login_redirect_page',   0 ),
			] );
			$edd_paths = [];
			foreach ( $edd_page_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $edd_paths[] = $p; }
			}
			$edd_patterns = $this->both_hosts( array_values( array_unique( array_filter( $edd_paths ) ) ) );
			if ( ! empty( $edd_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_EDD, '[WP Bunny] Bypass: Easy Digital Downloads pages', '0', $edd_patterns, $guids, $results, 20 );
			}
			$guids = $this->upsert( self::RULE_BYPASS_EDD_COOKIE, [
				'OrderIndex' => 21, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: Easy Digital Downloads session cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [ '*edd_items_in_cart*', '*edd_user_address*' ], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 22-25: Membership plugins
		// Ultimate Member — pages stored as IDs in um_options[core_{slug}]
		if ( defined( 'UM_VERSION' ) ) {
			$um_opts  = get_option( 'um_options', [] );
			$um_slugs = [ 'user', 'login', 'register', 'members', 'logout', 'account', 'password-reset' ];
			$um_paths = [];
			foreach ( $um_slugs as $slug ) {
				$id = (int) ( $um_opts[ "core_{$slug}" ] ?? 0 );
				if ( $id > 0 ) {
					foreach ( $this->resolve_paths( $id ) as $p ) { $um_paths[] = $p; }
				}
			}
			$um_patterns = $this->both_hosts( array_values( array_unique( array_filter( $um_paths ) ) ) );
			if ( ! empty( $um_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_UM, '[WP Bunny] Bypass: Ultimate Member pages', '0', $um_patterns, $guids, $results, 22 );
			}
		}

		// Simple Membership — pages stored as URLs in swpm-settings; own auth cookies
		if ( defined( 'SIMPLE_WP_MEMBERSHIP_VER' ) ) {
			$swpm    = get_option( 'swpm-settings', [] );
			$swpm_urls = array_filter( [
				$swpm['login-page-url']        ?? '',
				$swpm['registration-page-url'] ?? '',
				$swpm['join-us-page-url']      ?? '',
				$swpm['profile-page-url']      ?? '',
			] );
			$swpm_paths = [];
			foreach ( $swpm_urls as $url ) {
				$path = wp_parse_url( $url, PHP_URL_PATH );
				if ( $path ) {
					$swpm_paths[] = rtrim( $path, '/' ) . '/*';
				}
			}
			$swpm_patterns = $this->both_hosts( array_values( array_unique( array_filter( $swpm_paths ) ) ) );
			if ( ! empty( $swpm_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_SWPM, '[WP Bunny] Bypass: Simple Membership pages', '0', $swpm_patterns, $guids, $results, 23 );
			}
			// SWPM sets its own auth cookies separate from wordpress_logged_in_*
			$guids = $this->upsert( self::RULE_BYPASS_SWPM_COOKIE, [
				'OrderIndex' => 24, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: Simple Membership auth cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*simple_wp_membership_*',
					'*swpm_in_use*',
					'*wp_swpm_in_use*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// Paid Member Subscriptions — pages stored as IDs in pms_general_settings
		if ( defined( 'PMS_VERSION' ) ) {
			$pms_opts  = get_option( 'pms_general_settings', [] );
			$pms_keys  = [ 'login_page', 'register_page', 'account_page', 'register_success_page', 'lost_password_page' ];
			$pms_paths = [];
			foreach ( $pms_keys as $key ) {
				$id = (int) ( $pms_opts[ $key ] ?? 0 );
				if ( $id > 0 ) {
					foreach ( $this->resolve_paths( $id ) as $p ) { $pms_paths[] = $p; }
				}
			}
			$pms_patterns = $this->both_hosts( array_values( array_unique( array_filter( $pms_paths ) ) ) );
			if ( ! empty( $pms_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_PMS, '[WP Bunny] Bypass: Paid Member Subscriptions pages', '0', $pms_patterns, $guids, $results, 25 );
			}
		}

		// 26-27: User Registration & Membership
		if ( defined( 'UR_VERSION' ) ) {
			$ur_page_ids = array_filter( [
				(int) get_option( 'user_registration_login_page_id',               0 ),
				(int) get_option( 'user_registration_myaccount_page_id',           0 ),
				(int) get_option( 'user_registration_registration_page_id',        0 ),
				(int) get_option( 'user_registration_lost_password_page_id',       0 ),
				(int) get_option( 'user_registration_member_registration_page_id', 0 ),
				(int) get_option( 'user_registration_membership_pricing_page_id',  0 ),
				(int) get_option( 'user_registration_thank_you_page_id',           0 ),
			] );
			$ur_paths = [];
			foreach ( $ur_page_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $ur_paths[] = $p; }
			}
			$ur_patterns = $this->both_hosts( array_values( array_unique( array_filter( $ur_paths ) ) ) );
			if ( ! empty( $ur_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_UR, '[WP Bunny] Bypass: User Registration pages', '0', $ur_patterns, $guids, $results, 26 );
			}
			// UR session cookie — similar to WooCommerce, must bypass when active
			$guids = $this->upsert( self::RULE_BYPASS_UR_COOKIE, [
				'OrderIndex' => 27, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: User Registration session cookie',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*wp_user_registration_session_*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 28: WP-Members — pages stored as URLs in wpmembers_settings['user_pages']
		if ( defined( 'WPMEM_VERSION' ) ) {
			$wpmem_settings = get_option( 'wpmembers_settings', [] );
			$wpmem_pages    = (array) ( $wpmem_settings['user_pages'] ?? [] );
			$wpmem_paths    = [];
			foreach ( $wpmem_pages as $url ) {
				if ( empty( $url ) ) continue;
				// May be stored as page ID or URL
				if ( is_numeric( $url ) ) {
					$url = get_page_link( (int) $url );
				}
				$path = wp_parse_url( $url, PHP_URL_PATH );
				if ( $path ) {
					$wpmem_paths[] = rtrim( $path, '/' ) . '/*';
				}
			}
			$wpmem_patterns = $this->both_hosts( array_values( array_unique( array_filter( $wpmem_paths ) ) ) );
			if ( ! empty( $wpmem_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_WPMEM, '[WP Bunny] Bypass: WP-Members pages', '0', $wpmem_patterns, $guids, $results, 28 );
			}
		}

		// 29: WC Multivendor Membership (WCFMvm) — vendor membership and registration pages
		if ( defined( 'WCFMvm_VERSION' ) ) {
			$wcfmvm_pages = get_option( 'wcfm_page_options', [] );
			$wcfmvm_ids   = array_filter( [
				(int) ( $wcfmvm_pages['wcfm_vendor_membership_page_id']   ?? 0 ),
				(int) ( $wcfmvm_pages['wcfm_vendor_registration_page_id'] ?? 0 ),
			] );
			$wcfmvm_paths = [];
			foreach ( $wcfmvm_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $wcfmvm_paths[] = $p; }
			}
			$wcfmvm_patterns = $this->both_hosts( array_values( array_unique( array_filter( $wcfmvm_paths ) ) ) );
			if ( ! empty( $wcfmvm_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_WCFMVM, '[WP Bunny] Bypass: WCFMvm vendor membership pages', '0', $wcfmvm_patterns, $guids, $results, 29 );
			}
		}

		// 30-31: Restrict Content / Kadence Memberships — rcp_settings['registration_page'], ['account_page'], ['login_redirect']
		if ( defined( 'RCP_VERSION' ) || class_exists( 'RCP_Payments' ) ) {
			$rcp_opts  = get_option( 'rcp_settings', [] );
			$rcp_ids   = array_filter( [
				(int) ( $rcp_opts['registration_page'] ?? 0 ),
				(int) ( $rcp_opts['account_page']      ?? 0 ),
				(int) ( $rcp_opts['login_redirect']    ?? 0 ),
			] );
			$rcp_paths = [];
			foreach ( $rcp_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $rcp_paths[] = $p; }
			}
			$rcp_patterns = $this->both_hosts( array_values( array_unique( array_filter( $rcp_paths ) ) ) );
			if ( ! empty( $rcp_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_RCP, '[WP Bunny] Bypass: Restrict Content pages', '0', $rcp_patterns, $guids, $results, 30 );
			}
		}

		// 31-32: ProfilePress (WP User Avatar) — checkout, success, failure, profile, terms pages + session cookie
		if ( defined( 'PPRESS_VERSION_NUMBER' ) ) {
			$ppress_data = get_option( 'ppress_settings_data', [] );
			$ppress_ids  = array_filter( [
				(int) ( $ppress_data['checkout_page_id']          ?? 0 ),
				(int) ( $ppress_data['payment_success_page_id']   ?? 0 ),
				(int) ( $ppress_data['payment_failure_page_id']   ?? 0 ),
				(int) ( $ppress_data['edit_user_profile_url']     ?? 0 ),
				(int) ( $ppress_data['set_user_profile_shortcode'] ?? 0 ),
				(int) ( $ppress_data['terms_page_id']             ?? 0 ),
			] );
			$ppress_paths = [];
			foreach ( $ppress_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $ppress_paths[] = $p; }
			}
			$ppress_patterns = $this->both_hosts( array_values( array_unique( array_filter( $ppress_paths ) ) ) );
			if ( ! empty( $ppress_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_PPRESS, '[WP Bunny] Bypass: ProfilePress pages', '0', $ppress_patterns, $guids, $results, 31 );
			}
			// ProfilePress session cookie (ppwp_wp_session or wordpress_ppwp_wp_session on WP Engine)
			$guids = $this->upsert( self::RULE_BYPASS_PPRESS_COOKIE, [
				'OrderIndex' => 32, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: ProfilePress session cookie',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*ppwp_wp_session*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 33-34: Events Manager — page IDs + notice/search cookies
		if ( defined( 'EM_VERSION' ) ) {
			$em_page_ids = array_filter( [
				(int) get_option( 'dbem_events_page',         0 ),
				(int) get_option( 'dbem_locations_page',      0 ),
				(int) get_option( 'dbem_categories_page',     0 ),
				(int) get_option( 'dbem_tags_page',           0 ),
				(int) get_option( 'dbem_edit_events_page',    0 ),
				(int) get_option( 'dbem_edit_locations_page', 0 ),
				(int) get_option( 'dbem_edit_bookings_page',  0 ),
				(int) get_option( 'dbem_my_bookings_page',    0 ),
			] );
			$em_paths = [];
			foreach ( $em_page_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $em_paths[] = $p; }
			}
			$em_patterns = $this->both_hosts( array_values( array_unique( array_filter( $em_paths ) ) ) );
			if ( ! empty( $em_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_EM, '[WP Bunny] Bypass: Events Manager pages', '0', $em_patterns, $guids, $results, 33 );
			}
			// em_notices (30s flash message) and em_search_events (persistent search state) cookies
			$guids = $this->upsert( self::RULE_BYPASS_EM_COOKIE, [
				'OrderIndex' => 34, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: Events Manager cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*em_notices*',
					'*em_search_events*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 35-36: Amelia Booking — cabinet pages (customer/employee/manager) + auth token cookies
		if ( defined( 'AMELIA_PATH' ) ) {
			$amelia_raw  = get_option( 'amelia_settings', '{}' );
			$amelia_data = is_string( $amelia_raw ) ? (array) json_decode( $amelia_raw, true ) : (array) $amelia_raw;
			$roles        = $amelia_data['roles'] ?? [];
			$cabinet_keys = [ 'customerCabinet', 'employeesCabinet', 'managerCabinet' ];
			$amelia_paths = [];
			foreach ( $cabinet_keys as $key ) {
				$url = $roles[ $key ]['pageUrl'] ?? '';
				if ( $url ) {
					$path = wp_parse_url( $url, PHP_URL_PATH );
					if ( $path ) { $amelia_paths[] = rtrim( $path, '/' ) . '/*'; }
				}
			}
			$amelia_patterns = $this->both_hosts( array_values( array_unique( array_filter( $amelia_paths ) ) ) );
			if ( ! empty( $amelia_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_AMELIA, '[WP Bunny] Bypass: Amelia cabinet pages', '0', $amelia_patterns, $guids, $results, 35 );
			}
			// Amelia sets ameliaToken + ameliaUserEmail for cabinet sessions
			$guids = $this->upsert( self::RULE_BYPASS_AMELIA_COOKIE, [
				'OrderIndex' => 36, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: Amelia auth cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*ameliaToken*',
					'*ameliaUserEmail*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 37-38: LatePoint — customer cabinet page + auth/cart/timezone cookies (hash-suffixed)
		if ( defined( 'LATEPOINT_VERSION' ) ) {
			$lp_page_id   = (int) get_option( 'latepoint_page_customer-cabinet', 0 );
			$lp_paths     = $lp_page_id ? $this->both_hosts( array_filter( $this->resolve_paths( $lp_page_id ) ) ) : [];
			if ( ! empty( $lp_paths ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_LATEPOINT, '[WP Bunny] Bypass: LatePoint cabinet page', '0', $lp_paths, $guids, $results, 37 );
			}
			// Cookies include site-hash suffix — match with wildcard prefix
			$guids = $this->upsert( self::RULE_BYPASS_LATEPOINT_COOKIE, [
				'OrderIndex' => 38, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: LatePoint cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*latepoint_customer_logged_in_*',
					'*latepoint_cart_*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 39-40: WP Event Manager — dashboard/submit pages + submission cookies
		if ( defined( 'EVENT_MANAGER_VERSION' ) ) {
			$wpem_page_ids = array_filter( [
				(int) get_option( 'event_manager_submit_event_form_page_id',     0 ),
				(int) get_option( 'event_manager_submit_organizer_form_page_id', 0 ),
				(int) get_option( 'event_manager_submit_venue_form_page_id',     0 ),
				(int) get_option( 'event_manager_event_dashboard_page_id',       0 ),
				(int) get_option( 'event_manager_organizer_dashboard_page_id',   0 ),
				(int) get_option( 'event_manager_venue_dashboard_page_id',       0 ),
				(int) get_option( 'event_manager_events_page_id',                0 ),
			] );
			// Login page is stored as a URL, not an ID — convert if set
			$wpem_login_url = get_option( 'event_manager_login_page_url', '' );
			if ( $wpem_login_url ) {
				$wpem_login_path = wp_parse_url( $wpem_login_url, PHP_URL_PATH );
				if ( $wpem_login_path ) { $wpem_extra_paths = $this->both_hosts( [ rtrim( $wpem_login_path, '/' ) . '/*' ] ); }
			}
			$wpem_paths = [];
			foreach ( $wpem_page_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $wpem_paths[] = $p; }
			}
			$wpem_paths = array_values( array_unique( array_filter(
				array_merge( $wpem_paths, $wpem_extra_paths ?? [] )
			) ) );
			$wpem_patterns = $this->both_hosts( $wpem_paths );
			if ( ! empty( $wpem_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_WPEM, '[WP Bunny] Bypass: WP Event Manager pages', '0', $wpem_patterns, $guids, $results, 39 );
			}
			// Multi-step form submission state cookies for event, organizer and venue forms
			$guids = $this->upsert( self::RULE_BYPASS_WPEM_COOKIE, [
				'OrderIndex' => 40, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: WP Event Manager submission cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*wp-event-manager-submitting-event-id*',
					'*wp-event-manager-submitting-event-key*',
					'*wp-event-manager-submitting-organizer-id*',
					'*wp-event-manager-submitting-organizer-key*',
					'*wp-event-manager-submitting-venue-id*',
					'*wp-event-manager-submitting-venue-key*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 41-42: Indeed Ultimate Membership Pro (IHC)
		if ( defined( 'IHC_PATH' ) ) {
			$ihc_ids = array_filter( [
				(int) get_option( 'ihc_general_login_default_page',    0 ),
				(int) get_option( 'ihc_general_register_default_page', 0 ),
				(int) get_option( 'ihc_general_lost_pass_page',        0 ),
				(int) get_option( 'ihc_general_user_page',             0 ),
				(int) get_option( 'ihc_checkout_page',                 0 ),
				(int) get_option( 'ihc_thank_you_page',                0 ),
			] );
			$ihc_paths = [];
			foreach ( $ihc_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $ihc_paths[] = $p; }
			}
			$ihc_patterns = $this->both_hosts( array_values( array_unique( array_filter( $ihc_paths ) ) ) );
			if ( ! empty( $ihc_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_IHC, '[WP Bunny] Bypass: IHC Membership pages', '0', $ihc_patterns, $guids, $results, 41 );
			}
			// ihc_register: social-login registration data (1hr); ihc_cheat_off: concurrent-login hash
			$guids = $this->upsert( self::RULE_BYPASS_IHC_COOKIE, [
				'OrderIndex' => 42, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: IHC Membership cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*ihc_register*',
					'*ihc_cheat_off*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 43: Paid Memberships Pro
		if ( defined( 'PMPRO_VERSION' ) ) {
			$pmpro_ids = array_filter( [
				(int) pmpro_getOption( 'account_page_id' ),
				(int) pmpro_getOption( 'billing_page_id' ),
				(int) pmpro_getOption( 'cancel_page_id' ),
				(int) pmpro_getOption( 'checkout_page_id' ),
				(int) pmpro_getOption( 'confirmation_page_id' ),
				(int) pmpro_getOption( 'invoice_page_id' ),
				(int) pmpro_getOption( 'levels_page_id' ),
				(int) pmpro_getOption( 'login_page_id' ),
				(int) pmpro_getOption( 'member_profile_edit_page_id' ),
			] );
			$pmpro_paths = [];
			foreach ( $pmpro_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $pmpro_paths[] = $p; }
			}
			$pmpro_patterns = $this->both_hosts( array_values( array_unique( array_filter( $pmpro_paths ) ) ) );
			if ( ! empty( $pmpro_patterns ) ) {
				// pmpro_visit cookie is suppressed by PMPro itself when WP_CACHE=true — no cookie rule needed
				$guids = $this->upsert_batches( self::RULE_BYPASS_PMPRO, '[WP Bunny] Bypass: Paid Memberships Pro pages', '0', $pmpro_patterns, $guids, $results, 43 );
			}
		}

		// 44: ARMember — pages stored serialised in arm_global_settings
		if ( defined( 'MEMBERSHIP_DIR' ) ) {
			$arm_raw  = get_option( 'arm_global_settings', [] );
			$arm_data = is_string( $arm_raw ) ? (array) maybe_unserialize( $arm_raw ) : (array) $arm_raw;
			$arm_ps   = $arm_data['page_settings'] ?? [];
			$arm_keys = [
				'login_page_id', 'register_page_id', 'change_password_page_id',
				'guest_page_id', 'thank_you_page_id', 'paid_post_page_id',
				'edit_profile_page_id', 'logout_page_id', 'cancel_payment_page_id', 'member_panel_page_id',
			];
			$arm_ids = array_filter( array_map( fn( $k ) => (int) ( $arm_ps[ $k ] ?? 0 ), $arm_keys ) );
			$arm_paths = [];
			foreach ( $arm_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $arm_paths[] = $p; }
			}
			$arm_patterns = $this->both_hosts( array_values( array_unique( array_filter( $arm_paths ) ) ) );
			if ( ! empty( $arm_patterns ) ) {
				// Uses PHP sessions for auth; arm_autolock_cookie_* only for logged-in users (rule 4 covers)
				$guids = $this->upsert_batches( self::RULE_BYPASS_ARM, '[WP Bunny] Bypass: ARMember pages', '0', $arm_patterns, $guids, $results, 44 );
			}
		}

		// 45-46: MemberPress
		if ( defined( 'MEPR_VERSION' ) ) {
			$mepr_raw  = get_option( 'mepr_options', [] );
			$mepr_data = is_array( $mepr_raw ) ? $mepr_raw : (array) maybe_unserialize( $mepr_raw );
			$mepr_keys = [ 'account_page_id', 'login_page_id', 'thankyou_page_id', 'coaching_page_id', 'unauthorized_page_id' ];
			$mepr_ids  = array_filter( array_map( fn( $k ) => (int) ( $mepr_data[ $k ] ?? 0 ), $mepr_keys ) );
			$mepr_paths = [];
			foreach ( $mepr_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $mepr_paths[] = $p; }
			}
			$mepr_patterns = $this->both_hosts( array_values( array_unique( array_filter( $mepr_paths ) ) ) );
			if ( ! empty( $mepr_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_MEPR, '[WP Bunny] Bypass: MemberPress pages', '0', $mepr_patterns, $guids, $results, 45 );
			}
			// mp3pi141592pw: MemberPress paywall view-counter — plugin explicitly documents CDNs must not cache when set
			$guids = $this->upsert( self::RULE_BYPASS_MEPR_COOKIE, [
				'OrderIndex' => 46, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: MemberPress paywall cookie',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*mp3pi141592pw*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 47-48: GiveWP
		// v2 (legacy) forms POST to admin-ajax.php (rule 5/10). v3 forms POST to /?givewp-route=donate (rule 10).
		// The session cookie (wp-give_session_*) must be bypassed to avoid serving cached pages to donors.
		// Success, failure, history, and donor-dashboard pages are dynamic per-donor — bypass them too.
		if ( defined( 'GIVE_VERSION' ) ) {
			$give_settings = get_option( 'give_settings', [] );
			$give_page_ids = array_filter( [
				(int) ( $give_settings['success_page']          ?? 0 ),
				(int) ( $give_settings['failure_page']          ?? 0 ),
				(int) ( $give_settings['history_page']          ?? 0 ),
				(int) ( $give_settings['donor_dashboard_page']  ?? 0 ),
			] );
			$give_paths = [];
			foreach ( $give_page_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $give_paths[] = $p; }
			}
			$give_patterns = $this->both_hosts( array_values( array_unique( array_filter( $give_paths ) ) ) );
			if ( ! empty( $give_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_GIVE, '[WP Bunny] Bypass: GiveWP pages', '0', $give_patterns, $guids, $results, 47 );
			}
			// wp-give_session_* is set on first donation and identifies the anonymous donor session.
			// wp-give_session_reset_nonce_* is the nonce companion cookie. Both must bypass cache.
			$guids = $this->upsert( self::RULE_BYPASS_GIVE_COOKIE, [
				'OrderIndex' => 48, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: GiveWP session cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*wp-give_session_*',
					'*wp-give_session_reset_nonce_*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 49-50: WP User Frontend (WPUF)
		// Login, registration, profile/account, subscription pack, payment pages — all dynamic per-user.
		// wpuf_guest_upload cookie: tracks anonymous file upload tokens — must bypass to prevent cache
		// serving a stale token check page to a different guest.
		if ( defined( 'WPUF_VERSION' ) ) {
			$wpuf_settings = get_option( 'wpuf_profile', [] );
			$wpuf_payment  = get_option( 'wpuf_payment', [] );
			$wpuf_account  = get_option( 'wpuf_my_account', [] );
			$wpuf_posting  = get_option( 'wpuf_frontend_posting', [] );
			$wpuf_ids = array_filter( array_map( 'intval', [
				$wpuf_settings['login_page']             ?? 0,
				$wpuf_settings['redirect_after_login_page'] ?? 0,
				$wpuf_settings['reg_override_page']      ?? 0,
				$wpuf_payment['subscription_page']       ?? 0,
				$wpuf_payment['payment_page']            ?? 0,
				$wpuf_payment['bank_success']            ?? 0,
				$wpuf_account['account_page']            ?? 0,
				$wpuf_posting['edit_page_id']            ?? 0,
			] ) );
			$wpuf_paths = [];
			foreach ( $wpuf_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $wpuf_paths[] = $p; }
			}
			$wpuf_patterns = $this->both_hosts( array_values( array_unique( array_filter( $wpuf_paths ) ) ) );
			if ( ! empty( $wpuf_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_WPUF, '[WP Bunny] Bypass: WP User Frontend pages', '0', $wpuf_patterns, $guids, $results, 49 );
			}
			// wpuf_guest_upload: anonymous file-upload session token (HTTP-only, site-scoped).
			// Without this bypass, CDN may serve a cached page with a stale/mismatched token.
			$guids = $this->upsert( self::RULE_BYPASS_WPUF_COOKIE, [
				'OrderIndex' => 50, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: WP User Frontend guest upload cookie',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*wpuf_guest_upload*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 51-52: MasterStudy LMS
		// user_url (student account), checkout_url, wishlist_url, and optional instructor/membership pages
		// are all per-user dynamic — must bypass.
		// stm_lms_notauth_cart: PHP reads this server-side to restore guest cart on checkout.
		// stm_lms_course_buy: persists course ID through PMP subscription flow — PHP reads server-side.
		if ( defined( 'MS_LMS_VERSION' ) ) {
			$stm_settings = get_option( 'stm_lms_settings', [] );
			$stm_keys = [ 'user_url', 'checkout_url', 'wishlist_url', 'instructor_url_profile', 'student_url_profile', 'certificate_page_url', 'memberships_url' ];
			$stm_ids  = array_filter( array_map( fn( $k ) => (int) ( $stm_settings[ $k ] ?? 0 ), $stm_keys ) );
			$stm_paths = [];
			foreach ( $stm_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $stm_paths[] = $p; }
			}
			$stm_patterns = $this->both_hosts( array_values( array_unique( array_filter( $stm_paths ) ) ) );
			if ( ! empty( $stm_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_STM, '[WP Bunny] Bypass: MasterStudy LMS pages', '0', $stm_patterns, $guids, $results, 51 );
			}
			// stm_lms_notauth_cart: guest course cart — PHP reads to restore at checkout.
			// stm_lms_course_buy: course ID persisted through membership payment redirect.
			$guids = $this->upsert( self::RULE_BYPASS_STM_COOKIE, [
				'OrderIndex' => 52, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: MasterStudy LMS cookies',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*stm_lms_notauth_cart*',
					'*stm_lms_course_buy*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 53-54: Masteriyo LMS
		// Account, checkout, learn, and instructor-registration pages are per-user dynamic.
		// wp_masteriyo_session_* is set when a student adds a course to cart — PHP reads it
		// server-side on checkout to restore the cart. Must bypass to prevent cart data leaking
		// between anonymous users through a cached checkout page.
		if ( defined( 'MASTERIYO_VERSION' ) ) {
			$mto_raw   = get_option( 'masteriyo_settings', [] );
			$mto_pages = $mto_raw['general']['pages'] ?? [];
			$mto_ids   = array_filter( array_map( 'intval', [
				$mto_pages['account_page_id']                 ?? 0,
				$mto_pages['checkout_page_id']                ?? 0,
				$mto_pages['learn_page_id']                   ?? 0,
				$mto_pages['instructor_registration_page_id'] ?? 0,
				$mto_pages['instructors_list_page_id']        ?? 0,
				$mto_pages['courses_page_id']                 ?? 0,
			] ) );
			$mto_paths = [];
			foreach ( $mto_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $mto_paths[] = $p; }
			}
			$mto_patterns = $this->both_hosts( array_values( array_unique( array_filter( $mto_paths ) ) ) );
			if ( ! empty( $mto_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_MASTERIYO, '[WP Bunny] Bypass: Masteriyo LMS pages', '0', $mto_patterns, $guids, $results, 53 );
			}
			// wp_masteriyo_session_COOKIEHASH: cart session cookie — PHP reads server-side to restore cart.
			$guids = $this->upsert( self::RULE_BYPASS_MASTERIYO_COOKIE, [
				'OrderIndex' => 54, 'ActionType' => 3, 'ActionParameter1' => '0',
				'TriggerMatchingType' => 0,
				'Description' => '[WP Bunny] Bypass: Masteriyo LMS session cookie',
				'Enabled' => true,
				'Triggers' => [ [ 'Type' => 1, 'Parameter1' => 'cookie', 'PatternMatches' => [
					'*wp_masteriyo_session_*',
				], 'PatternMatchingType' => 0 ] ],
			], $guids, $results );
		}

		// 55: LearnDash LMS
		// Courses, lessons, topics, quizzes are standard CPTs (publicly accessible URLs), not
		// shortcode pages — they don't need page bypasses. The only pages that need bypassing
		// are the shortcode-driven ones: [ld_registration] and [ld_profile].
		// LearnDash stores these in the 'learndash_settings_registration_pages' WP option.
		// Timer cookies (learndash_timer_cookie_*) are JS-only and never read server-side for
		// page content decisions, so no cookie bypass rule is needed.
		if ( defined( 'LEARNDASH_VERSION' ) ) {
			$ld_reg = get_option( 'learndash_settings_registration_pages', [] );
			$ld_ids = array_filter( array_map( 'intval', [
				$ld_reg['registration']         ?? 0,
				$ld_reg['registration_success'] ?? 0,
				$ld_reg['reset_password_success'] ?? 0,
			] ) );
			$ld_paths = [];
			foreach ( $ld_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $ld_paths[] = $p; }
			}
			$ld_patterns = $this->both_hosts( array_values( array_unique( array_filter( $ld_paths ) ) ) );
			if ( ! empty( $ld_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_LEARNDASH, '[WP Bunny] Bypass: LearnDash registration pages', '0', $ld_patterns, $guids, $results, 55 );
			}
		}

		// 56-60: LMS plugins — Sensei, Academy, FluentCommunity, LifterLMS, Tutor LMS

		// 56: Sensei LMS
		// Courses and lessons are CPTs (cached normally). Only my_course_page (student dashboard)
		// and course_page (course list shortcode page) are per-user dynamic and need bypassing.
		// Settings stored in get_option('sensei-settings') as an array.
		// No session cookies — relies on wordpress_logged_in_* (rule 4).
		if ( defined( 'SENSEI_LMS_VERSION' ) ) {
			$sensei_settings = get_option( 'sensei-settings', [] );
			$sensei_ids      = array_filter( array_map( 'intval', [
				$sensei_settings['my_course_page'] ?? 0,
				$sensei_settings['course_page']    ?? 0,
			] ) );
			$sensei_paths = [];
			foreach ( $sensei_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $sensei_paths[] = $p; }
			}
			$sensei_patterns = $this->both_hosts( array_values( array_unique( array_filter( $sensei_paths ) ) ) );
			if ( ! empty( $sensei_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_SENSEI, '[WP Bunny] Bypass: Sensei LMS pages', '0', $sensei_patterns, $guids, $results, 56 );
			}
		}

		// 57: Academy LMS
		// Dashboard, course archive, instructor/student registration, login, lessons, and
		// password-reset pages are per-user dynamic. Settings are JSON-decoded from
		// get_option('academy_settings'). No separate session cookies beyond wordpress_logged_in_*.
		if ( defined( 'ACADEMY_VERSION' ) ) {
			$academy_raw      = get_option( 'academy_settings', '{}' );
			$academy_settings = json_decode( $academy_raw, true ) ?? [];
			$academy_ids = array_filter( array_map( 'intval', [
				$academy_settings['frontend_dashboard_page']     ?? 0,
				$academy_settings['course_page']                 ?? 0,
				$academy_settings['frontend_instructor_reg_page'] ?? 0,
				$academy_settings['frontend_student_reg_page']   ?? 0,
				$academy_settings['login_page']                  ?? 0,
				$academy_settings['lessons_page']                ?? 0,
				$academy_settings['password_reset_page']         ?? 0,
			] ) );
			$academy_paths = [];
			foreach ( $academy_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $academy_paths[] = $p; }
			}
			$academy_patterns = $this->both_hosts( array_values( array_unique( array_filter( $academy_paths ) ) ) );
			if ( ! empty( $academy_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_ACADEMY, '[WP Bunny] Bypass: Academy LMS pages', '0', $academy_patterns, $guids, $results, 57 );
			}
		}

		// 58: FluentCommunity
		// The entire portal slug (default: /portal/) is a SPA. Every request through
		// renderFullApp() calls nocache_headers() — but we add a CDN-level bypass to
		// guarantee it regardless of what page-cache plugins do upstream.
		// The slug is stored in get_option('fluent_community_settings')['slug'] (default: 'portal').
		if ( defined( 'FLUENT_COMMUNITY_PLUGIN_VERSION' ) ) {
			$fcom_settings = get_option( 'fluent_community_settings', [] );
			$fcom_slug     = ! empty( $fcom_settings['slug'] ) ? sanitize_title( $fcom_settings['slug'] ) : 'portal';
			$fcom_patterns = $this->both_hosts( [ "/{$fcom_slug}/*" ] );
			$guids = $this->upsert_batches( self::RULE_BYPASS_FCOM, '[WP Bunny] Bypass: FluentCommunity portal', '0', $fcom_patterns, $guids, $results, 58 );
		}

		// 59: LifterLMS
		// Checkout and student dashboard (myaccount) must bypass — LifterLMS itself calls
		// nocache_headers() on these pages, but CDN-level bypass is needed to guarantee it.
		// Shop (course catalog) and memberships catalog are public archive pages;
		// bypass them too because they may show per-user enrollment status.
		// Page IDs are direct get_option() values: lifterlms_{page}_page_id.
		// No separate session cookies (uses wordpress_logged_in_*, covered by rule 4).
		if ( defined( 'LLMS_PLUGIN_FILE' ) ) {
			$llms_ids = array_filter( array_map( 'intval', [
				get_option( 'lifterlms_checkout_page_id',    0 ),
				get_option( 'lifterlms_myaccount_page_id',   0 ),
				get_option( 'lifterlms_shop_page_id',        0 ),
				get_option( 'lifterlms_memberships_page_id', 0 ),
			] ) );
			$llms_paths = [];
			foreach ( $llms_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $llms_paths[] = $p; }
			}
			$llms_patterns = $this->both_hosts( array_values( array_unique( array_filter( $llms_paths ) ) ) );
			if ( ! empty( $llms_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_LLMS, '[WP Bunny] Bypass: LifterLMS pages', '0', $llms_patterns, $guids, $results, 59 );
			}
		}

		// 60: Tutor LMS
		// Courses, lessons, quizzes are CPTs (cached normally). Only the student dashboard,
		// instructor/student registration pages, and Table of Contents page are dynamic.
		// Settings stored in get_option('tutor_option') as a serialised array.
		// tutor_notice_hide_registration is admin-only UI state — no CDN bypass needed.
		if ( defined( 'TUTOR_VERSION' ) ) {
			$tutor_option = (array) maybe_unserialize( get_option( 'tutor_option', [] ) );
			$tutor_ids    = array_filter( array_map( 'intval', [
				$tutor_option['tutor_dashboard_page_id']  ?? 0,
				$tutor_option['instructor_register_page'] ?? 0,
				$tutor_option['student_register_page']    ?? 0,
				$tutor_option['tutor_toc_page_id']        ?? 0,
			] ) );
			$tutor_paths = [];
			foreach ( $tutor_ids as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $tutor_paths[] = $p; }
			}
			$tutor_patterns = $this->both_hosts( array_values( array_unique( array_filter( $tutor_paths ) ) ) );
			if ( ! empty( $tutor_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_TUTOR, '[WP Bunny] Bypass: Tutor LMS pages', '0', $tutor_patterns, $guids, $results, 60 );
			}
		}

		// 61: Custom exclusions
		$custom = $this->get_custom_bypass_paths();
		if ( ! empty( $custom ) ) {
			$guids = $this->upsert_batches( self::RULE_CUSTOM_BYPASS, '[WP Bunny] Bypass: custom URL exclusions', '0', $custom, $guids, $results, 61 );
		}

		// 62: Cache HTML
		$guids = $this->upsert( self::RULE_CACHE_HTML, [
			'OrderIndex' => 62, 'ActionType' => 3, 'ActionParameter1' => (string) $ttl,
			'TriggerMatchingType' => 1,
			'Description' => '[WP Bunny] Cache HTML: anonymous visitors',
			'Enabled' => true,
			'Triggers' => [
				[ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [ "https://{$h}/*", "https://{$hwww}/*" ] ) ), 'PatternMatchingType' => 0 ],
				[ 'Type' => 8, 'PatternMatches' => [ '200' ], 'PatternMatchingType' => 0 ],
			],
		], $guids, $results );

		// 63: No browser cache for HTML
		$guids = $this->upsert( self::RULE_NO_BROWSER_CACHE, [
			'OrderIndex' => 63, 'ActionType' => 16, 'ActionParameter1' => '0',
			'TriggerMatchingType' => 1,
			'Description' => '[WP Bunny] No browser cache: HTML pages',
			'Enabled' => true,
			'Triggers' => [
				[ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [ "https://{$h}/*", "https://{$hwww}/*" ] ) ), 'PatternMatchingType' => 0 ],
				[ 'Type' => 8, 'PatternMatches' => [ '200' ], 'PatternMatchingType' => 0 ],
			],
		], $guids, $results );

		// 64: Long browser cache for static assets
		$static_patterns = [];
		foreach ( self::STATIC_EXTS as $ext ) {
			$static_patterns[] = "https://{$h}/*.{$ext}";
			if ( $h !== $hwww ) {
				$static_patterns[] = "https://{$hwww}/*.{$ext}";
			}
		}
		$guids = $this->upsert_batches( self::RULE_STATIC_BROWSER_CACHE, '[WP Bunny] Long browser cache: static assets', '31536000', array_values( array_unique( $static_patterns ) ), $guids, $results, 64, null, 16 );

		// 65: Ignore query string for CSS & JS
		$qs_patterns = [];
		foreach ( [ 'css', 'js' ] as $ext ) {
			$qs_patterns[] = "https://{$h}/*.{$ext}?*";
			if ( $h !== $hwww ) {
				$qs_patterns[] = "https://{$hwww}/*.{$ext}?*";
			}
		}
		$guids = $this->upsert_batches( self::RULE_STATIC_IGNORE_QS, '[WP Bunny] Ignore query string: CSS & JS', '', array_values( array_unique( $qs_patterns ) ), $guids, $results, 65, null, 11 );

		// 66: Security headers
		$guids = $this->upsert( self::RULE_SECURITY_HEADERS, [
			'OrderIndex' => 66, 'ActionType' => 5,
			'ActionParameter1' => 'X-Content-Type-Options', 'ActionParameter2' => 'nosniff',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] Security headers',
			'Enabled' => true,
			'Triggers' => [ [ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [ "https://{$h}/*", "https://{$hwww}/*" ] ) ), 'PatternMatchingType' => 0 ] ],
			'ExtraActions' => [
				[ 'ActionType' => 5, 'ActionParameter1' => 'X-Frame-Options',     'ActionParameter2' => 'SAMEORIGIN',                        'ActionParameter3' => '' ],
				[ 'ActionType' => 5, 'ActionParameter1' => 'Referrer-Policy',     'ActionParameter2' => 'strict-origin-when-cross-origin',   'ActionParameter3' => '' ],
				[ 'ActionType' => 5, 'ActionParameter1' => 'X-XSS-Protection',    'ActionParameter2' => '1; mode=block',                     'ActionParameter3' => '' ],
				[ 'ActionType' => 5, 'ActionParameter1' => 'Permissions-Policy',  'ActionParameter2' => 'geolocation=(), microphone=(), camera=()', 'ActionParameter3' => '' ],
			],
		], $guids, $results );

		// 67: Bypass search results, never cache /?s= queries
		// Search is dynamic, can expose draft content titles, and must not be cached.
		// /?s=* catches primary search; /?*&s=* catches search as a non-first query param.
		// (/?*s=* was too broad — matched any query string containing the letter s.)
		$search_patterns = array_values( array_unique( [
			"https://{$h}/?s=*",
			"https://{$hwww}/?s=*",
			"https://{$h}/?*&s=*",
			"https://{$hwww}/?*&s=*",
		] ) );
		$guids = $this->upsert_batches( self::RULE_BYPASS_SEARCH, '[WP Bunny] Bypass: WordPress search results', '0', $search_patterns, $guids, $results, 67 );

		// 68: Disable Bunny Optimizer for uploads directory
		// Prevents double-compression when an image optimisation plugin (EWWW,
		// ShortPixel, Imagify, etc.) has already optimised the files at source.
		$upload_patterns = $this->both_hosts( [ '/wp-content/uploads/*' ] );
		$guids = $this->upsert_batches( self::RULE_UPLOADS_DISABLE_OPT, '[WP Bunny] Disable Optimizer: uploads directory', '', $upload_patterns, $guids, $results, 68, null, 12 );

		// 69: Strip Vary header from cached responses
		// Bunny may cache separate copies per Accept-Encoding variant when Vary is set.
		// Stripping it ensures a single cache object is shared, improving hit rates.
		$guids = $this->upsert( self::RULE_STRIP_VARY, [
			'OrderIndex' => 69, 'ActionType' => 5,
			'ActionParameter1' => 'Vary', 'ActionParameter2' => 'Accept-Encoding',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] Strip Vary: set to Accept-Encoding only',
			'Enabled' => true,
			'Triggers' => [ [ 'Type' => 0, 'PatternMatches' => array_values( array_unique( [ "https://{$h}/*", "https://{$hwww}/*" ] ) ), 'PatternMatchingType' => 0 ] ],
		], $guids, $results );

		// 70: Force long Cache-Control for static assets
		// Some themes/plugins send Cache-Control: no-cache on CSS/JS/images.
		// Override to ensure static assets are cached at the edge for the full TTL.
		$force_static_patterns = [];
		foreach ( self::STATIC_EXTS as $ext ) {
			$force_static_patterns[] = "https://{$h}/*.{$ext}";
			if ( $h !== $hwww ) {
				$force_static_patterns[] = "https://{$hwww}/*.{$ext}";
			}
		}
		$guids = $this->upsert_batches( self::RULE_FORCE_STATIC_CACHE, '[WP Bunny] Force cache: static assets', '31536000', array_values( array_unique( $force_static_patterns ) ), $guids, $results, 70 );

		// 71: CORS headers for fonts (Access-Control-Allow-Origin: *)
		// Bunny limits PatternMatches to 5 per trigger, so we split non-www and www
		// patterns into separate triggers on the same rule (TriggerMatchingType 0 = ANY).
		$font_exts = [ 'woff', 'woff2', 'ttf', 'eot', 'otf' ];
		$cors_triggers = [];
		// Non-www patterns (always present — 5 extensions = exactly 5, within limit)
		$cors_triggers[] = [
			'Type'               => 0,
			'PatternMatches'     => array_values( array_map( fn( $e ) => "https://{$h}/*.{$e}", $font_exts ) ),
			'PatternMatchingType' => 0,
		];
		// www patterns only if host differs (avoids duplicate trigger with identical patterns)
		if ( $h !== $hwww ) {
			$cors_triggers[] = [
				'Type'               => 0,
				'PatternMatches'     => array_values( array_map( fn( $e ) => "https://{$hwww}/*.{$e}", $font_exts ) ),
				'PatternMatchingType' => 0,
			];
		}
		$guids = $this->upsert( self::RULE_CORS_ASSETS, [
			'OrderIndex' => 71, 'ActionType' => 5,
			'ActionParameter1' => 'Access-Control-Allow-Origin', 'ActionParameter2' => '*',
			'TriggerMatchingType' => 0,
			'Description' => '[WP Bunny] CORS: fonts and static assets',
			'Enabled' => true,
			'Triggers' => $cors_triggers,
			'ExtraActions' => [
				[ 'ActionType' => 5, 'ActionParameter1' => 'Access-Control-Allow-Methods', 'ActionParameter2' => 'GET, HEAD, OPTIONS', 'ActionParameter3' => '' ],
				[ 'ActionType' => 5, 'ActionParameter1' => 'Timing-Allow-Origin',          'ActionParameter2' => '*',                  'ActionParameter3' => '' ],
			],
		], $guids, $results );

		// 72: FluentAffiliate
		// The affiliate portal uses a WP page with the [fluent_affiliate_portal] shortcode.
		// The page ID is stored in get_option('_fa_referral_settings')['dashboard_page_id'].
		// The f_aff cookie is referral-tracking only (records which affiliate referred a visitor
		// for conversion attribution) — it does NOT change rendered HTML content.
		// Auth is via wordpress_logged_in_* (rule 4), so no cookie rule needed.
		if ( defined( 'FLUENT_AFFILIATE_VERSION' ) ) {
			$fa_settings = get_option( '_fa_referral_settings', [] );
			$fa_page_id  = (int) ( $fa_settings['dashboard_page_id'] ?? 0 );
			if ( $fa_page_id > 0 ) {
				$fa_paths    = $this->both_hosts( array_filter( $this->resolve_paths( $fa_page_id ) ) );
				if ( ! empty( $fa_paths ) ) {
					$guids = $this->upsert_batches( self::RULE_BYPASS_FAFFILIATE, '[WP Bunny] Bypass: FluentAffiliate portal page', '0', $fa_paths, $guids, $results, 72 );
				}
			}
		}

		// 73: SureDash
		// SureDash uses a public CPT ('portal') with rewrite slug defaulting to /portal/.
		// All portal CPT URLs render member-specific content (different HTML for logged-in vs not).
		// We bypass the entire CPT slug wildcard to avoid caching any variation.
		// Additionally, the login and register pages (WP pages with SureDash blocks) are stored as
		// IDs in get_option('portal_settings')['login_page']['value'] and ['register_page']['value'].
		// No separate session cookies — relies on wordpress_logged_in_* (rule 4).
		if ( defined( 'SUREDASHBOARD_VER' ) ) {
			$sd_settings      = get_option( 'portal_settings', [] );
			$sd_login_page    = $sd_settings['login_page']    ?? [];
			$sd_register_page = $sd_settings['register_page'] ?? [];
			$sd_login_id      = is_array( $sd_login_page )    && ! empty( $sd_login_page['value'] )    ? (int) $sd_login_page['value']    : 0;
			$sd_register_id   = is_array( $sd_register_page ) && ! empty( $sd_register_page['value'] ) ? (int) $sd_register_page['value'] : 0;
			// Get the portal CPT rewrite slug (defaults to 'portal', filterable via suredash_portal_slug)
			// 'suredash_portal_slug' is SureDash's own filter (defined in their plugin) — not a custom filter registered by this plugin.
			$sd_slug = apply_filters( 'suredash_portal_slug', defined( 'SUREDASHBOARD_SLUG' ) ? SUREDASHBOARD_SLUG : 'portal' );
			$sd_slug = sanitize_title( $sd_slug );
			$sd_patterns = array_merge(
				$this->both_hosts( [ "/{$sd_slug}/*", "/{$sd_slug}/" ] )
			);
			// Add login/register pages if set as separate WP pages
			foreach ( array_filter( [ $sd_login_id, $sd_register_id ] ) as $id ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $sd_patterns[] = 'https://' . $this->host . $p; $sd_patterns[] = 'https://' . $this->host_www . $p; }
			}
			$sd_patterns = array_values( array_unique( array_filter( $sd_patterns ) ) );
			if ( ! empty( $sd_patterns ) ) {
				$guids = $this->upsert_batches( self::RULE_BYPASS_SUREDASH, '[WP Bunny] Bypass: SureDash portal pages', '0', $sd_patterns, $guids, $results, 73 );
			}
		}

		// 74: Disable Shield & WAF — trusted IP whitelist
		// Disables WAF inspection for any IP addresses entered in Settings.
		// Common use cases: SaaS automation services, office/VPN IPs,
		// staging servers, payment gateway callback IPs, monitoring services.
		// IPs are batched 5 per rule trigger (Bunny API limit) via upsert_batches.
		// Supports individual IPs (1.2.3.4) and CIDR ranges (10.0.0.0/8).
		$raw_ips = get_option( 'wpbc_settings', [] )['shield_bypass_ips'] ?? '';
		$ip_list = array_values( array_unique( array_filter(
			array_map( 'trim', explode( "\n", str_replace( "\r", '', $raw_ips ) ) )
		) ) );
		if ( ! empty( $ip_list ) ) {
			$guids = $this->upsert_batches(
				self::RULE_DISABLE_SHIELD_IP,
				'[WP Bunny] Disable Shield & WAF: trusted IP whitelist',
				'',
				$ip_list,
				$guids,
				$results,
				74,
				null,
				27,  // ActionType 27 = Disable Shield
				5    // Trigger Type 5 = RemoteIP
			);
		}




		update_option( self::GUIDS_OPT, $guids, false );
		$all_ok = ! in_array( false, array_column( $results, 'success' ), true );
		return [ 'success' => $all_ok, 'results' => $results ];
	}

	public function remove_all(): array {
		$results = [];
		$live    = $this->api->get_edge_rules();
		if ( ! is_wp_error( $live ) ) {
			foreach ( $live as $rule ) {
				$guid = $rule['Guid'] ?? '';
				$desc = $rule['Description'] ?? '';
				if ( ! $guid || ! str_starts_with( $desc, '[WP Bunny]' ) ) {
					continue;
				}
				$r = $this->api->delete_edge_rule( $guid );
				$results[ $guid ] = [ 'label' => $desc, 'success' => ! is_wp_error( $r ), 'message' => is_wp_error( $r ) ? $r->get_error_message() : 'Deleted' ];
			}
		}
		foreach ( get_option( self::GUIDS_OPT, [] ) as $key => $guid ) {
			if ( isset( $results[ $guid ] ) ) {
				continue;
			}
			$r = $this->api->delete_edge_rule( $guid );
			$results[ $guid ] = [ 'label' => $key, 'success' => ! is_wp_error( $r ), 'message' => is_wp_error( $r ) ? $r->get_error_message() : 'Deleted' ];
		}
		delete_option( self::GUIDS_OPT );
		$all_ok = empty( $results ) || ! in_array( false, array_column( $results, 'success' ), true );
		return [ 'success' => $all_ok, 'results' => array_values( $results ) ];
	}

	public function get_deployed_guids(): array {
		return get_option( self::GUIDS_OPT, [] );
	}

	public function get_woo_paths(): array {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return [];
		}
		$page_ids = array_filter( [
			(int) wc_get_page_id( 'cart' ),
			(int) wc_get_page_id( 'checkout' ),
			(int) wc_get_page_id( 'myaccount' ),
			(int) wc_get_page_id( 'shop' ),
		] );
		$paths = [];
		foreach ( $page_ids as $id ) {
			foreach ( $this->resolve_paths( $id ) as $p ) {
				$paths[] = $p;
			}
		}
		return array_values( array_unique( $paths ) );
	}

	public function get_surecart_paths(): array {
		if ( ! class_exists( 'SureCart' ) ) {
			return [];
		}
		$paths     = [];
		$page_keys = [ 'checkout', 'dashboard', 'order_confirmation', 'shop', 'cart', 'account' ];
		// Fetch all wp_options in one query rather than one per key
		$all_opts  = wp_load_alloptions();
		foreach ( $page_keys as $key ) {
			$id = (int) ( $all_opts[ "surecart_page_for_{$key}" ] ?? $all_opts[ "surecart_page_id_{$key}" ] ?? 0 );
			if ( $id > 0 ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $paths[] = $p; }
			}
		}
		if ( method_exists( 'SureCart', 'pages' ) ) {
			try {
				$sc_pages = SureCart::pages();
				if ( is_object( $sc_pages ) && method_exists( $sc_pages, 'all' ) ) {
					foreach ( (array) $sc_pages->all() as $page ) {
						$id = is_object( $page ) && isset( $page->id ) ? (int) $page->id : 0;
						if ( $id > 0 ) {
							foreach ( $this->resolve_paths( $id ) as $p ) { $paths[] = $p; }
						}
					}
				}
			} catch ( \Exception $e ) {
				// SureCart API unavailable
			}
		}
		return array_values( array_unique( array_filter( $paths ) ) );
	}

	public function get_fluentcart_paths(): array {
		if ( ! defined( 'FLUENTCART_VERSION' ) ) {
			return [];
		}
		// Page IDs stored in 'fluent_cart_store_settings' option under these keys:
		$settings  = get_option( 'fluent_cart_store_settings', [] );
		$page_keys = [ 'checkout_page_id', 'cart_page_id', 'receipt_page_id', 'shop_page_id', 'customer_profile_page_id', 'custom_payment_page_id' ];
		$paths     = [];
		foreach ( $page_keys as $key ) {
			$id = (int) ( $settings[ $key ] ?? 0 );
			if ( $id > 0 ) {
				foreach ( $this->resolve_paths( $id ) as $p ) { $paths[] = $p; }
			}
		}
		return array_values( array_unique( array_filter( $paths ) ) );
	}

	public function get_custom_bypass_paths(): array {
		$opts  = get_option( 'wpbc_settings', [] );
		$raw   = (string) ( $opts['custom_bypass_paths'] ?? '' );
		$lines = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
		$paths = [];
		foreach ( $lines as $line ) {
			if ( str_starts_with( $line, 'http' ) ) {
				$line = wp_parse_url( $line, PHP_URL_PATH ) ?? $line;
			}
			$line = '/' . ltrim( $line, '/' );
			if ( ! str_ends_with( $line, '*' ) ) {
				$line = rtrim( $line, '/' ) . '/*';
			}
			foreach ( $this->both_hosts( [ $line ] ) as $p ) { $paths[] = $p; }
		}
		return array_values( array_unique( array_filter( $paths ) ) );
	}

	private function resolve_paths( int $page_id ): array {
		$paths = [];
		$url   = get_permalink( $page_id );
		if ( $url ) {
			$paths[] = $this->to_wildcard( $url );
		}
		if ( function_exists( 'icl_get_languages' ) ) {
			foreach ( icl_get_languages( 'skip_missing=0' ) as $lang ) {
				$tid = (int) apply_filters( 'wpml_object_id', $page_id, 'page', false, $lang['language_code'] );
				if ( $tid && $tid !== $page_id ) {
					$turl = get_permalink( $tid );
					if ( $turl ) {
						$paths[] = $this->to_wildcard( $turl );
					}
				}
			}
		}
		if ( function_exists( 'pll_get_post_translations' ) ) {
			foreach ( pll_get_post_translations( $page_id ) as $tid ) {
				if ( (int) $tid !== $page_id ) {
					$turl = get_permalink( $tid );
					if ( $turl ) {
						$paths[] = $this->to_wildcard( $turl );
					}
				}
			}
		}
		// TranslatePress: URL-prefix based — prepend each language slug to the base path.
		// Settings stored in trp_settings: translation-languages, url-slugs, default-language,
		// add-subdirectory-to-default-language.
		if ( defined( 'TRP_PLUGIN_VERSION' ) || class_exists( 'TRP_Translate_Press' ) ) {
			$trp = get_option( 'trp_settings', [] );
			$languages       = (array) ( $trp['translation-languages']         ?? [] );
			$url_slugs        = (array) ( $trp['url-slugs']                    ?? [] );
			$default_lang     = $trp['default-language']                        ?? '';
			$default_subdir   = ( $trp['add-subdirectory-to-default-language'] ?? 'no' ) === 'yes';
			$base_path        = wp_parse_url( $url ?? get_home_url(), PHP_URL_PATH ) ?? '/';
			$base_path        = '/' . ltrim( $base_path, '/' );
			foreach ( $languages as $lang_code ) {
				// Skip default language if it has no subdirectory
				if ( $lang_code === $default_lang && ! $default_subdir ) {
					continue; // already covered by the base path above
				}
				$slug = $url_slugs[ $lang_code ] ?? $lang_code;
				if ( empty( $slug ) ) {
					continue;
				}
				$translated_path = '/' . trim( $slug, '/' ) . '/' . ltrim( $base_path, '/' );
				$paths[] = $this->to_wildcard( rtrim( get_home_url(), '/' ) . $translated_path );
			}
		}
		return array_values( array_unique( array_filter( $paths ) ) );
	}

	private function to_wildcard( string $url ): string {
		$path = wp_parse_url( $url, PHP_URL_PATH ) ?? '/';
		return rtrim( $path, '/' ) . '/*';
	}

	private function both_hosts( array $paths ): array {
		$out = [];
		foreach ( $paths as $p ) {
			$out[] = 'https://' . $this->host     . $p;
			$out[] = 'https://' . $this->host_www . $p;
		}
		return array_values( array_unique( $out ) );
	}

	private function is_rule_enabled( string $key ): bool {
		$enabled = $this->enabled_rules_cache;
		if ( ! is_array( $enabled ) ) {
			return true; // null = all enabled (default)
		}
		return in_array( $key, $enabled, true );
	}

	private function upsert_batches( string $base, string $label, string $cache_time, array $patterns, array $guids, array &$results, int $order_index = 10, ?int $browser_cache = null, ?int $action_type_override = null, int $trigger_type = 0 ): array {
		$chunks = array_chunk( $patterns, self::MAX_PATTERNS );
		$total  = count( $chunks );
		foreach ( $chunks as $i => $chunk ) {
			$key    = $i === 0 ? $base : $base . '_' . $i;
			$desc   = $total === 1 ? $label : sprintf( '%s (%d/%d)', $label, $i + 1, $total );
			$action = $action_type_override ?? 3;
			$param1 = $action === 11 ? '' : $cache_time;
			$rule   = [
				'OrderIndex'          => $order_index,
				'ActionType'          => $action,
				'ActionParameter1'    => $param1,
				'TriggerMatchingType' => 0,
				'Description'         => $desc,
				'Enabled'             => true,
				'Triggers'            => [ [ 'Type' => $trigger_type, 'PatternMatches' => array_values( $chunk ), 'PatternMatchingType' => 0 ] ],
			];
			if ( $browser_cache !== null && $action === 3 ) {
				$rule['ExtraActions'] = [ [ 'ActionType' => 16, 'ActionParameter1' => (string) $browser_cache, 'ActionParameter2' => '', 'ActionParameter3' => '' ] ];
			}
			// ActionType 27 = Disable Shield; requires ExtraAction 23 (Disable Optimizer) per Bunny API
			if ( $action === 27 ) {
				$rule['ExtraActions'] = [ [ 'ActionType' => 23, 'ActionParameter1' => '', 'ActionParameter2' => '', 'ActionParameter3' => '' ] ];
			}
			$guids = $this->upsert( $key, $rule, $guids, $results );
		}
		for ( $i = $total; isset( $guids[ $base . '_' . $i ] ); $i++ ) {
			$stale = $base . '_' . $i;
			$this->api->delete_edge_rule( $guids[ $stale ] );
			unset( $guids[ $stale ] );
		}
		return $guids;
	}

	private function upsert( string $key, array $rule, array $guids, array &$results ): array {
		if ( ! $this->is_rule_enabled( $key ) ) {
			return $guids;
		}
		$response = $this->api->upsert_edge_rule( $rule );
		if ( is_wp_error( $response ) ) {
			$results[ $key ] = [ 'label' => $rule['Description'], 'success' => false, 'message' => $response->get_error_message() ];
			return $guids;
		}
		$guid            = $response['Guid'] ?? null;
		$results[ $key ] = [ 'label' => $rule['Description'], 'success' => true, 'message' => 'Created' ];
		if ( $guid ) {
			$guids[ $key ] = $guid;
		}
		return $guids;
	}
}
