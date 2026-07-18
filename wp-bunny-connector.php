<?php
/**
 * Plugin Name:       Nahnu Cache Connector for Bunny.net
 * Plugin URI:        https://www.wpbunnyconnector.com/
 * Description:       Connects WordPress cache plugins to Bunny.net CDN. Automatic purging, 75 edge rules, cache warming, Perma-Cache cleanup, and live CDN stats, all in one place.
 * Version:           1.0.0.2
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            ja1me4
 * Author URI:        https://www.nahnuplugins.com/
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nahnu-cache-connector-bunny-net
 * Domain Path:       /languages
 * Tested up to:      7.0
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'WPBC_VERSION', '1.0.0.2' );
define( 'WPBC_FILE',    __FILE__ );
define( 'WPBC_DIR',     plugin_dir_path( __FILE__ ) );
define( 'WPBC_URL',     plugin_dir_url( __FILE__ ) );

require_once WPBC_DIR . 'includes/class-wpbc-api.php';
require_once WPBC_DIR . 'includes/class-wpbc-stats.php';
require_once WPBC_DIR . 'includes/class-wpbc-purge.php';
require_once WPBC_DIR . 'includes/class-wpbc-warmer.php';
require_once WPBC_DIR . 'includes/class-wpbc-edge-rules.php';
require_once WPBC_DIR . 'includes/class-wpbc-perma-cache.php';
require_once WPBC_DIR . 'includes/class-wpbc-integrations.php';
require_once WPBC_DIR . 'includes/class-wpbc-hooks.php';
require_once WPBC_DIR . 'includes/class-wpbc-admin.php';

/**
 * Activation: write sensible defaults on first install.
 * Skipped if settings already exist (e.g. re-activation after deactivation).
 */
register_activation_hook( __FILE__, static function (): void {
	if ( get_option( 'wpbc_settings' ) !== false ) {
		return; // Already configured, don't overwrite.
	}
	add_option( 'wpbc_settings', [
		'api_key'               => '',
		'pull_zone_id'          => '',
		'pull_zone_name'        => '',
		'dns_zone_id'           => '',
		'trigger_post_save'     => true,
		'trigger_plugin_update' => true,
		'enable_admin_bar'      => true,
		'enable_logging'        => false,
		'enable_warmer'         => true,
		'warmer_batch_size'     => 5,
		'warmer_batch_delay'    => 30,
		'sitemap_url'           => '',
		'post_types'            => [ 'post', 'page' ],
		'force_cache_mode'      => 'respect',
		'custom_bypass_paths'   => '',
		'enabled_rules'         => null,
		'perma_cache_enabled'   => false,
		'perma_cache_zone_name' => '',
		'perma_cache_zone_password' => '',
		'perma_cache_region'    => 'de',
		'perma_cache_keep'      => 1,
	], '', false );
	add_option( 'wpbc_edge_ttl', 604800, '', false );
} );

WPBC_Warmer::register_hooks();

/**
 * Cache plugin purge hooks, registered at file scope before plugins_loaded
 * so they are guaranteed to be in the registry regardless of load order.
 * The integrations class fires them via the wpbc_purge_all action.
 */
add_action( 'wpbc_purge_all', function (): void {
	static $purge = null;
	if ( $purge === null ) {
		$purge = new WPBC_Purge();
	}
	$purge->purge_all();
}, 20 );

add_action( 'plugins_loaded', static function (): void {
	load_plugin_textdomain( 'nahnu-cache-connector-bunny-net', false, dirname( plugin_basename( WPBC_FILE ) ) . '/languages' );
	new WPBC_Integrations();
	new WPBC_Hooks();
	if ( is_admin() ) {
		new WPBC_Admin();
	}
} );
