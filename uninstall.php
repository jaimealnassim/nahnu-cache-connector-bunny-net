<?php
/**
 * WP Bunny Cache Connector, Uninstall
 *
 * Runs when the plugin is deleted via Plugins > Delete.
 * Removes all options, transients, and scheduled events created by the plugin.
 * Does NOT remove any Bunny.net edge rules, those must be removed manually
 * from the Bunny dashboard or via the Edge Rules tab before deleting the plugin.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// ── Options ───────────────────────────────────────────────────────────────────
$options = [
	'wpbc_settings',              // All plugin settings (API key, zone IDs, etc.)
	'wpbc_purge_log',             // Last 20 purge events
	'wpbc_last_purge',            // Timestamp of last Bunny CDN purge
	'wpbc_cache_plugin_last_purge', // Timestamp of last cache plugin purge
	'wpbc_edge_rule_guids',       // Bunny edge rule GUIDs (deploy state)
	'wpbc_edge_ttl',              // Cache TTL used in edge rules
	'wpbc_warm_queue',            // Cache warmer URL queue
	'wpbc_force_cache',           // Legacy option, removed in favour of wpbc_settings
];
foreach ( $options as $opt ) {
	delete_option( $opt );
}

// ── Transients ─────────────────────────────────────────────────────────────────
// Stats are cached per day-range (1, 7, 30 days) and health check is 1-minute cache
$transient_keys = [
	'wpbc_stats_1',
	'wpbc_stats_7',
	'wpbc_stats_30',
	'wpbc_health',
];
foreach ( $transient_keys as $key ) {
	delete_transient( $key );
}

// ── Scheduled events ──────────────────────────────────────────────────────────
// wpbc_warm_batch is scheduled as a single event (may fire multiple times in a chain)
// wp_clear_scheduled_hook removes all future occurrences
wp_clear_scheduled_hook( 'wpbc_warm_batch' );
