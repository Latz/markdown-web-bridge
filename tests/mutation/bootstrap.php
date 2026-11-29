<?php
/**
 * PHPUnit-Bootstrap: lädt die WordPress-Testbibliothek (wp-phpunit) und das Plugin.
 */

// Puffer, damit die Ausgabe der WP-Testbibliothek header() später nicht blockiert (CLI sendet sonst sofort).
ob_start();
define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );
$wpmd_lib = __DIR__ . '/vendor/wp-phpunit/wp-phpunit';

// Tabellen nur beim ersten Lauf je Präfix installieren (spart ~10 s pro Prozess, wichtig für Infection).
require_once WP_TESTS_CONFIG_FILE_PATH;
$wpmd_db = new mysqli( DB_HOST, DB_USER, DB_PASSWORD, DB_NAME );
$wpmd_ok = $wpmd_db->query( "SHOW TABLES LIKE '{$table_prefix}options'" )->num_rows > 0;
$wpmd_db->close();
if ( $wpmd_ok ) {
	putenv( 'WP_TESTS_SKIP_INSTALL=1' );
}

require_once $wpmd_lib . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/markdown-web-bridge.php';
	}
);

require $wpmd_lib . '/includes/bootstrap.php';
ob_clean();
