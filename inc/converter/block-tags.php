<?php
/**
 * Block elements as Markdown: headings, paragraphs, quotes, definitions, details, list items and containers.
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Block element converter.
 */
final class WPMD_BlockTags {

	/**
	 * Tags that only wrap block content.
	 */
	private const CONTAINER_TAGS = array( 'figure', 'div', 'section', 'article', 'header', 'footer', 'aside', 'main', 'nav', 'address', 'center', 'form', 'fieldset', 'legend', 'dialog', 'hgroup', 'search', 'label', 'button' );

	/**
	 * Wraps the converted children of a block element (headings, paragraphs, quotes, definitions, details, list items, containers).
	 *
	 * @param DOMElement $node           Element.
	 * @param string     $tag_name       Lowercase tag name.
	 * @param string     $inner_markdown Converted children.
	 * @param string     $base_url       Base URL for resolving relative links.
	 * @return string|null Markdown, or null if the tag is not a block element handled here.
	 */
	public static function convert( DOMElement $node, $tag_name, $inner_markdown, $base_url ) {
		$trimmed_inner = trim( $inner_markdown );
		$markdown      = null;
		switch ( $tag_name ) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				// Heading level = digit in the tag name (h3 → "###").
				// A heading is a single line: line breaks become spaces, empty headings vanish.
				$markdown = self::surround( preg_replace( '/\s*\n\s*/', ' ', $trimmed_inner ), str_repeat( '#', (int) $tag_name[1] ) . ' ', "\n\n" );
				break;
			case 'p':
			case 'dd':
			case 'dl':
			case 'details':
				// Paragraph, definition (list), collapsible section (always shown: summary + body): blank line after; empty ones vanish.
				$markdown = self::surround( $trimmed_inner, '', "\n\n" );
				break;
			case 'dt':
				// Definition term: bold line followed by a hard line break, the definition follows directly.
				$markdown = self::surround( $trimmed_inner, '**', "**  \n" );
				break;
			case 'summary':
				// <details> caption: bold line.
				$markdown = self::surround( $trimmed_inner, '**', "**\n\n" );
				break;
			case 'figcaption':
				$markdown = self::surround( $trimmed_inner, "\n*", "*\n\n" );
				break;
			case 'blockquote':
				$markdown = self::quote( $node, $trimmed_inner, $base_url );
				break;
			case 'li':
				// Bullet prefix is added by the parent list; a task checkbox keeps exactly one space before the text.
				$markdown = preg_replace( '/^(\[[ x]\])\s+/', '$1 ', $trimmed_inner );
				break;
			default:
				$markdown = in_array( $tag_name, self::CONTAINER_TAGS, true ) ? self::container( $trimmed_inner ) : null;
		}
		return $markdown;
	}

	/**
	 * Text between a prefix and a suffix; empty text stays empty.
	 *
	 * @param string $text   Text.
	 * @param string $before Prefix.
	 * @param string $after  Suffix.
	 * @return string
	 */
	private static function surround( $text, $before, $after ) {
		return '' === $text ? '' : $before . $text . $after;
	}

	/**
	 * Blockquote: every line prefixed with "> ", the cite="url" source added as a last line unless the quote already mentions it.
	 *
	 * @param DOMElement $node          <blockquote> element.
	 * @param string     $trimmed_inner Trimmed converted children.
	 * @param string     $base_url      Base URL for resolving relative links.
	 * @return string Empty for an empty quote.
	 */
	private static function quote( DOMElement $node, $trimmed_inner, $base_url ) {
		if ( '' === $trimmed_inner ) {
			return '';
		}
		$quote_source = WPMD_Url::link_target( $node, 'cite', $base_url );
		if ( '' !== $quote_source && ! str_contains( $trimmed_inner, $quote_source ) ) {
			$trimmed_inner .= "\n\n— [" . $quote_source . '](' . $quote_source . ')';
		}
		return preg_replace( '/^/m', '> ', $trimmed_inner ) . "\n\n";
	}

	/**
	 * Block wrapper: a bare URL becomes a link, anything else keeps its content as a block.
	 *
	 * @param string $trimmed_inner Trimmed converted children.
	 * @return string
	 */
	private static function container( $trimmed_inner ) {
		// Block embed without iframe: wrapper contains only the bare URL → output as link.
		// Undo text escaping first: a URL must stay verbatim (e.g. "~user" paths).
		$bare_url = stripslashes( $trimmed_inner );
		if ( preg_match( '#^https?://\S+$#', $bare_url ) ) {
			return '[' . $bare_url . '](' . $bare_url . ")\n\n";
		}
		// Plain block wrapper: keep content, separate with a blank line.
		return $trimmed_inner . "\n\n";
	}
}
