<?php
declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

class WPBC_API {

	private const API_BASE  = 'https://api.bunny.net';
	private const ZONE_BASE = 'https://api.bunny.net/pullzone';

	private string $api_key;
	private string $zone_id;
	private bool   $logging;

	public function __construct() {
		$opts          = get_option( 'wpbc_settings', [] );
		// Constants defined in wp-config.php always take priority over DB.
		$this->api_key = defined( 'WPBC_API_KEY' )
			? (string) WPBC_API_KEY
			: (string) ( $opts['api_key'] ?? '' );
		$this->zone_id = defined( 'WPBC_PULL_ZONE_ID' )
			? (string) WPBC_PULL_ZONE_ID
			: (string) ( $opts['pull_zone_id'] ?? '' );
		$this->logging = ! empty( $opts['enable_logging'] );
	}

	public function is_configured(): bool {
		return $this->api_key !== '' && $this->zone_id !== '';
	}

	/** True when an API key is present (regardless of pull zone selection). */
	public function has_api_key(): bool {
		return $this->api_key !== '';
	}

	/** True when API key is locked via WPBC_API_KEY in wp-config.php. */
	public static function api_key_is_constant(): bool {
		return defined( 'WPBC_API_KEY' );
	}

	/** True when Pull Zone ID is locked via WPBC_PULL_ZONE_ID in wp-config.php. */
	public static function pull_zone_is_constant(): bool {
		return defined( 'WPBC_PULL_ZONE_ID' );
	}

	/** True when DNS Zone ID is locked via WPBC_DNS_ZONE_ID in wp-config.php. */
	public static function dns_zone_is_constant(): bool {
		return defined( 'WPBC_DNS_ZONE_ID' );
	}

	/**
	 * Returns the effective DNS zone ID, constant takes priority over DB.
	 * Used by admin render and DNS stats AJAX so they share one source of truth.
	 */
	public static function get_dns_zone_id(): string {
		if ( defined( 'WPBC_DNS_ZONE_ID' ) ) {
			return (string) WPBC_DNS_ZONE_ID;
		}
		$opts = get_option( 'wpbc_settings', [] );
		return (string) ( $opts['dns_zone_id'] ?? '' );
	}

	public function purge_all(): true|WP_Error {
		if ( ! $this->is_configured() ) {
			return new WP_Error( 'not_configured', __( 'API key or Pull Zone ID not set.', 'nahnu-cache-connector-bunny-net' ) );
		}
		$result = $this->request( 'POST', self::ZONE_BASE . '/' . $this->zone_id . '/purgeCache' );
		if ( is_wp_error( $result ) ) {
			$this->log( 'purge_all failed: ' . $result->get_error_message() );
			return $result;
		}
		$this->log( 'Full purge OK.' );
		return true;
	}

	/**
	 * Purge a single URL from cache using the Bunny Core Purge API.
	 * Docs: POST https://api.bunny.net/purge?url=<url>&async=false
	 * The URL can include a wildcard: https://example.com/blog/* purges all blog pages.
	 * This uses the account-level API key (same one used for pull zone management).
	 */
	public function purge_url( string $url ): true|WP_Error {
		if ( $this->api_key === '' ) {
			return new WP_Error( 'not_configured', __( 'API key not set.', 'nahnu-cache-connector-bunny-net' ) );
		}
		if ( $url === '' ) {
			return new WP_Error( 'empty_url', __( 'URL cannot be empty.', 'nahnu-cache-connector-bunny-net' ) );
		}
		// Endpoint: POST /purge?url=<encoded-url>&async=false
		// Note: url is a query parameter, NOT a request body, different from purge_all.
		$endpoint = add_query_arg( [
			'url'   => $url,
			'async' => 'false',
		], self::API_BASE . '/purge' );
		$result = $this->request( 'POST', $endpoint );
		if ( is_wp_error( $result ) ) {
			$this->log( 'purge_url failed: ' . $url . ', ' . $result->get_error_message() );
			return $result;
		}
		$this->log( 'URL purge OK: ' . $url );
		return true;
	}

