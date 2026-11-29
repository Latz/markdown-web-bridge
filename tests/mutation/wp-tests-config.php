<?php
/**
 * Konfiguration der WordPress-Testbibliothek (wp-phpunit).
 * Eigene Tabellen-Präfix wpmdt_ in einer Test-Datenbank; WP-Kern wird aus WP_CORE_DIR gelesen.
 */

define( 'ABSPATH', rtrim( getenv( 'WP_CORE_DIR' ) ?: '/home/latz/www/wp-stable', '/' ) . '/' );
define( 'WP_DEBUG', true );
define( 'DB_NAME', getenv( 'WPMD_TEST_DB_NAME' ) ?: 'hx29_wptests' );
define( 'DB_USER', getenv( 'WPMD_TEST_DB_USER' ) ?: 'wordpress' );
define( 'DB_PASSWORD', getenv( 'WPMD_TEST_DB_PASSWORD' ) ?: 'wordpress' );
define( 'DB_HOST', getenv( 'WPMD_TEST_DB_HOST' ) ?: 'localhost' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
// Infection startet mehrere Prozesse parallel (TEST_TOKEN = Thread-Nummer): jeder bekommt eigene Tabellen.
$table_prefix = 'wpmdt' . getenv( 'TEST_TOKEN' ) . '_';
