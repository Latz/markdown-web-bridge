<?php
/**
 * Inline elements as Markdown: emphasis, code, quotation, link, super/subscript.
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Inline element converter.
 */
final class WPMD_InlineTags {

	/**
	 * Wraps the converted children of an inline element (emphasis, code, quotation, link, super/subscript).
	 *
	 * @param DOMElement $node           Element.
	 * @param string     $tag_name       Lowercase tag name.
	 * @param string     $inner_markdown Converted children.
	 * @param string     $base_url       Base URL for resolving relative links.
	 * @return string|null Markdown, or null if the tag is not an inline element handled here.
	 */
	public static function convert( DOMElement $node, $tag_name, $inner_markdown, $base_url ) {
		switch ( $tag_name ) {
			case 'strong':
			case 'b':
				// Already bold as a whole (<strong><b>x</b></strong>): don't double the markers.
				if ( preg_match( '/^\s*\*\*(?!\*).*(?<!\*)\*\*\s*$/s', $inner_markdown ) ) {
					return $inner_markdown;
				}
				return WPMD_Inline::wrap( $inner_markdown, '**', '**' );
			case 'em':
			case 'i':
				// Already italic as a whole (<em><i>x</i></em>): "**x**" would be bold instead.
				if ( preg_match( '/^\s*\*(?!\*).*(?<!\*)\*\s*$/s', $inner_markdown ) ) {
					return $inner_markdown;
				}
				return WPMD_Inline::wrap( $inner_markdown, '*', '*' );
			case 'del':
			case 's':
			case 'strike':
				return WPMD_Inline::wrap( $inner_markdown, '~~', '~~' );
			case 'kbd':
			case 'samp':
			case 'var':
				// Keyboard input, sample output and variables read like code.
				return '' === trim( $inner_markdown ) ? '' : WPMD_Inline::code_span( $node->textContent );
			case 'q':
				// Inline quotation: wrap in quotation marks; a cite="url" source makes the quote a link to it.
				$quote_source = WPMD_Url::link_target( $node, 'cite', $base_url );
				return WPMD_Inline::wrap( $inner_markdown, '' === $quote_source ? '"' : '["', '' === $quote_source ? '"' : '"](' . $quote_source . ')' );
			case 'cite':
				// Title of a work: emphasis.
				return WPMD_Inline::wrap( $inner_markdown, '*', '*' );
			case 'sup':
			case 'sub':
				// Markdown has no super/subscript: keep the inline HTML tag (valid in Markdown).
				return WPMD_Inline::wrap( $inner_markdown, '<' . $tag_name . '>', '</' . $tag_name . '>' );
			case 'code':
				return WPMD_Inline::code_span( $node->textContent );
			case 'a':
				// Anchor without (usable) href, e.g. <a name="x"> or a script URL: no link, keep the text.
				$link_url = WPMD_Url::link_target( $node, 'href', $base_url );
				if ( '' === $link_url ) {
					return $inner_markdown;
				}
				// Link text is one line (a link around <div>/<p> would break at the blank line) without a leading heading marker.
				$link_text = preg_replace( '/^(\s*)#{1,6}\s+/', '$1', preg_replace( '/\s*\n\s*/', ' ', $inner_markdown ) );
				// Link: visible text + absolute href + optional title.
				return WPMD_Inline::wrap( $link_text, '[', '](' . $link_url . WPMD_Inline::title_suffix( $node ) . ')' );
			default:
				return null;
		}
	}
}
