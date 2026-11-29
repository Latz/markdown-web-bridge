<?php
/**
 * Resolves relative URLs against a base URL (only dependency: wp_parse_url()).
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * URL helper.
 */
final class WPMD_Url {

	/**
	 * Makes a URL usable as a Markdown link destination: absolute (see resolve()), surrounding whitespace removed,
	 * inner whitespace percent-encoded and, if parentheses are unbalanced, "(" and ")" percent-encoded
	 * (balanced pairs such as "Foo_(bar)" are valid in Markdown).
	 *
	 * @param string $url      URL from the HTML.
	 * @param string $base_url Base URL of the document (empty = unchanged).
	 * @return string
	 */
	public static function absolute( $url, $base_url ) {
		$url = preg_replace_callback( '/\s/', fn( $whitespace ) => rawurlencode( $whitespace[0] ), self::resolve( trim( $url ), trim( $base_url ) ) );
		if ( substr_count( $url, '(' ) !== substr_count( $url, ')' ) ) {
			$url = str_replace( array( '(', ')' ), array( '%28', '%29' ), $url );
		}
		return $url;
	}

	/**
	 * Makes a relative URL absolute, based on the base URL of the current document.
	 * Without a base, for absolute URLs (incl. mailto:, data:) and anchors (#x) it is returned unchanged.
	 *
	 * @param string $url      URL from the HTML (trimmed).
	 * @param string $base_url Base URL of the document (empty = unchanged).
	 * @return string
	 */
	private static function resolve( $url, $base_url ) {
		// Nothing to resolve: no base, empty URL, in-page anchor, or already has a scheme (http:, mailto:, data:, ...).
		if ( '' === $base_url || '' === $url || '#' === $url[0] || preg_match( '#^[a-z][a-z0-9+.-]*:#i', $url ) ) {
			return $url;
		}
		$base_parts = wp_parse_url( $base_url );
		// A base without scheme and host ("/path", "mailto:x") cannot resolve anything.
		if ( ! isset( $base_parts['scheme'], $base_parts['host'] ) ) {
			return $url;
		}
		// Scheme + host (+ port) of the base URL, e.g. "https://example.com:8080".
		$origin = $base_parts['scheme'] . '://' . $base_parts['host'] . ( isset( $base_parts['port'] ) ? ':' . $base_parts['port'] : '' );
		// Protocol-relative URL ("//cdn.example.com/x.png"): reuse the base scheme only.
		if ( str_starts_with( $url, '//' ) ) {
			return $base_parts['scheme'] . ':' . $url;
		}
		// Query-only URL ("?page=2"): keep the base path and swap the query.
		if ( '?' === $url[0] ) {
			return $origin . ( $base_parts['path'] ?? '/' ) . $url;
		}
		// Path-relative URL ("img/a.png"): prepend the base path's directory (everything up to the last slash).
		if ( '/' !== $url[0] ) {
			$url = substr( $base_parts['path'] ?? '/', 0, strrpos( $base_parts['path'] ?? '/', '/' ) + 1 ) . $url;
		}
		// Resolve ./ and ../ (query/fragment stay untouched).
		// Split into path ($matches[1]) and query/fragment tail ($matches[2]).
		preg_match( '/^([^?#]*)(.*)$/', $url, $matches );
		$resolved_segments = array();
		foreach ( explode( '/', $matches[1] ) as $segment ) {
			if ( '..' === $segment ) {
				// Go one directory up.
				array_pop( $resolved_segments );
			} elseif ( '.' !== $segment ) {
				// Keep normal segments; "." (current directory) is dropped.
				$resolved_segments[] = $segment;
			}
		}
		// The leading slash is kept even if ../ goes above the root.
		return $origin . '/' . ltrim( implode( '/', $resolved_segments ), '/' ) . $matches[2];
	}

	/**
	 * Absolute URL from a URL attribute (href, cite), or '' if the attribute is empty or a script URL
	 * (javascript:/vbscript: are never emitted, Markdown clients may execute them).
	 *
	 * @param DOMElement $element   Element.
	 * @param string     $attribute Attribute name.
	 * @param string     $base_url  Base URL for resolving relative URLs.
	 * @return string
	 */
	public static function link_target( DOMElement $element, $attribute, $base_url ) {
		$url = $element->getAttribute( $attribute );
		if ( '' === $url || preg_match( '/^\s*(?:javascript|vbscript):/i', $url ) ) {
			return '';
		}
		return WPMD_Url::absolute( $url, $base_url );
	}
}
