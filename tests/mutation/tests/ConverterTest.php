<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests für inc/converter/converter.php (HTML → Markdown, URL-Auflösung).
 */
final class ConverterTest extends TestCase {

	/**
	 * Fälle aus tests/cases.php ohne Basis-URL.
	 *
	 * @return iterable<string,array{string,string}>
	 */
	public static function converterCases(): iterable {
		[ $cases ] = require dirname( __DIR__, 2 ) . '/cases.php';
		foreach ( $cases as $html => $expected ) {
			yield $html => array( $html, $expected );
		}
	}

	/**
	 * Fälle aus tests/cases.php mit Basis-URL.
	 *
	 * @return iterable<string,array{string,string}>
	 */
	public static function relativeCases(): iterable {
		[ , $rel ] = require dirname( __DIR__, 2 ) . '/cases.php';
		foreach ( $rel as $html => $expected ) {
			yield $html => array( $html, $expected );
		}
	}

	#[DataProvider( 'converterCases' )]
	public function test_converter( string $html, string $expected ): void {
		$this->assertSame( $expected, wpmd_html_to_md( $html ) );
	}

	#[DataProvider( 'relativeCases' )]
	public function test_relative_urls( string $html, string $expected ): void {
		$this->assertSame( $expected, wpmd_html_to_md( $html, 'https://s.de/blog/post/' ) );
	}

	/**
	 * @return iterable<string,array{string,string,string}>
	 */
	public static function absCases(): iterable {
		yield 'Query-only'            => array( 'http://h.de:8080/a/b/', '?q=1', 'http://h.de:8080/a/b/?q=1' );
		yield 'Port bleibt'           => array( 'http://h.de:8080/a/b/', '/x', 'http://h.de:8080/x' );
		yield 'protokollrelativ'      => array( 'http://h.de:8080/a/b/', '//c.de/i', 'http://c.de/i' );
		yield 'https-Schema bleibt'   => array( 'https://h.de/a/', '//c.de/i', 'https://c.de/i' );
		yield 'eine Ebene hoch'       => array( 'http://h.de:8080/a/b/', '../c', 'http://h.de:8080/a/c' );
		yield 'zwei Ebenen hoch'      => array( 'http://h.de/a/b/c/', '../../d', 'http://h.de/a/d' );
		yield 'über die Wurzel'       => array( 'http://h.de/a/', '../../../x', 'http://h.de/x' );
		yield 'aktuelles Verzeichnis' => array( 'http://h.de:8080/a/b/', './d', 'http://h.de:8080/a/b/d' );
		yield 'Basis ohne Pfad'       => array( 'http://h.de', 'x', 'http://h.de/x' );
		yield 'Basis ohne Pfad, Query' => array( 'http://h.de', '?q=1', 'http://h.de/?q=1' );
		yield 'Datei als Basis'       => array( 'http://h.de/a/b.html', 'c.png', 'http://h.de/a/c.png' );
		yield 'Fragment bleibt'       => array( 'http://h.de/a/', 'b#frag', 'http://h.de/a/b#frag' );
		yield 'Wurzel'                => array( 'http://h.de/a/', '/', 'http://h.de/' );
		yield 'Anker bleibt'          => array( 'http://h.de/a/', '#top', '#top' );
		yield 'mailto bleibt'         => array( 'http://h.de/a/', 'mailto:a@b.de', 'mailto:a@b.de' );
		yield 'data bleibt'           => array( 'http://h.de/a/', 'data:image/png;base64,AA', 'data:image/png;base64,AA' );
		yield 'absolut bleibt'        => array( 'http://h.de/a/', 'https://o.de/x', 'https://o.de/x' );
		yield 'leer bleibt'           => array( 'http://h.de/a/', '', '' );
		yield 'Query bei Datei-Basis' => array( 'http://h.de/a/b.html', '?q=1', 'http://h.de/a/b.html?q=1' );
		yield 'Pfad mit Doppelpunkt'  => array( 'http://h.de/a/', '/a:b', 'http://h.de/a:b' );
		yield 'Schema in Großschrift' => array( 'http://h.de/a/', 'HTTP://o.de/x', 'HTTP://o.de/x' );
		yield 'ohne Basis'            => array( '', '/x', '/x' );
	}

	#[DataProvider( 'absCases' )]
	public function test_abs( string $base, string $url, string $expected ): void {
		$this->assertSame( $expected, WPMD_Url::absolute( $url, $base ) );
	}
}
