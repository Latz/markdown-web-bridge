<?php
/**
 * Removes all wpmd_* transients and the cache version option when the plugin is deleted (on every site of a multisite network).
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes the plugin's data of the current site: the cache version option and all wpmd_* transients.
 */
$wpmd_cleanup_site = static function () {
	global $wpdb;
	delete_option( 'wpmd_version' );
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_wpmd_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_wpmd_' ) . '%'
		)
	);
};

if ( is_multisite() ) {
	// Transients live in each site's own options table: visit every site ('number' => 0 = no limit).
	$wpmd_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $wpmd_site_ids as $wpmd_site_id ) {
		switch_to_blog( $wpmd_site_id );
		$wpmd_cleanup_site();
		restore_current_blog();
	}
} else {
	$wpmd_cleanup_site();
}
