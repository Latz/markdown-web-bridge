<?php
/**
 * Zeilenabdeckung mit pcov. Aufruf: php -d pcov.enabled=1 tests/coverage.php <testskript> [mindestprozent]
 * Das Testskript wird eingebunden (CLI, ohne WordPress); bei `wp eval-file` die Funktion wpmd_coverage_report() nutzen.
 */

/**
 * Gibt die Abdeckung je Datei und gesamt aus und liefert den Gesamtwert.
 *
 * @param array<string,array<int,int>> $files Ergebnis von \pcov\collect() je Datei (1 = ausgeführt, -1 = nicht).
 * @return float
 */
function wpmd_coverage_report( array $files ) {
	$run_all = 0;
	$all_all = 0;
	foreach ( $files as $file => $lines ) {
		$run     = count( array_filter( $lines, fn( $v ) => 1 === $v ) );
		$all     = count( array_filter( $lines, fn( $v ) => $v > 0 || -1 === $v ) );
		$missed  = array_keys( array_filter( $lines, fn( $v ) => -1 === $v ) );
		$run_all += $run;
		$all_all += $all;
		echo 'Abdeckung ' . basename( $file ) . ': ' . ( $all ? round( 100 * $run / $all, 1 ) : 100 ) . " % ($run/$all Zeilen)" . ( $missed ? ' – offen: ' . implode( ',', $missed ) : '' ) . "\n";
	}
	$pct = $all_all ? round( 100 * $run_all / $all_all, 1 ) : 100.0;
	echo "Abdeckung gesamt: $pct % ($run_all/$all_all Zeilen)\n";
	return $pct;
}

/**
 * Plugin-Dateien, deren Abdeckung gemessen wird.
 *
 * @return string[]
 */
function wpmd_coverage_files() {
	$root = dirname( __DIR__ );
	return array_merge( array( $root . '/markdown-web-bridge.php' ), glob( $root . '/inc/*/*.php' ) );
}

if ( PHP_SAPI === 'cli' && isset( $argv[1] ) && realpath( $argv[0] ) === __FILE__ ) {
	\pcov\start();
	$status = (int) ( include $argv[1] );
	\pcov\stop();
	$pct = wpmd_coverage_report( \pcov\collect( \pcov\inclusive, wpmd_coverage_files() ) );
	exit( $pct < (float) ( $argv[2] ?? 0 ) ? 1 : $status );
}
