<?php
declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

class WPBC_Perma_Cache {

	public const REGIONS = [
		'de'  => 'storage.bunnycdn.com',
		'ny'  => 'ny.storage.bunnycdn.com',
		'la'  => 'la.storage.bunnycdn.com',
		'sg'  => 'sg.storage.bunnycdn.com',
		'syd' => 'syd.storage.bunnycdn.com',
		'se'  => 'se.storage.bunnycdn.com',
		'br'  => 'br.storage.bunnycdn.com',
		'jh'  => 'jh.storage.bunnycdn.com',
	];

	private string $zone_name;
	private string $zone_password;
	private string $region;

	public function __construct( string $zone_name, string $zone_password, string $region = 'de' ) {
		$this->zone_name     = $zone_name;
		$this->zone_password = $zone_password;
		$this->region        = $region;
	}

	private function host(): string {
		return self::REGIONS[ $this->region ] ?? self::REGIONS['de'];
	}

	private function base_url(): string {
		return 'https://' . $this->host() . '/' . $this->zone_name . '/';
	}

	private function request( string $method, string $url ): array|WP_Error {
		$response = wp_remote_request( $url, [
			'method'  => $method,
			'timeout' => 15,
			'headers' => [
				'AccessKey' => $this->zone_password,
				'Accept'    => 'application/json',
			],
		] );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'storage_error', "Storage API HTTP {$code}: {$body}" );
		}
		return json_decode( $body, true ) ?? [];
	}

	public function list_perma_cache_dirs(): array|WP_Error {
		$url    = $this->base_url() . '__bcdn_perma_cache__/';
		$result = $this->request( 'GET', $url );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_array( $result ) ) {
			return [];
		}
		$dirs = array_filter( $result, fn( $item ) => ! empty( $item['IsDirectory'] ) );
		usort( $dirs, fn( $a, $b ) => strcmp( $a['DateCreated'] ?? '', $b['DateCreated'] ?? '' ) );
		return array_values( $dirs );
	}

	public function delete_dir( string $object_name ): bool|WP_Error {
		$url    = $this->base_url() . '__bcdn_perma_cache__/' . ltrim( $object_name, '/' ) . '/';
		$result = $this->request( 'DELETE', $url );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return true;
	}

	public function cleanup( int $keep = 1 ): array {
		$results = [ 'deleted' => [], 'kept' => [], 'errors' => [] ];
		$dirs    = $this->list_perma_cache_dirs();

		if ( is_wp_error( $dirs ) ) {
			$results['errors'][] = $dirs->get_error_message();
			return $results;
		}
		if ( empty( $dirs ) ) {
			return $results;
		}

		$keep      = max( 1, $keep );
		$total     = count( $dirs );
		$to_keep   = array_slice( $dirs, -$keep );
		$to_delete = array_slice( $dirs, 0, max( 0, $total - $keep ) );

		foreach ( $to_keep as $dir ) {
			$results['kept'][] = $dir['ObjectName'] ?? '';
		}
		foreach ( $to_delete as $dir ) {
			$name   = $dir['ObjectName'] ?? '';
			$delete = $this->delete_dir( $name );
			if ( is_wp_error( $delete ) ) {
				$results['errors'][] = "Failed to delete {$name}: " . $delete->get_error_message();
			} else {
				$results['deleted'][] = $name;
			}
		}

		return $results;
	}

	public function test_connection(): array|WP_Error {
		$dirs = $this->list_perma_cache_dirs();
		if ( is_wp_error( $dirs ) ) {
			return $dirs;
		}
		return [
			'folders_found' => count( $dirs ),
			'folders'       => array_map( fn( $d ) => $d['ObjectName'] ?? '', $dirs ),
		];
	}

	public static function is_configured(): bool {
		// Constants can supply credentials even if DB settings are empty.
		$zone_name = defined( 'WPBC_PERMA_ZONE_NAME' )
			? (string) WPBC_PERMA_ZONE_NAME
			: (string) ( get_option( 'wpbc_settings', [] )['perma_cache_zone_name'] ?? '' );
		$zone_pass = defined( 'WPBC_PERMA_ZONE_PASSWORD' )
			? (string) WPBC_PERMA_ZONE_PASSWORD
			: (string) ( get_option( 'wpbc_settings', [] )['perma_cache_zone_password'] ?? '' );
		$opts = get_option( 'wpbc_settings', [] );
		return ! empty( $opts['perma_cache_enabled'] )
			&& $zone_name !== ''
			&& $zone_pass !== '';
	}

	public static function from_settings(): ?self {
		if ( ! self::is_configured() ) {
			return null;
		}
		$opts      = get_option( 'wpbc_settings', [] );
		$zone_name = defined( 'WPBC_PERMA_ZONE_NAME' )
			? (string) WPBC_PERMA_ZONE_NAME
			: (string) ( $opts['perma_cache_zone_name'] ?? '' );
		$zone_pass = defined( 'WPBC_PERMA_ZONE_PASSWORD' )
			? (string) WPBC_PERMA_ZONE_PASSWORD
			: (string) ( $opts['perma_cache_zone_password'] ?? '' );
		$region    = defined( 'WPBC_PERMA_REGION' )
			? (string) WPBC_PERMA_REGION
			: (string) ( $opts['perma_cache_region'] ?? 'de' );
		return new self( $zone_name, $zone_pass, $region );
	}

	/** True when zone name is locked via WPBC_PERMA_ZONE_NAME. */
	public static function zone_name_is_constant(): bool {
		return defined( 'WPBC_PERMA_ZONE_NAME' );
	}

	/** True when zone password is locked via WPBC_PERMA_ZONE_PASSWORD. */
	public static function zone_password_is_constant(): bool {
		return defined( 'WPBC_PERMA_ZONE_PASSWORD' );
	}

	/** True when region is locked via WPBC_PERMA_REGION. */
	public static function region_is_constant(): bool {
		return defined( 'WPBC_PERMA_REGION' );
	}

	public static function maybe_cleanup(): void {
		$instance = self::from_settings();
		if ( ! $instance ) {
			return;
		}
		$opts    = get_option( 'wpbc_settings', [] );
		$keep    = max( 1, (int) ( $opts['perma_cache_keep'] ?? 1 ) );
		$results = $instance->cleanup( $keep );

		$log = get_option( 'wpbc_purge_log', [] );
		$msg = sprintf(
			'Perma-Cache cleanup: deleted %d folder(s), kept %d. %s',
			count( $results['deleted'] ),
			count( $results['kept'] ),
			empty( $results['errors'] ) ? '' : 'Errors: ' . implode( '; ', $results['errors'] )
		);
		array_unshift( $log, [
			'time'    => current_time( 'mysql' ),
			'context' => 'perma-cache-cleanup',
			'success' => empty( $results['errors'] ),
			'message' => trim( $msg ),
		] );
		update_option( 'wpbc_purge_log', array_slice( $log, 0, 20 ), false );
	}
}
