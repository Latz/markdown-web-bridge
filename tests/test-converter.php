<?php
/**
 * Selbsttest für den HTML→Markdown-Konverter. Aufruf: php tests/test-converter.php
 */

define( 'ABSPATH', __DIR__ );
// Minimale WP-Stubs, damit die Plugin-Datei ohne WordPress geladen werden kann.
function add_action() {}
function add_filter() {}
function wp_parse_url( $url ) {
	return parse_url( $url );
}
require dirname( __DIR__ ) . '/markdown-web-bridge.php';

[ $cases, $rel ] = require __DIR__ . '/cases.php';

$fail = 0;
foreach ( $rel as $html => $expected ) {
	$got = wpmd_html_to_md( $html, 'https://s.de/blog/post/' );
	if ( $got !== $expected ) {
		++$fail;
		echo "FAIL rel: $html\n  erwartet: " . json_encode( $expected ) . "\n  erhalten: " . json_encode( $got ) . "\n";
	}
}
foreach ( $cases as $html => $expected ) {
	$got = wpmd_html_to_md( $html );
	if ( $got !== $expected ) {
		++$fail;
		echo "FAIL: $html\n  erwartet: " . json_encode( $expected ) . "\n  erhalten: " . json_encode( $got ) . "\n";
	}
}
// Robustheit: Span-Bombe (20 Zeilen × 10 Zellen mit rowspan/colspan 100) bleibt klein; Base ohne Host löst nichts auf, wirft aber nichts.
$bomb = '<table>' . str_repeat( '<tr>' . str_repeat( '<td rowspan="100" colspan="100">x</td>', 10 ) . '</tr>', 20 ) . '</table>';
$size = strlen( wpmd_html_to_md( $bomb ) );
if ( $size > 100000 ) {
	++$fail;
	echo "FAIL: Span-Bombe erzeugt $size Bytes\n";
}
if ( '[a](x)' !== wpmd_html_to_md( '<a href="x">a</a>', '/nur/pfad' ) ) {
	++$fail;
	echo "FAIL: Base ohne Host\n";
}
// libxml-Fehlermodus ist global: der Konverter stellt ihn wieder her.
libxml_use_internal_errors( false );
wpmd_html_to_md( '<p>x</p>' );
if ( false !== libxml_use_internal_errors( false ) ) {
	++$fail;
	echo "FAIL: libxml-Fehlermodus nicht zurückgesetzt\n";
}
echo $fail ? "$fail Fehler\n" : "OK (" . ( count( $cases ) + count( $rel ) ) . " Fälle)\n";
return $fail ? 1 : 0;
