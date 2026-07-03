<?php
declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

class WPBC_Warmer {

	private const CRON_HOOK = 'wpbc_warm_batch';
	private const QUEUE_OPT = 'wpbc_warm_queue';

	private const DEFAULT_BATCH = 5;
	private const DEFAULT_DELAY = 30;

	public static function register_hooks(): void {
		add_action( self::CRON_HOOK, [ static::class, 'process_batch' ] );
	}

	public static function schedule( int $delay = 60 ): void {
		$opts = get_option( 'wpbc_settings', [] );
		if ( empty( $opts['enable_warmer'] ) ) {
			return;
		}
		$urls = self::collect_urls();
		if ( empty( $urls ) ) {
			return;
		}
		update_option( self::QUEUE_OPT, $urls, false );
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( $next ) {
			wp_unschedule_event( $next, self::CRON_HOOK );
		}
		wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
	}

	public static function process_batch(): void {
		$queue = get_option( self::QUEUE_OPT, [] );
		if ( empty( $queue ) ) {
			return;
		}

		$opts       = get_option( 'wpbc_settings', [] );
		$batch_size = max( 1, min( 50, (int) ( $opts['warmer_batch_size'] ?? self::DEFAULT_BATCH ) ) );
		$delay      = max( 5, min( 300, (int) ( $opts['warmer_batch_delay'] ?? self::DEFAULT_DELAY ) ) );

		$batch = array_splice( $queue, 0, $batch_size );
		update_option( self::QUEUE_OPT, $queue, false );

		foreach ( $batch as $url ) {
			wp_remote_get( $url, [
				'timeout'    => 10,
				'blocking'   => false,
				'user-agent' => 'WP-Bunny-Warmer/1.0',
				'sslverify'  => false,
			] );
		}

		if ( ! empty( $queue ) ) {
			wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
		}
	}

	public static function get_queue_count(): int {
		return count( get_option( self::QUEUE_OPT, [] ) );
	}

	public static function is_warming(): bool {
		return (bool) wp_next_scheduled( self::CRON_HOOK );
	}

	public static function cancel(): void {
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( $next ) {
			wp_unschedule_event( $next, self::CRON_HOOK );
		}
		delete_option( self::QUEUE_OPT );
	}

	/**
	 * Detect the sitemap URL. Checks manual override first, then active SEO plugin,
	 * then falls back to known paths.
	 */
	public static function detect_sitemap_url(): string {
		// Manual override takes priority
		$opts   = get_option( 'wpbc_settings', [] );
		$manual = trim( (string) ( $opts['sitemap_url'] ?? '' ) );
		if ( $manual !== '' ) {
			return $manual;
		}

		// Yoast SEO
		if ( defined( 'WPSEO_VERSION' ) ) {
			return home_url( '/sitemap_index.xml' );
		}
		// Rank Math
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return home_url( '/sitemap_index.xml' );
		}
		// All in One SEO
		if ( class_exists( 'AIOSEO\\Plugin\\AIOSEO' ) || defined( 'AIOSEO_VERSION' ) ) {
			return home_url( '/sitemap.xml' );
		}
		// SEOPress
		if ( defined( 'SEOPRESS_VERSION' ) || class_exists( 'SeoPress_Admin_Init' ) ) {
			return home_url( '/seopress-sitemap.xml' );
		}
		// SlimSEO
		if ( class_exists( 'SlimSEO\\Plugin' ) || defined( 'SLIM_SEO_VER' ) ) {
			return home_url( '/sitemap.xml' );
		}
		// The SEO Framework
		if ( class_exists( 'The_SEO_Framework\\Load' ) || function_exists( 'the_seo_framework' ) ) {
			return home_url( '/sitemap.xml' );
		}
		// Squirrly SEO
		if ( defined( 'SQ_VERSION' ) ) {
			return home_url( '/sitemap.xml' );
		}
		// WordPress core sitemap (5.5+)
		if ( function_exists( 'wp_sitemaps_get_server' ) ) {
			return home_url( '/wp-sitemap.xml' );
		}

		return '';
	}

	public static function collect_urls(): array {
		$urls     = [];
		$detected = self::detect_sitemap_url();

		if ( $detected ) {
			$urls = self::parse_sitemap( $detected );
		}

		// Try known fallback paths if detection came up empty
		if ( empty( $urls ) ) {
			$candidates = [
				home_url( '/sitemap_index.xml' ),
				home_url( '/sitemap.xml' ),
				home_url( '/wp-sitemap.xml' ),
				home_url( '/seopress-sitemap.xml' ),
			];
			if ( $detected ) {
				$candidates = array_diff( $candidates, [ $detected ] );
			}
			foreach ( $candidates as $sm ) {
				$parsed = self::parse_sitemap( $sm );
				if ( ! empty( $parsed ) ) {
					$urls = $parsed;
					break;
				}
			}
		}

		// Ultimate fallback, homepage + 50 recent posts
		if ( empty( $urls ) ) {
			$urls[] = home_url( '/' );
			$posts  = get_posts( [
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'fields'         => 'ids',
			] );
			foreach ( $posts as $id ) {
				$url = get_permalink( $id );
				if ( $url ) {
					$urls[] = $url;
				}
			}
		}

		return array_values( array_unique( array_filter( $urls ) ) );
	}

	private static function parse_sitemap( string $url, bool $is_index = true, int $depth = 0 ): array {
		if ( $depth > 2 ) {
			return [];
		}
		$response = wp_remote_get( $url, [
			'timeout'    => 10,
			'user-agent' => 'WP-Bunny-Warmer/1.0',
			'sslverify'  => false,
		] );
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return [];
		}
		$prev   = libxml_use_internal_errors( true );
		$xml    = simplexml_load_string( wp_remote_retrieve_body( $response ) );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $xml ) {
			return [];
		}
		$urls = [];
		if ( $is_index && isset( $xml->sitemap ) ) {
			foreach ( $xml->sitemap as $child ) {
				$child_url = (string) ( $child->loc ?? '' );
				if ( $child_url ) {
					foreach ( self::parse_sitemap( $child_url, false, $depth + 1 ) as $u ) {
						$urls[] = $u;
					}
					if ( count( $urls ) >= 500 ) {
						break;
					}
				}
			}
		}
		if ( isset( $xml->url ) ) {
			foreach ( $xml->url as $entry ) {
				$loc = (string) ( $entry->loc ?? '' );
				if ( $loc ) {
					$urls[] = $loc;
				}
			}
		}
		return array_slice( $urls, 0, 500 );
	}
}
