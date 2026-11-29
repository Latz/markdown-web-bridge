<?php
/**
 * Media elements as Markdown: images and links to embedded video/audio/iframe sources.
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Media converter.
 */
final class WPMD_Media {

	/**
	 * Best image URL of an <img>: "src", or for lazy-loaded images (src missing or a data: placeholder)
	 * the first of data-src/data-lazy-src/data-original, then the first srcset/data-srcset candidate.
	 *
	 * @param DOMElement $image Image element.
	 * @return string Raw (not yet absolute) URL.
	 */
	private static function image_source( DOMElement $image ) {
		$src = $image->getAttribute( 'src' );
		if ( '' !== $src && ! str_starts_with( $src, 'data:' ) ) {
			return $src;
		}
		foreach ( array( 'data-src', 'data-lazy-src', 'data-original' ) as $attribute ) {
			if ( '' !== $image->getAttribute( $attribute ) ) {
				return $image->getAttribute( $attribute );
			}
		}
		$srcset = $image->getAttribute( 'srcset' ) ?: $image->getAttribute( 'data-srcset' );
		if ( '' !== trim( $srcset ) ) {
			// "a.png 1x, b.png 2x" → "a.png".
			return preg_split( '/\s+/', trim( explode( ',', $srcset )[0] ) )[0];
		}
		return $src;
	}

	/**
	 * Image (also inside <picture>; <source> elements are ignored): alt text + absolute URL + optional title.
	 *
	 * @param DOMElement $image    <img> element.
	 * @param string     $base_url Base URL for resolving relative URLs.
	 * @return string
	 */
	public static function image( DOMElement $image, $base_url ) {
		$src = WPMD_Url::absolute( self::image_source( $image ), $base_url );
		// An <img> without any source has nothing to show.
		// Alt text on one line; backslash and brackets escaped so they can't end the alt text early.
		$alt = preg_replace( '/[\\\\\[\]]/', '\\\\$0', trim( preg_replace( '/\s+/', ' ', $image->getAttribute( 'alt' ) ) ) );
		return '' === $src ? '' : '![' . $alt . '](' . $src . WPMD_Inline::title_suffix( $image ) . ')';
	}

	/**
	 * Link to the source of an embed. Markdown has no iframes/media/objects, so emit "[src](src)".
	 * Video/audio use "src" or, if missing, the first <source> child.
	 *
	 * @param DOMElement $element  <iframe>, <video>, <audio>, <object> or <embed> element.
	 * @param string     $base_url Base URL for resolving relative URLs.
	 * @return string Empty without a source.
	 */
	public static function link_to_source( DOMElement $element, $base_url ) {
		// <object> uses "data" instead of "src".
		$src = $element->getAttribute( 'src' ) ?: $element->getAttribute( 'data' );
		if ( '' === $src ) {
			$first_source = $element->getElementsByTagName( 'source' )->item( 0 );
			$src          = $first_source ? $first_source->getAttribute( 'src' ) : '';
		}
		$src = WPMD_Url::absolute( $src, $base_url );
		return '' === $src ? '' : '[' . $src . '](' . $src . ")\n\n";
	}
}