	public function get_pull_zones(): array|WP_Error {
		if ( $this->api_key === '' ) {
			return new WP_Error( 'no_key', __( 'No API key saved.', 'nahnu-cache-connector-bunny-net' ) );
		}
		$result = $this->request( 'GET', self::API_BASE . '/pullzone?page=1&perPage=100' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $result['Items'] ?? [];
	}

	public function update_pull_zone( array $settings ): true|WP_Error {
		if ( ! $this->is_configured() ) {
			return new WP_Error( 'not_configured', __( 'API key or Pull Zone ID not set.', 'nahnu-cache-connector-bunny-net' ) );
		}
		$result = $this->request( 'POST', self::ZONE_BASE . '/' . $this->zone_id, $settings );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return true;
	}

	public function upsert_edge_rule( array $rule ): array|WP_Error {
		if ( ! $this->is_configured() ) {
			return new WP_Error( 'not_configured', __( 'API key or Pull Zone ID not set.', 'nahnu-cache-connector-bunny-net' ) );
		}
		return $this->request( 'POST', self::ZONE_BASE . '/' . $this->zone_id . '/edgerules/addOrUpdate', $rule );
	}

	public function get_edge_rules(): array|WP_Error {
		if ( ! $this->is_configured() ) {
			return new WP_Error( 'not_configured', __( 'API key or Pull Zone ID not set.', 'nahnu-cache-connector-bunny-net' ) );
		}
		// Edge rules are returned inside the Pull Zone object, no dedicated list endpoint.
		$result = $this->request( 'GET', self::ZONE_BASE . '/' . $this->zone_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$rules = $result['EdgeRules'] ?? [];
		return is_array( $rules ) ? $rules : [];
	}

	public function delete_edge_rule( string $guid ): true|WP_Error {
		if ( ! $this->is_configured() ) {
			return new WP_Error( 'not_configured', __( 'API key or Pull Zone ID not set.', 'nahnu-cache-connector-bunny-net' ) );
		}
		$result = $this->request( 'DELETE', self::ZONE_BASE . '/' . $this->zone_id . '/edgerules/' . $guid );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return true;
	}

	public function get_stats( int $days = 7 ): array|WP_Error {
		if ( ! $this->is_configured() ) {
			return new WP_Error( 'not_configured', __( 'API key or Pull Zone ID not set.', 'nahnu-cache-connector-bunny-net' ) );
		}
		$url = add_query_arg( [
			'pullZone' => $this->zone_id,
			'dateFrom' => gmdate( 'Y-m-d\\TH:i:s\\Z', strtotime( "-{$days} days" ) ),
			'dateTo'   => gmdate( 'Y-m-d\\TH:i:s\\Z' ),
			'hourly'   => 'false',
		], self::API_BASE . '/statistics' );
		return $this->request( 'GET', $url );
	}

	public function get_dns_zones(): array|WP_Error {
		if ( $this->api_key === '' ) {
			return new WP_Error( 'no_key', __( 'No API key set.', 'nahnu-cache-connector-bunny-net' ) );
		}
		$result = $this->request( 'GET', self::API_BASE . '/dnszone?page=1&perPage=100' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $result['Items'] ?? [];
	}

	public function get_dns_stats( string $zone_id, int $days = 7 ): array|WP_Error {
		if ( $this->api_key === '' ) {
			return new WP_Error( 'no_key', __( 'No API key set.', 'nahnu-cache-connector-bunny-net' ) );
		}
		$url = add_query_arg( [
			'dateFrom' => gmdate( 'Y-m-d\\TH:i:s\\Z', strtotime( "-{$days} days" ) ),
			'dateTo'   => gmdate( 'Y-m-d\\TH:i:s\\Z' ),
			'hourly'   => 'false',
		], self::API_BASE . '/dnszone/' . $zone_id . '/statistics' );
		return $this->request( 'GET', $url );
	}

	private function request( string $method, string $url, array $body = [] ): array|WP_Error {
		$args = [
			'method'  => $method,
			'timeout' => 15,
			'headers' => [
				'AccessKey'    => $this->api_key,
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			],
		];
		if ( in_array( $method, [ 'POST', 'PUT' ], true ) && ! empty( $body ) ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'api_error', "Bunny API HTTP {$code}: {$raw}" );
		}
		return ! empty( $raw ) ? ( json_decode( $raw, true ) ?? [] ) : [];
	}

	/**
	 * Log only error messages to the PHP error log.
	 * Only fires when Enable debug logging is on AND WP_DEBUG_LOG is true.
	 * Success messages are intentionally not logged, they generate noise in server error logs.
	 */
	private function log( string $msg ): void {
		if ( $this->logging && str_contains( $msg, 'failed' ) ) {
			if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( '[WP Bunny] ' . $msg );
			}
		}
	}
}
