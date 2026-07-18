<?php
declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * WPBC_Integrations
 *
 * Hooks into every supported cache plugin and fires the wpbc_purge_all action
 * when that plugin clears its cache. The main plugin file listens to wpbc_purge_all
 * and calls WPBC_Purge::purge_all() in response.
 *
 * Adding a new cache plugin: add a method named register_{slug}() and call it
 * from register_all().
 */
class WPBC_Integrations {

	/** Lazy singleton so we don't construct WPBC_API on every hook firing. */
	private static ?WPBC_API $api_instance = null;

	private static function api(): WPBC_API {
		if ( self::$api_instance === null ) {
			self::$api_instance = new WPBC_API();
		}
		return self::$api_instance;
	}

	public function __construct() {
		$this->register_all();
	}

	private function register_all(): void {
		$this->register_spc();
		$this->register_wprocket();
		$this->register_w3tc();
		$this->register_litespeed();
		$this->register_wpfc();
		$this->register_wpsc();
		$this->register_flyingpress();
		$this->register_swift();
		$this->register_hummingbird();
		$this->register_cache_enabler();
		$this->register_breeze();
		$this->register_wpo();
		$this->register_speedycache();
		$this->register_zizicache();
		$this->register_runcache();
		$this->register_swis();
		$this->register_berqwp();
	}

	// ── Super Page Cache (WP Cloudflare Page Cache) ───────────────────────────

	private function register_spc(): void {
		// swcfpc_purge_all , SPC purged everything → full Bunny purge.
		// swcfpc_purge_urls, SPC purged specific URLs → purge those URLs on Bunny.
		// Previously both fired a full purge; now per-URL purge is handled correctly.
		add_action( 'swcfpc_purge_all',  [ $this, 'on_purge_all_spc'  ], 20, 0 );
		add_action( 'swcfpc_purge_urls', [ $this, 'on_purge_urls_spc' ], 20, 1 );
	}

	public function on_purge_all_spc(): void {
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		do_action( 'wpbc_purge_all' );
	}

	/**
	 * SPC fires swcfpc_purge_urls with an array of full URLs it just cleared.
	 * We purge each one from Bunny individually rather than wiping the whole zone.
	 *
	 * @param array<int,string> $urls
	 */
	public function on_purge_urls_spc( array $urls ): void {
		if ( empty( $urls ) ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		if ( ! self::api()->is_configured() ) {
			return;
		}
		foreach ( $urls as $url ) {
			$url = esc_url_raw( $url );
			if ( $url !== '' ) {
				self::api()->purge_url( $url );
			}
		}
	}

	// ── WP Rocket ─────────────────────────────────────────────────────────────

	private function register_wprocket(): void {
		// Full cache clear, fires after entire cache dir is wiped
		add_action( 'after_rocket_clean_domain',    [ $this, 'on_purge_all_generic'     ], 20, 0 );
		add_action( 'after_rocket_clean_cache_dir', [ $this, 'on_purge_all_generic'     ], 20, 0 );
		// Per-post, fires after WP Rocket clears a post's cache files
		// arg1=$post (WP_Post), arg2=$purge_urls (array of full URLs cleared), arg3=$lang
		add_action( 'after_rocket_clean_post',      [ $this, 'on_wprocket_clean_post'   ], 20, 2 );
	}

	/**
	 * WP Rocket per-post cache clean.
	 * $purge_urls is the full array of URLs WP Rocket just cleared (post + related pages).
	 * We purge each one from Bunny as a targeted per-URL purge.
	 *
	 * @param \WP_Post $post
	 * @param string[] $purge_urls
	 */
	public function on_wprocket_clean_post( $post, array $purge_urls ): void {
		if ( empty( $purge_urls ) ) {
			return;
		}

		if ( ! self::api()->is_configured() ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		foreach ( $purge_urls as $url ) {
			$url = esc_url_raw( (string) $url );
			if ( $url !== '' ) {
				self::api()->purge_url( $url );
			}
		}
	}

	// ── W3 Total Cache ────────────────────────────────────────────────────────

	private function register_w3tc(): void {
		// Full cache flush, purge everything on Bunny
		add_action( 'w3tc_flush_all',  [ $this, 'on_purge_all_generic' ], 20, 1 );
		// Single post flush, get the post URL and do a targeted Bunny purge
		add_action( 'w3tc_flush_post', [ $this, 'on_w3tc_flush_post'   ], 20, 1 );
		// Single URL flush, purge that URL directly on Bunny
		add_action( 'w3tc_flush_url',  [ $this, 'on_w3tc_flush_url'    ], 20, 1 );
	}

	public function on_w3tc_flush_post( int $post_id ): void {
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			// Can't get URL, fall back to full purge
			do_action( 'wpbc_purge_all' );
			return;
		}
		if ( ! self::api()->is_configured() ) {
			return;
		}
		self::api()->purge_url( $url );
	}

	public function on_w3tc_flush_url( string $url ): void {
		$url = esc_url_raw( $url );
		if ( $url === '' ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		if ( ! self::api()->is_configured() ) {
			return;
		}
		self::api()->purge_url( $url );
	}

	// ── LiteSpeed Cache ───────────────────────────────────────────────────────

	private function register_litespeed(): void {
		// Full purge, fires when LS purges everything
		add_action( 'litespeed_purge_all',  [ $this, 'on_purge_all_generic'   ], 20, 0 );
		// Per-post purge, $pid is the post ID
		add_action( 'litespeed_purge_post', [ $this, 'on_litespeed_purge_post'], 20, 1 );
		// Per-URL purge, $url is the full URL string
		add_action( 'litespeed_purge_url',  [ $this, 'on_litespeed_purge_url' ], 20, 1 );
	}

	public function on_litespeed_purge_post( $pid ): void {
		$pid = (int) $pid;
		if ( $pid <= 0 ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		$url = get_permalink( $pid );
		if ( ! $url ) {
			do_action( 'wpbc_purge_all' );
			return;
		}
		if ( ! self::api()->is_configured() ) {
			return;
		}
		self::api()->purge_url( $url );
	}

	public function on_litespeed_purge_url( $url ): void {
		$url = esc_url_raw( (string) $url );
		if ( $url === '' ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		if ( ! self::api()->is_configured() ) {
			return;
		}
		self::api()->purge_url( $url );
	}

	// ── WP Fastest Cache ──────────────────────────────────────────────────────

	private function register_wpfc(): void {
		// Full purge, wpfc_clear_all_cache($minified bool), ignore arg
		add_action( 'wpfc_clear_all_cache',       [ $this, 'on_purge_all_generic'  ], 20, 0 );
		// Per-post purge, wpfc_clear_post_cache_by_id($comment_id=false, $post_id)
		// arg 1 = comment_id (always false when called for a post), arg 2 = post_id
		add_action( 'wpfc_clear_post_cache_by_id',[ $this, 'on_wpfc_purge_post'    ], 20, 2 );
	}

	public function on_wpfc_purge_post( $comment_id, $post_id ): void {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			do_action( 'wpbc_purge_all' );
			return;
		}
		if ( ! self::api()->is_configured() ) {
			return;
		}
		self::api()->purge_url( $url );
	}

	// ── FlyingPress ───────────────────────────────────────────────────────────

	private function register_flyingpress(): void {
		// Full wipe, purge_everything deletes all cached files and CSS/JS assets
		add_action( 'flying_press_purge_everything:after', [ $this, 'on_purge_all_generic'         ], 20, 0 );
		// Pages wipe, purge_pages deletes all HTML cached pages only
		add_action( 'flying_press_purge_pages:after',      [ $this, 'on_purge_all_generic'         ], 20, 0 );
		// Targeted URL purge, purge_urls passes the array of full URLs it cleared
		add_action( 'flying_press_purge_urls:after',       [ $this, 'on_flyingpress_purge_urls'    ], 20, 1 );
	}

	/**
	 * FlyingPress passes an array of full URLs it just purged from its cache.
	 * Purge each one from Bunny as a targeted per-URL purge.
	 *
	 * @param array<int,string> $urls
	 */
	public function on_flyingpress_purge_urls( array $urls ): void {
		if ( empty( $urls ) ) {
			return;
		}

		if ( ! self::api()->is_configured() ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		foreach ( $urls as $url ) {
			$url = esc_url_raw( (string) $url );
			if ( $url !== '' ) {
				self::api()->purge_url( $url );
			}
		}
	}

	// ── WP Super Cache ────────────────────────────────────────────────────────

	private function register_wpsc(): void {
		// wp_cache_cleared fires after any full cache clear (no args)
		add_action( 'wp_cache_cleared', [ $this, 'on_purge_all_generic' ], 20, 0 );
		// gc_cache fires per-URL: arg1 = 'prune'|'rebuild', arg2 = relative path e.g. '/my-post/'
		add_action( 'gc_cache',         [ $this, 'on_wpsc_gc_cache'     ], 20, 2 );
	}

	/**
	 * WP Super Cache gc_cache hook.
	 * Only acts on 'prune' (deletion), skips 'rebuild' and non-path values like 'homepage'.
	 *
	 * @param string $action   'prune' or 'rebuild'
	 * @param string $rel_path Relative path e.g. '/my-post/', built via str_replace(home, '', permalink)
	 */
	public function on_wpsc_gc_cache( string $action, string $rel_path ): void {
		if ( $action !== 'prune' || ! str_starts_with( $rel_path, '/' ) ) {
			return;
		}

		if ( ! self::api()->is_configured() ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		self::api()->purge_url( home_url( $rel_path ) );
	}

	// ── Swift Performance ─────────────────────────────────────────────────────

	private function register_swift(): void {
		// Full cache clear
		add_action( 'swift_performance_after_clear_all_cache',       [ $this, 'on_purge_all_generic'        ], 20, 0 );
		// Per-post clear, fires with $post_id after all related URLs are cleared
		add_action( 'swift_performance_after_clear_post_cache',      [ $this, 'on_swift_clear_post'         ], 20, 1 );
		// Per-permalink clear, fires with the full URL
		add_action( 'swift_performance_after_clear_permalink_cache', [ $this, 'on_swift_clear_permalink'    ], 20, 1 );
	}

	public function on_swift_clear_post( $post_id ): void {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );

		if ( self::api()->is_configured() ) {
			self::api()->purge_url( $url );
		}
	}

	public function on_swift_clear_permalink( $permalink ): void {
		$url = esc_url_raw( (string) $permalink );
		if ( $url === '' ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );

		if ( self::api()->is_configured() ) {
			self::api()->purge_url( $url );
		}
	}

	// ── Hummingbird (WPMU Dev) ────────────────────────────────────────────────

	private function register_hummingbird(): void {
		// wphb_clear_page_cache($post_id=false):
		//   no arg = full clear, with post_id = per-post clear
		// Register with 1 accepted arg to receive the optional post_id
		add_action( 'wphb_clear_page_cache', [ $this, 'on_hummingbird_clear' ], 20, 1 );
		// wphb_cache_directory_cleared fires after the full cache dir is wiped (no args)
		add_action( 'wphb_cache_directory_cleared', [ $this, 'on_purge_all_generic' ], 20, 0 );
	}

	/**
	 * Hummingbird wphb_clear_page_cache hook.
	 * When $post_id is falsy → full purge. When set → per-post URL purge.
	 *
	 * @param int|false $post_id
	 */
	public function on_hummingbird_clear( $post_id = false ): void {
		if ( ! $post_id ) {
			$this->on_purge_all_generic();
			return;
		}
		$post_id = (int) $post_id;
		$url     = get_permalink( $post_id );
		if ( ! $url ) {
			$this->on_purge_all_generic();
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );

		if ( self::api()->is_configured() ) {
			self::api()->purge_url( $url );
		}
	}

	// ── Cache Enabler (KeyCDN) ────────────────────────────────────────────────

	// ── Cache Enabler (KeyCDN) ────────────────────────────────────────────────

	private function register_cache_enabler(): void {
		// Full cache wiped (no args)
		add_action( 'cache_enabler_complete_cache_cleared', [ $this, 'on_purge_all_generic'        ], 20, 0 );
		// Site cache cleared, arg1 = full home URL, arg2 = blog_id (treat as full purge)
		add_action( 'cache_enabler_site_cache_cleared',     [ $this, 'on_purge_all_generic'        ], 20, 0 );
		// Single page cleared, arg1 = full URL of cleared page
		add_action( 'cache_enabler_page_cache_cleared',     [ $this, 'on_cache_enabler_page_cleared'], 20, 1 );
	}

	/**
	 * Cache Enabler fires this with the full URL of the page just cleared.
	 *
	 * @param string $url Full URL of the cleared page.
	 */
	public function on_cache_enabler_page_cleared( string $url ): void {
		$url = esc_url_raw( $url );
		if ( $url === '' ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );

		if ( self::api()->is_configured() ) {
			self::api()->purge_url( $url );
		}
	}

	// ── Breeze (Cloudways) ────────────────────────────────────────────────────

	// ── Breeze (Cloudways) ────────────────────────────────────────────────────

	private function register_breeze(): void {
		// breeze_clear_all_cache fires for every full cache clear, no args
		add_action( 'breeze_clear_all_cache', [ $this, 'on_purge_all_generic'  ], 20, 0 );
		// purge_post_cache($post_id), Breeze's public API for per-post purges
		add_action( 'purge_post_cache',       [ $this, 'on_breeze_purge_post'  ], 20, 1 );
	}

	/**
	 * Breeze per-post purge hook.
	 * Fires via do_action('purge_post_cache', $post_id).
	 *
	 * @param int $post_id
	 */
	public function on_breeze_purge_post( $post_id ): void {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );

		if ( self::api()->is_configured() ) {
			self::api()->purge_url( $url );
		}
	}

	// ── SpeedyCache ───────────────────────────────────────────────────────────
	// SpeedyCache has no public post-purge hooks. We mirror the same WordPress
	// hooks it uses, running at a later priority so SpeedyCache clears first.

	private function register_speedycache(): void {
		// Full purge triggers, mirror SpeedyCache's own WP hook bindings at priority 25
		add_action( 'after_switch_theme',             [ $this, 'on_purge_all_generic'        ], 25    );
		add_action( 'wp_update_nav_menu',             [ $this, 'on_purge_all_generic'        ], 25    );
		// Per-post trigger, same transition_post_status SpeedyCache uses (it's at 10, we're at 25)
		add_action( 'transition_post_status',         [ $this, 'on_speedycache_post_status'  ], 25, 3 );
	}

	/**
	 * Mirrors SpeedyCache's transition_post_status handler.
	 * Only fires on publish transitions (same logic as SpeedyCache::Delete::on_status_change).
	 *
	 * @param string  $new_status
	 * @param string  $old_status
	 * @param WP_Post $post
	 */
	public function on_speedycache_post_status( string $new_status, string $old_status, $post ): void {
		// Only act when a post becomes or stops being published
		if ( $new_status === $old_status && $new_status !== 'publish' ) {
			return;
		}
		if ( $old_status !== 'publish' && $new_status !== 'publish' ) {
			return;
		}
		if ( ! defined( 'SPEEDYCACHE_VERSION' ) ) {
			return;
		}

		if ( ! self::api()->is_configured() ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		if ( $new_status === 'publish' ) {
			$url = get_permalink( $post->ID );
			if ( $url ) {
				self::api()->purge_url( $url );
				return;
			}
		}
		// Unpublish or no URL, full purge
		do_action( 'wpbc_purge_all' );
	}

	// ── WP-Optimize ───────────────────────────────────────────────────────────

	private function register_wpo(): void {
		// wpo_cache_flush fires after a full cache flush (no args)
		add_action( 'wpo_cache_flush',              [ $this, 'on_purge_all_generic'  ], 20, 0 );
		// wpo_single_post_cache_deleted fires after a single post's cache is deleted
		add_action( 'wpo_single_post_cache_deleted',[ $this, 'on_wpo_post_deleted'   ], 20, 1 );
		// wpo_delete_cache_by_url fires with the full URL and a $recursive bool
		add_action( 'wpo_delete_cache_by_url',      [ $this, 'on_wpo_url_deleted'    ], 20, 1 );
	}

	/**
	 * WP-Optimize per-post cache deleted.
	 * @param int $post_id
	 */
	public function on_wpo_post_deleted( $post_id ): void {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );

		if ( self::api()->is_configured() ) {
			self::api()->purge_url( $url );
		}
	}

	/**
	 * WP-Optimize per-URL cache deleted, passes the full URL.
	 * @param string $url
	 */
	public function on_wpo_url_deleted( $url ): void {
		$url = esc_url_raw( (string) $url );
		if ( $url === '' ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );

		if ( self::api()->is_configured() ) {
			self::api()->purge_url( $url );
		}
	}

	// ── BerqWP ────────────────────────────────────────────────────────────────────

	private function register_berqwp(): void {
		// Full purge: fires after BerqWP deletes all cache files.
		add_action( 'berqwp_flush_all_cache', [ $this, 'on_purge_all_generic'   ], 20, 0 );
		// Full purge: fires after BerqWP purges its CDN layer (third-party CDN integrations).
		add_action( 'berqwp_purge_cdn',       [ $this, 'on_purge_all_generic'   ], 20, 0 );
		// Per-URL purge: fires after BerqWP flushes a single page from its cache.
		// Argument is a URL path slug (e.g. /my-page/) — prepend home_url() to build the full URL.
		add_action( 'berqwp_flush_page_cache', [ $this, 'on_berqwp_flush_page'  ], 20, 1 );
	}

	/**
	 * BerqWP per-page purge.
	 * Fires via do_action('berqwp_flush_page_cache', $slug).
	 *
	 * @param string $slug URL path slug just flushed from the BerqWP cache (e.g. /my-page/).
	 */
	public function on_berqwp_flush_page( $slug ): void {
		if ( ! self::api()->is_configured() ) {
			return;
		}
		$url = esc_url_raw( trailingslashit( home_url() ) . ltrim( (string) $slug, '/' ) );
		if ( $url === '' ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		self::api()->purge_url( $url );
	}

	// ── SWIS Performance (EWWW Image Optimizer) ─────────────────────────────────

	private function register_swis(): void {
		// Full purge: fires after SWIS clears its entire disk cache or home site cache.
		add_action( 'swis_complete_cache_cleared', [ $this, 'on_purge_all_generic' ], 20, 0 );
		add_action( 'swis_site_cache_cleared',     [ $this, 'on_purge_all_generic' ], 20, 0 );
		// Per-URL purge: fires after SWIS clears a single page from its disk cache.
		// Arguments: $url (string), $post_id (int).
		add_action( 'swis_cache_by_url_cleared',   [ $this, 'on_swis_purge_url'    ], 20, 2 );
	}

	/**
	 * SWIS Performance per-URL purge.
	 * Fires via do_action('swis_cache_by_url_cleared', $url, $post_id).
	 *
	 * @param string $url     The full URL just cleared from the SWIS disk cache.
	 * @param int    $post_id The post ID for the cleared URL (0 if unknown).
	 */
	public function on_swis_purge_url( $url, $post_id ): void {
		$url = esc_url_raw( (string) $url );
		if ( $url === '' || ! self::api()->is_configured() ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		self::api()->purge_url( $url );
	}

	// ── ZiziCache ─────────────────────────────────────────────────────────────

	private function register_zizicache(): void {
		// Full purge: fires after ZiziCache clears all HTML pages or the entire cache directory.
		// zizi_cache_purge_everything:after clears HTML + CSS/JS/fonts.
		// zizi_cache_purge_pages:after clears HTML only.
		// Both are equivalent from a CDN perspective — full Bunny purge either way.
		add_action( 'zizi_cache_purge_everything:after', [ $this, 'on_purge_all_generic'       ], 20, 0 );
		add_action( 'zizi_cache_purge_pages:after',      [ $this, 'on_purge_all_generic'       ], 20, 0 );
		// Per-URL purge: fires after ZiziCache invalidates one or more specific URLs.
		// Argument is the array of URLs that were just cleared from the local file cache.
		add_action( 'zizi_cache_purge_urls:after',       [ $this, 'on_zizicache_purge_urls'   ], 20, 1 );
	}

	/**
	 * ZiziCache per-URL purge.
	 * Fires via do_action('zizi_cache_purge_urls:after', $urls).
	 *
	 * @param array $urls Array of full URLs just removed from the ZiziCache file cache.
	 */
	public function on_zizicache_purge_urls( $urls ): void {
		if ( empty( $urls ) || ! is_array( $urls ) ) {
			return;
		}
		if ( ! self::api()->is_configured() ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		foreach ( $urls as $url ) {
			$url = esc_url_raw( (string) $url );
			if ( $url !== '' ) {
				self::api()->purge_url( $url );
			}
		}
	}

	// ── RunCache ──────────────────────────────────────────────────────────────

	private function register_runcache(): void {
		// Full purge: fires after RunCache clears the entire site cache (purge_all).
		add_action( 'runcache_after_purge_all',     [ $this, 'on_purge_all_generic'        ], 20, 0 );
		// Per-URL purge: fires after RunCache clears a single URL (purge_by_url).
		// Argument is the full URL just removed from the local file cache.
		add_action( 'runcache_after_purge_url',     [ $this, 'on_runcache_purge_url'       ], 20, 1 );
		// Per-post purge: fires after RunCache clears a post's URL (purge_post).
		// $post_id (int), $urls (array of URLs purged).
		add_action( 'runcache_after_purge_post',    [ $this, 'on_runcache_purge_post'      ], 20, 2 );
	}

	/**
	 * RunCache per-URL purge.
	 * Fires via do_action('runcache_after_purge_url', $url).
	 *
	 * @param string $url The full URL just removed from the RunCache file cache.
	 */
	public function on_runcache_purge_url( $url ): void {
		$url = esc_url_raw( (string) $url );
		if ( $url === '' || ! self::api()->is_configured() ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		self::api()->purge_url( $url );
	}

	/**
	 * RunCache per-post purge.
	 * Fires via do_action('runcache_after_purge_post', $post_id, $urls).
	 *
	 * @param int   $post_id The post ID whose cache was cleared.
	 * @param array $urls    Array of URLs cleared (typically just the permalink).
	 */
	public function on_runcache_purge_post( $post_id, $urls ): void {
		if ( ! self::api()->is_configured() ) {
			return;
		}
		$urls = is_array( $urls ) ? $urls : [];
		if ( empty( $urls ) ) {
			$url = get_permalink( (int) $post_id );
			if ( $url ) { $urls[] = $url; }
		}
		if ( empty( $urls ) ) {
			return;
		}
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		foreach ( $urls as $url ) {
			$url = esc_url_raw( (string) $url );
			if ( $url !== '' ) {
				self::api()->purge_url( $url );
			}
		}
	}

	// ── Shared callback ───────────────────────────────────────────────────────

	public function on_purge_all_generic(): void {
		update_option( 'wpbc_cache_plugin_last_purge', current_time( 'mysql' ), false );
		do_action( 'wpbc_purge_all' );
	}

	// ── Detection helpers (used by admin) ─────────────────────────────────────

	/**
	 * Returns which cache plugins are currently active on this site.
	 * Returns an array of slugs.
	 */
	public static function detect_active(): array {
		$active = [];

		if ( defined( 'SWCFPC_VERSION' ) || function_exists( 'swcfpc_cache_controller' ) ) {
			$active[] = 'spc';
		}
		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			$active[] = 'wprocket';
		}
		if ( defined( 'W3TC_VERSION' ) || class_exists( 'W3_Plugin' ) ) {
			$active[] = 'w3tc';
		}
		if ( defined( 'LSCWP_V' ) || class_exists( 'LiteSpeed_Cache' ) ) {
			$active[] = 'litespeed';
		}
		if ( defined( 'WPFC_WP_CONTENT_BASENAME' ) || class_exists( 'WpFastestCacheAdmin' ) ) {
			$active[] = 'wpfc';
		}
		if ( defined( 'FLYING_PRESS_VERSION' ) ) {
			$active[] = 'flyingpress';
		}
		if ( defined( 'WPSC_VERSION_ID' ) || function_exists( 'wp_cache_clean_cache' ) ) {
			$active[] = 'wpsc';
		}
		if ( defined( 'SWIFT_PERFORMANCE_VERSION' ) || class_exists( 'Swift_Performance' ) ) {
			$active[] = 'swift';
		}
		if ( class_exists( 'Hummingbird\\WP_Hummingbird' ) || defined( 'WPHB_VERSION' ) ) {
			$active[] = 'hummingbird';
		}
		if ( defined( 'CE_VERSION' ) || class_exists( 'Cache_Enabler' ) ) {
			$active[] = 'cache_enabler';
		}
		if ( class_exists( 'Breeze_Admin' ) || defined( 'BREEZE_VERSION' ) ) {
			$active[] = 'breeze';
		}
		if ( defined( 'WPO_VERSION' ) || class_exists( 'WP_Optimize' ) ) {
			$active[] = 'wpo';
		}
		if ( defined( 'SPEEDYCACHE_VERSION' ) ) {
			$active[] = 'speedycache';
		}
		if ( defined( 'ZIZI_CACHE_VERSION' ) || class_exists( 'ZiziCache\\Core\\BootstrapLoader' ) ) {
			$active[] = 'zizicache';
		}
		if ( defined( 'RUNCACHE_VERSION' ) ) {
			$active[] = 'runcache';
		}
		if ( defined( 'SWIS_PLUGIN_FILE' ) ) {
			$active[] = 'swis';
		}
		if ( defined( 'BERQWP_VERSION' ) ) {
			$active[] = 'berqwp';
		}

		return $active;	}

	/**
	 * Returns the full catalogue of supported cache plugins with meta.
	 */
	public static function catalogue(): array {
		return [
			'spc'          => [
				'name'     => 'Super Page Cache',
				'type'     => 'WP Cloudflare Page Cache',
				'hooks'    => "swcfpc_purge_all\nswcfpc_purge_urls (per-URL)",
			],
			'wprocket'     => [
				'name'     => 'WP Rocket',
				'type'     => 'Cache plugin',
				'hooks'    => "after_rocket_clean_domain\nafter_rocket_clean_cache_dir\nafter_rocket_clean_post (per-post URL array)",
			],
			'w3tc'         => [
				'name'     => 'W3 Total Cache',
				'type'     => 'Cache plugin',
				'hooks'    => "w3tc_flush_all\nw3tc_flush_post (per-post)\nw3tc_flush_url (per-URL)",
			],
			'litespeed'    => [
				'name'     => 'LiteSpeed Cache',
				'type'     => 'Cache plugin',
				'hooks'    => "litespeed_purge_all\nlitespeed_purge_post (per-post)\nlitespeed_purge_url (per-URL)",
			],
			'wpfc'         => [
				'name'     => 'WP Fastest Cache',
				'type'     => 'Cache plugin',
				'hooks'    => "wpfc_clear_all_cache\nwpfc_clear_post_cache_by_id (per-post)",
			],
			'wpsc'         => [
				'name'     => 'WP Super Cache',
				'type'     => 'Automattic',
				'hooks'    => "wp_cache_cleared\ngc_cache prune (per-URL)",
			],
			'flyingpress'  => [
				'name'     => 'FlyingPress',
				'type'     => 'Cache plugin',
				'hooks'    => "flying_press_purge_everything:after\nflying_press_purge_pages:after\nflying_press_purge_urls:after (per-URL array)",
			],
			'swift'        => [
				'name'     => 'Swift Performance',
				'type'     => 'Cache plugin',
				'hooks'    => "swift_performance_after_clear_all_cache\nswift_performance_after_clear_post_cache (per-post)\nswift_performance_after_clear_permalink_cache (per-URL)",
			],
			'hummingbird'  => [
				'name'     => 'Hummingbird',
				'type'     => 'WPMU Dev',
				'hooks'    => "wphb_clear_page_cache (full or per-post)\nwphb_cache_directory_cleared",
			],
			'cache_enabler'=> [
				'name'     => 'Cache Enabler',
				'type'     => 'KeyCDN',
				'hooks'    => "cache_enabler_complete_cache_cleared\ncache_enabler_site_cache_cleared\ncache_enabler_page_cache_cleared (per-URL)",
			],
			'breeze'       => [
				'name'     => 'Breeze',
				'type'     => 'Cloudways',
				'hooks'    => "breeze_clear_all_cache\npurge_post_cache (per-post)",
			],
			'wpo'          => [
				'name'     => 'WP-Optimize',
				'type'     => 'Cache plugin',
				'hooks'    => "wpo_cache_flush\nwpo_single_post_cache_deleted (per-post)\nwpo_delete_cache_by_url (per-URL)",
			],
			'speedycache'  => [
				'name'     => 'SpeedyCache',
				'type'     => 'Cache plugin',
				'hooks'    => "transition_post_status (per-post)\nafter_switch_theme · wp_update_nav_menu (full)",
			],
			'zizicache'    => [
				'name'     => 'ZiziCache',
				'type'     => 'Cache plugin',
				'hooks'    => "zizi_cache_purge_everything:after (full)\nzizi_cache_purge_pages:after (full)\nzizi_cache_purge_urls:after (per-URL array)",
			],
			'runcache'     => [
				'name'     => 'RunCache',
				'type'     => 'RunCloud',
				'hooks'    => "runcache_after_purge_all (full)\nruncache_after_purge_url (per-URL)\nruncache_after_purge_post (per-post + URLs)",
				'beta'     => true,
			],
			'swis'         => [
				'name'     => 'SWIS Performance',
				'type'     => 'EWWW Image Optimizer',
				'hooks'    => "swis_complete_cache_cleared (full)\nswis_site_cache_cleared (full)\nswis_cache_by_url_cleared (per-URL + post ID)",
			],
			'berqwp'       => [
				'name'     => 'BerqWP',
				'type'     => 'BerqWP',
				'hooks'    => "berqwp_flush_all_cache (full)\nberqwp_purge_cdn (full)\nberqwp_flush_page_cache (per-URL slug)",
			],
		];
	}

	/**
	 * SEO plugins catalogue, for cache warmer sitemap detection display.
	 */
	public static function seo_catalogue(): array {
		return [
			'yoast'     => [ 'name' => 'Yoast SEO',          'type' => 'Free + Premium',    'sitemap' => '/sitemap_index.xml',   'const' => 'WPSEO_VERSION' ],
			'rankmath'  => [ 'name' => 'Rank Math',           'type' => 'Free + Pro',         'sitemap' => '/sitemap_index.xml',   'class' => 'RankMath' ],
			'aioseo'    => [ 'name' => 'All in One SEO',      'type' => 'AIOSEO',             'sitemap' => '/sitemap.xml',         'const' => 'AIOSEO_VERSION' ],
			'seopress'  => [ 'name' => 'SEOPress',            'type' => 'Free + Pro',         'sitemap' => '/seopress-sitemap.xml','const' => 'SEOPRESS_VERSION' ],
			'slimseo'   => [ 'name' => 'SlimSEO',             'type' => 'SEO plugin',         'sitemap' => '/sitemap.xml',         'class' => 'SlimSEO\\Plugin',            'const2' => 'SLIM_SEO_VER' ],
			'tsf'       => [ 'name' => 'The SEO Framework',   'type' => 'SEO plugin',         'sitemap' => '/sitemap.xml',         'class' => 'The_SEO_Framework\\Load' ],
			'squirrly'  => [ 'name' => 'Squirrly SEO',        'type' => 'SEO plugin',         'sitemap' => '/sitemap.xml',         'const' => 'SQ_VERSION' ],
			'wpcore'    => [ 'name' => 'WordPress Core',      'type' => 'Built-in (WP 5.5+)', 'sitemap' => '/wp-sitemap.xml',      'func'  => 'wp_sitemaps_get_server' ],
		];
	}

	/**
	 * Detect active SEO plugins from the catalogue.
	 */
	public static function detect_active_seo(): array {
		$active = [];
		foreach ( self::seo_catalogue() as $slug => $meta ) {
			$detected = false;
			if ( ! empty( $meta['const'] ) && defined( $meta['const'] ) ) {
				$detected = true;
			}
			if ( ! $detected && ! empty( $meta['const2'] ) && defined( $meta['const2'] ) ) {
				$detected = true;
			}
			if ( ! $detected && ! empty( $meta['class'] ) && class_exists( $meta['class'] ) ) {
				$detected = true;
			}
			if ( ! $detected && ! empty( $meta['func'] ) && function_exists( $meta['func'] ) ) {
				$detected = true;
			}
			if ( $detected ) {
				$active[] = $slug;
			}
		}
		return $active;
	}

	public static function detect_active_ecommerce(): array {
		$active = [];
		if ( class_exists( 'WooCommerce' ) )                                   { $active[] = 'woocommerce'; }
		if ( class_exists( 'SureCart' ) )                                       { $active[] = 'surecart'; }
		if ( defined( 'FLUENTCART_VERSION' ) )                                  { $active[] = 'fluentcart'; }
		if ( class_exists( 'Easy_Digital_Downloads' ) || defined( 'EDD_VERSION' ) ) { $active[] = 'edd'; }
		if ( defined( 'GIVE_VERSION' ) || class_exists( 'Give' ) )             { $active[] = 'givewp'; }
		if ( defined( 'WPUF_VERSION' ) )                                        { $active[] = 'wpuf'; }
		return $active;
	}

	public static function ecommerce_catalogue(): array {
		return [
			'woocommerce' => [
				'name'    => 'WooCommerce',
				'type'    => 'Automattic',
				'detail'  => 'Cart, checkout, my-account, shop pages + woocommerce_cart_hash/session cookies. wc-ajax bypass + order-received/order-pay pages.',
			],
			'surecart'    => [
				'name'    => 'SureCart',
				'type'    => 'SureCart',
				'detail'  => 'Checkout, dashboard, order confirmation pages + sc_session/sc_cart/sc_customer cookies.',
			],
			'fluentcart'  => [
				'name'    => 'FluentCart',
				'type'    => 'WPManageNinja',
				'detail'  => 'Checkout, cart, receipt, shop, account pages + fct_cart_hash cookie.',
			],
			'edd'         => [
				'name'    => 'Easy Digital Downloads',
				'type'    => 'Sandhills Development',
				'detail'  => 'Checkout, success, failure, purchase history pages + edd_items_in_cart/edd_user_address cookies.',
			],
			'givewp'      => [
				'name'    => 'GiveWP',
				'type'    => 'GiveWP',
				'detail'  => 'Success, failure, donation history, donor dashboard pages + wp-give_session_* cookies.',
			],
			'wpuf'        => [
				'name'    => 'WP User Frontend',
				'type'    => 'weDevs',
				'detail'  => 'Login, registration, account, subscription, payment pages + wpuf_guest_upload cookie.',
			],
		];
	}

	/**
	 * Returns which LMS plugins are currently active on this site.
	 */
	public static function detect_active_lms(): array {
		$active = [];
		if ( defined( 'MS_LMS_VERSION' ) )                                      { $active[] = 'masterstudy'; }
		if ( defined( 'MASTERIYO_VERSION' ) )                                    { $active[] = 'masteriyo'; }
		if ( defined( 'LEARNDASH_VERSION' ) )                                    { $active[] = 'learndash'; }
		if ( defined( 'SENSEI_LMS_VERSION' ) )                                   { $active[] = 'sensei'; }
		if ( defined( 'ACADEMY_VERSION' ) )                                      { $active[] = 'academy'; }
		if ( defined( 'FLUENT_COMMUNITY_PLUGIN_VERSION' ) )                      { $active[] = 'fluentcommunity'; }
		if ( defined( 'LLMS_PLUGIN_FILE' ) )                                     { $active[] = 'lifterlms'; }
		if ( defined( 'TUTOR_VERSION' ) )                                        { $active[] = 'tutorlms'; }
		if ( defined( 'WPUF_VERSION' ) )                                         { $active[] = 'wpuf'; }
		if ( defined( 'FLUENT_AFFILIATE_VERSION' ) )                             { $active[] = 'fluentaffiliate'; }
		if ( defined( 'SUREDASHBOARD_VER' ) )                                    { $active[] = 'suredash'; }
		return $active;
	}

	/**
	 * Returns the LMS plugin catalogue.
	 */
	public static function lms_catalogue(): array {
		return [
			'masterstudy'    => [
				'name'   => 'MasterStudy LMS',
				'type'   => 'StylemixThemes',
				'detail' => 'Student account, checkout, wishlist, instructor/membership pages (slots 51-52) + stm_lms_notauth_cart / stm_lms_course_buy cookies.',
			],
			'masteriyo'      => [
				'name'   => 'Masteriyo LMS',
				'type'   => 'ThemeGrill / Masteriyo',
				'detail' => 'Account, checkout, learn, instructor registration, course list pages (slots 53-54) + wp_masteriyo_session_* cookie.',
			],
			'learndash'      => [
				'name'   => 'LearnDash LMS',
				'type'   => 'StellarWP',
				'detail' => 'Registration and profile shortcode pages (slot 55). Course/lesson/quiz CPTs are public and cached normally.',
			],
			'sensei'         => [
				'name'   => 'Sensei LMS',
				'type'   => 'Automattic',
				'detail' => 'My courses (student dashboard) and course archive shortcode pages (slot 56). Course/lesson CPTs are cached normally. No session cookies.',
			],
			'academy'        => [
				'name'   => 'Academy LMS',
				'type'   => 'WPDeveloper',
				'detail' => 'Dashboard, course archive, instructor/student registration, login, lessons, password reset pages (slot 57). No session cookies.',
			],
			'fluentcommunity' => [
				'name'   => 'FluentCommunity',
				'type'   => 'WPManageNinja',
				'detail' => 'Entire /{portal_slug}/* bypassed (slot 58). SPA that calls nocache_headers() on every request. No separate session cookies.',
			],
			'lifterlms'      => [
				'name'   => 'LifterLMS',
				'type'   => 'LifterLMS',
				'detail' => 'Checkout, student dashboard, course catalog, memberships catalog (slot 59). LifterLMS sends nocache headers itself; CDN bypass adds a second layer.',
			],
			'tutorlms'       => [
				'name'   => 'Tutor LMS',
				'type'   => 'Themeum',
				'detail' => 'Student dashboard, instructor/student registration, table of contents pages (slot 60). Course/lesson/quiz CPTs are cached normally.',
			],
			'wpuf'           => [
				'name'   => 'WP User Frontend',
				'type'   => 'weDevs',
				'detail' => 'Login, registration, account, subscription, payment pages (slots 49-50) + wpuf_guest_upload cookie.',
			],
			'fluentaffiliate' => [
				'name'   => 'FluentAffiliate',
				'type'   => 'WPManageNinja',
				'detail' => 'Affiliate portal page [fluent_affiliate_portal] (slot 72). f_aff cookie is referral-tracking only — no CDN bypass needed for it.',
			],
			'suredash'       => [
				'name'   => 'SureDash',
				'type'   => 'SureTriggers',
				'detail' => 'Entire /{portal_slug}/* CPT slug + login/register pages (slot 73). Portal CPT is publicly queryable but renders member-specific content.',
			],
		];
	}

	public static function membership_catalogue(): array {
		return [
			'ultimate-member' => [
				'name'   => 'Ultimate Member',
				'type'   => 'Ultimate Member',
				'detail' => 'User, login, register, members, account, password-reset pages',
			],
			'simple-membership' => [
				'name'   => 'Simple Membership',
				'type'   => 'smp7, wp.insider',
				'detail' => 'Login, registration, join, profile pages + custom auth cookies',
			],
			'paid-member-subscriptions' => [
				'name'   => 'Paid Member Subscriptions',
				'type'   => 'Cozmoslabs',
				'detail' => 'Login, register, account, success, lost password pages',
			],
			'user-registration' => [
				'name'   => 'User Registration & Membership',
				'type'   => 'WPEverest',
				'detail' => 'Login, myaccount, registration, lost password, thank you pages + session cookie',
			],
			'members' => [
				'name'   => 'Members',
				'type'   => 'MemberPress',
				'detail' => 'Role and capability manager — no custom pages (covered by rule 4)',
			],
			'wp-members' => [
				'name'   => 'WP-Members',
				'type'   => 'Chad Butler',
				'detail' => 'Login, register, user profile pages',
			],
			'wcfmvm' => [
				'name'   => 'WCFM Multivendor Membership',
				'type'   => 'WC Lovers',
				'detail' => 'Vendor membership and registration pages',
			],
			'restrict-content' => [
				'name'   => 'Restrict Content (Kadence)',
				'type'   => 'Restrict Content / Kadence',
				'detail' => 'Registration, account, login redirect pages',
			],
			'profilepress' => [
				'name'   => 'ProfilePress',
				'type'   => 'ProfilePress Gut',
				'detail' => 'Checkout, success, failure, profile, terms pages + ppwp_wp_session cookie',
			],
			'ihc' => [
				'name'   => 'Indeed Ultimate Membership Pro',
				'type'   => 'Indeed',
				'detail' => 'Login, register, lost pass, user account, checkout, thank-you pages + ihc_register and ihc_cheat_off cookies',
			],
			'pmpro' => [
				'name'   => 'Paid Memberships Pro',
				'type'   => 'Stranger Studios',
				'detail' => '9 page IDs (account, billing, cancel, checkout, confirmation, invoice, levels, login, profile). pmpro_visit cookie self-suppressed when WP_CACHE=true — no cookie rule needed.',
			],
			'armember' => [
				'name'   => 'ARMember',
				'type'   => 'Repute Infosystems',
				'detail' => '10 page IDs from arm_global_settings. Uses PHP sessions for auth; arm_autolock_cookie_* only for logged-in users (covered by rule 4).',
			],
			'memberpress' => [
				'name'   => 'MemberPress',
				'type'   => 'Caseproof',
				'detail' => 'Account, login, thank-you, coaching, unauthorized pages + mp3pi141592pw paywall cookie (MemberPress documents CDNs must not cache when set).',
			],
		];
	}

	public static function detect_active_membership(): array {
		$active = [];
		if ( defined( 'UM_VERSION' ) )                    { $active[] = 'ultimate-member'; }
		if ( defined( 'SIMPLE_WP_MEMBERSHIP_VER' ) )      { $active[] = 'simple-membership'; }
		if ( defined( 'PMS_VERSION' ) )                   { $active[] = 'paid-member-subscriptions'; }
		if ( defined( 'UR_VERSION' ) )                    { $active[] = 'user-registration'; }
		if ( class_exists( 'Members_Plugin' ) )           { $active[] = 'members'; }
		if ( defined( 'WPMEM_VERSION' ) )                 { $active[] = 'wp-members'; }
		if ( defined( 'WCFMvm_VERSION' ) )                { $active[] = 'wcfmvm'; }
		if ( defined( 'RCF_VERSION' ) || class_exists( 'RCP_Payments' ) ) { $active[] = 'restrict-content'; }
		if ( defined( 'PPRESS_VERSION_NUMBER' ) )         { $active[] = 'profilepress'; }
		if ( defined( 'IHC_PATH' ) )                      { $active[] = 'ihc'; }
		if ( defined( 'PMPRO_VERSION' ) )                 { $active[] = 'pmpro'; }
		if ( defined( 'MEMBERSHIP_DIR' ) )                { $active[] = 'armember'; }
		if ( defined( 'MEPR_VERSION' ) )                  { $active[] = 'memberpress'; }
		return $active;
	}

	/**
	 * Multilingual plugins, WPML/Polylang aware bypass rules.
	 */
	public static function multilingual_catalogue(): array {
		return [
			'wpml'          => [
				'name'   => 'WPML',
				'type'   => 'OnTheGoSystems',
				'detail' => 'Translated cart/checkout pages auto-included in bypass rules',
			],
			'polylang'      => [
				'name'   => 'Polylang',
				'type'   => 'WP SYNTEX',
				'detail' => 'Translated cart/checkout pages auto-included in bypass rules',
			],
			'translatepress' => [
				'name'   => 'TranslatePress',
				'type'   => 'Cozmoslabs',
				'detail' => 'Language URL slugs auto-included in bypass rules',
			],
		];
	}

	public static function detect_active_multilingual(): array {
		$active = [];
		if ( defined( 'ICL_SITEPRESS_VERSION' ) || function_exists( 'icl_get_languages' ) ) {
			$active[] = 'wpml';
		}
		if ( function_exists( 'pll_get_post_translations' ) || class_exists( 'Polylang' ) ) {
			$active[] = 'polylang';
		}
		if ( defined( 'TRP_PLUGIN_VERSION' ) || class_exists( 'TRP_Translate_Press' ) ) {
			$active[] = 'translatepress';
		}
		return $active;
	}
	/**
	 * Plugins that were analysed and are fully compatible — no bypass rules needed.
	 * Shown in the "Compatible, no integration needed" section of the Integrations tab.
	 */

	public static function forum_event_booking_catalogue(): array {
		return [
			'suremembers' => [
				'name'   => 'SureMembers',
				'type'   => 'SureCraft',
				'detail' => 'Content restriction only — no custom pages or auth cookies (suremembers_timestamp is a 10s anti-loop cookie, not auth)',
			],
			'bbpress' => [
				'name'   => 'bbPress',
				'type'   => 'Automattic',
				'detail' => 'CPT-based forum URLs — covered by rule 4 (logged-in) and rule 10 (POST/AJAX)',
			],
			'the-events-calendar' => [
				'name'   => 'The Events Calendar',
				'type'   => 'StellarWP',
				'detail' => 'Public event CPTs — cacheable, no custom cookies or checkout pages',
			],
			'fluent-booking' => [
				'name'   => 'FluentBooking',
				'type'   => 'WPManageNinja',
				'detail' => 'Slug-based rewrite routing, all booking via wp_ajax_nopriv_fluent_cal_* (rule 10). No auth cookies or page IDs.',
			],
			'events-manager' => [
				'name'   => 'Events Manager',
				'type'   => 'Marcus Sykes',
				'detail' => 'Events, locations, bookings pages (8 page IDs) + em_notices and em_search_events cookies',
			],
			'amelia' => [
				'name'   => 'Amelia Booking',
				'type'   => 'TMS',
				'detail' => 'Customer/employee/manager cabinet pages + ameliaToken and ameliaUserEmail cookies',
			],
			'latepoint' => [
				'name'   => 'LatePoint',
				'type'   => 'LatePoint',
				'detail' => 'Customer cabinet page (latepoint_page_customer-cabinet) + latepoint_customer_logged_in_* and latepoint_cart_* cookies (hash-suffixed)',
			],
			'wp-event-manager' => [
				'name'   => 'WP Event Manager',
				'type'   => 'Hardcore WP',
				'detail' => '7 page IDs (submit/dashboard for events, organizers, venues) + 6 multi-step submission cookies',
			],
		];
	}

	public static function detect_active_forum_event_booking(): array {
		$active = [];
		if ( defined( 'SUREMEMBERS_CORE_FILE' ) )       { $active[] = 'suremembers'; }
		if ( class_exists( 'bbPress' ) )                 { $active[] = 'bbpress'; }
		if ( defined( 'TRIBE_EVENTS_FILE' ) )            { $active[] = 'the-events-calendar'; }
		if ( defined( 'FLUENT_BOOKING_VERSION' ) )       { $active[] = 'fluent-booking'; }
		if ( defined( 'EM_VERSION' ) )                   { $active[] = 'events-manager'; }
		if ( defined( 'AMELIA_PATH' ) )                  { $active[] = 'amelia'; }
		if ( defined( 'LATEPOINT_VERSION' ) )            { $active[] = 'latepoint'; }
		if ( defined( 'EVENT_MANAGER_VERSION' ) )        { $active[] = 'wp-event-manager'; }
		return $active;
	}

	public static function compatible_catalogue(): array {
		return [
			// Security
			'aios'              => [ 'name' => 'All-In-One Security (AIOS)',       'type' => 'All-In-One Security Team', 'detail' => 'Firewall + login rename. All cookies are standard WP core cookies already covered by rule 4.' ],
			'wordfence'         => [ 'name' => 'Wordfence Security',               'type' => 'Defiant',                  'detail' => 'wfCBLBypass is admin-issued per-visitor; wfls-remembered-* is a 2FA login cookie. Both are logged-in user flows covered by rule 4.' ],
			'jetpack'           => [ 'name' => 'Jetpack',                          'type' => 'Automattic',               'detail' => 'stnojs cookie is admin-only. WordAds consent cookies are client-side only, no server-rendered variation.' ],
			'itsec'             => [ 'name' => 'Solid Security / iThemes Security','type' => 'StellarWP',               'detail' => 'itsec-hb-* cookie is for login-page rename, an admin-only path. No frontend pages or cache-affecting cookies.' ],
			'cleantalk'         => [ 'name' => 'Security by CleanTalk',            'type' => 'CleanTalk',                'detail' => 'spbc_firewall_pass_key and ct_sfw_pass_key are firewall IP tokens. Page HTML is identical for all anonymous visitors.' ],
			// Consent / Cookie banners
			'complianz'         => [ 'name' => 'Complianz GDPR',                   'type' => 'Really Simple Plugins',   'detail' => 'Consent cookies are set entirely by JS in the browser. Server-side cmplz_has_consent() only runs inside theme code, not to vary cached HTML.' ],
			'cookieyes'         => [ 'name' => 'CookieYes / Cookie Law Info',      'type' => 'WebToffee',               'detail' => 'cookielawinfo-checkbox-* is a legacy fallback set only when the cookie is absent. Current codebase has no setcookie() calls. No server-rendered variation.' ],
			// Membership (no-rule verdict)
			'suremembers'       => [ 'name' => 'SureMembers',                      'type' => 'SureCraft',               'detail' => 'Access restriction only — redirects to configured URLs. suremembers_timestamp is a 10s anti-loop cookie, not an auth signal.' ],
			'wishlistmember'    => [ 'name' => 'WishList Member',                  'type' => 'Membership Works',        'detail' => 'Uses wordpress_logged_in_* for sessions (rule 4). All own cookies (wlm_autogen_pass, otlchk, wpmu, wlm_user_sequential) are short-lived functional tokens.' ],
			'members-plugin'    => [ 'name' => 'Members (by MemberPress)',         'type' => 'MemberPress / Caseproof', 'detail' => 'Role-based access control only — no custom pages or auth cookies. Logged-in users covered by rule 4.' ],
			// Forum / community (no-rule verdict)
			'bbpress'           => [ 'name' => 'bbPress',                          'type' => 'Automattic',              'detail' => 'CPT-based forum URLs, all forum interaction goes through the WordPress AJAX handler (rule 10). Anonymous post cookies are standard WP comment_author_* cookies (rule 4).' ],
			'fluent-boards'     => [ 'name' => 'Fluent Boards',                    'type' => 'WPManageNinja',           'detail' => 'Boards are embedded via [fluent_board id=X] shortcode on arbitrary WP pages — no page IDs are stored in options. All data via REST API (rule 9). No CDN conflicts.' ],
			// Event / booking (no-rule verdict)
			'the-events-calendar' => [ 'name' => 'The Events Calendar',            'type' => 'StellarWP',               'detail' => 'Public event CPTs — fully cacheable. No custom cookies or checkout pages.' ],
			'fluent-booking'    => [ 'name' => 'FluentBooking',                    'type' => 'WPManageNinja',           'detail' => 'All booking via wp_ajax_nopriv_fluent_cal_* (rule 10). Slug-based rewrite routing, no page IDs, no auth cookies.' ],
			// Cache / performance (no conflict)
			'autoptimize'       => [ 'name' => 'Autoptimize',                      'type' => 'Frank Goossens',          'detail' => 'Asset minifier/concatenator only. No page cache, no cookies, no CDN component.' ],
			'flywp'             => [ 'name' => 'FlyWP',                            'type' => 'FlyWP',                   'detail' => 'Server management plugin (FastCGI/LiteSpeed purge UI). Server-level cache sits below Bunny CDN — no conflict.' ],
			'redis-cache'       => [ 'name' => 'Redis Object Cache',               'type' => 'Till Krüss',             'detail' => 'Object cache (WP_Object_Cache layer) only. Speeds up DB lookups — completely orthogonal to edge caching.' ],
			'aruba-hispeed'     => [ 'name' => 'Aruba HiSpeed Cache',              'type' => 'Aruba',                   'detail' => 'Apache mod_expires rules via .htaccess. Origin-level cache — coexists with Bunny CDN, no conflict.' ],
			'comet-cache'       => [ 'name' => 'Comet Cache',                      'type' => 'WebSharks',               'detail' => 'Local PHP page cache. Respects wordpress_logged_in_* (rule 4). No CDN component. Covered by cache plugin compatibility.' ],
			'tenweb'            => [ 'name' => '10Web Speed Optimizer',            'type' => '10Web',                   'detail' => 'Local file page cache + asset optimiser. Covered by cache plugin compatibility. No CDN conflict.' ],
			'pantheon-apc'      => [ 'name' => 'Pantheon Advanced Page Cache',     'type' => 'Pantheon',                'detail' => 'Surrogate-Key headers for Pantheon Varnish only. Inert on non-Pantheon hosts. No cookies, no conflict.' ],
			// Cache / performance (additional)
			'w3tc'              => [ 'name' => 'W3 Total Cache',                      'type' => 'BoldGrid',                'detail' => 'Local page/object/fragment cache. Compatible with Bunny CDN. Note: if W3TC Bunny CDN mode is also enabled, see conflict entry below.' ],
			'spinupwp'         => [ 'name' => 'SpinupWP',                            'type' => 'Delicious Brains',        'detail' => 'Server management plugin — purges FastCGI/object cache on the SpinupWP server. No CDN component, no conflict.' ],
			'sg-optimizer'     => [ 'name' => 'SiteGround Speed Optimizer',          'type' => 'SiteGround',              'detail' => 'SiteGround-specific dynamic cache (nginx). Origin-level cache sits below Bunny CDN. No cookies, no CDN conflict.' ],
			'ewww'             => [ 'name' => 'EWWW Image Optimizer',                'type' => 'Exactly WWW',             'detail' => 'Image compression + ExactDN image CDN proxy. ExactDN rewrites image URLs only — does not intercept HTML page caching or conflict with Bunny CDN pull zone.' ],
			// Conflict warning (not compatible — separate flag)
			'nitropack'         => [ 'name' => 'NitroPack',                        'type' => 'NitroPack',               'detail' => 'CONFLICT WARNING: NitroPack runs its own cloud CDN layer. Running both NitroPack and Bunny CDN as proxy simultaneously is not recommended.', 'conflict' => true ],
			'w3tc-bunny'        => [ 'name' => 'W3 Total Cache (Bunny CDN mode)',  'type' => 'BoldGrid',                'detail' => 'CONFLICT WARNING: W3TC has a native Bunny CDN pull-zone integration. If enabled alongside this plugin, both will manage the same pull zone.', 'conflict' => true ],
		];
	}

	public static function detect_active_compatible(): array {
		$active = [];
		if ( defined( 'AIOWPSEC_VERSION' ) || defined( 'AIO_WP_SECURITY_FIREWALL_VERSION' ) ) { $active[] = 'aios'; }
		if ( defined( 'WORDFENCE_VERSION' ) )          { $active[] = 'wordfence'; }
		if ( defined( 'JETPACK__VERSION' ) )           { $active[] = 'jetpack'; }
		if ( defined( 'ITSEC_VERSION' ) || class_exists( 'ITSEC_Core' ) ) { $active[] = 'itsec'; }
		if ( defined( 'SPBC_PLUGIN_VERSION' ) )        { $active[] = 'cleantalk'; }
		if ( defined( 'CMPLZ_VERSION' ) )              { $active[] = 'complianz'; }
		if ( defined( 'CLI_VERSION' ) )                { $active[] = 'cookieyes'; }
		if ( defined( 'SUREMEMBERS_CORE_FILE' ) )      { $active[] = 'suremembers'; }
		if ( defined( 'WLM_PLUGIN_VERSION' ) )         { $active[] = 'wishlistmember'; }
		if ( class_exists( 'Members_Plugin' ) )        { $active[] = 'members-plugin'; }
		if ( class_exists( 'bbPress' ) )               { $active[] = 'bbpress'; }
		if ( defined( 'FLUENT_BOARDS' ) )              { $active[] = 'fluent-boards'; }
		if ( defined( 'TRIBE_EVENTS_FILE' ) )          { $active[] = 'the-events-calendar'; }
		if ( defined( 'FLUENT_BOOKING_VERSION' ) )     { $active[] = 'fluent-booking'; }
		if ( defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ) ) { $active[] = 'autoptimize'; }
		if ( defined( 'FLYWP_VERSION' ) )              { $active[] = 'flywp'; }
		if ( defined( 'WP_REDIS_FILE' ) )              { $active[] = 'redis-cache'; }
		if ( defined( 'AHSC_VERSION' ) || class_exists( 'AHSC_Plugin' ) ) { $active[] = 'aruba-hispeed'; }
		if ( defined( 'COMET_CACHE_VERSION' ) )        { $active[] = 'comet-cache'; }
		if ( defined( 'TENWEB_SO_VERSION' ) )          { $active[] = 'tenweb'; }
		if ( defined( 'PANTHEON_CACHE_VERSION' ) || function_exists( 'pantheon_wp_clear_edge_keys' ) ) { $active[] = 'pantheon-apc'; }
		if ( defined( 'NITROPACK_VERSION' ) )          { $active[] = 'nitropack'; }
		if ( class_exists( 'W3TC\CdnEngine_Mirror_BunnyCdn' ) ) { $active[] = 'w3tc-bunny'; }
		if ( defined( 'W3TC' ) )                                   { $active[] = 'w3tc'; }
		if ( defined( 'SPINUPWP_VERSION' ) || function_exists( 'spinupwp_purge_page_cache' ) ) { $active[] = 'spinupwp'; }
		if ( defined( 'SG_OPTIMIZER_VERSION' ) || class_exists( 'SG_CachePress_Options' ) || class_exists( 'SiteGround_Optimizer\Loader' ) ) { $active[] = 'sg-optimizer'; }
		if ( defined( 'EWWW_IMAGE_OPTIMIZER_VERSION' ) )           { $active[] = 'ewww'; }
		return $active;
	}

}