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
		switch ( $tag_name ) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				// Heading level = digit in the tag name (h3 → "###").
				// A heading is a single line: line breaks become spaces, empty headings vanish.
				$heading_text = preg_replace( '/\s*\n\s*/', ' ', $trimmed_inner );
				return '' === $heading_text ? '' : str_repeat( '#', (int) $tag_name[1] ) . ' ' . $heading_text . "\n\n";
			case 'p':
			case 'dd':
			case 'dl':
			case 'details':
				// Paragraph, definition (list), collapsible section (always shown: summary + body): blank line after; empty ones vanish.
				return '' === $trimmed_inner ? '' : $trimmed_inner . "\n\n";
			case 'dt':
				// Definition term: bold line followed by a hard line break, the definition follows directly.
				return '' === $trimmed_inner ? '' : '**' . $trimmed_inner . "**  \n";
			case 'summary':
				// <details> caption: bold line.
				return '' === $trimmed_inner ? '' : '**' . $trimmed_inner . "**\n\n";
			case 'figcaption':
				return '' === $trimmed_inner ? '' : "\n*" . $trimmed_inner . "*\n\n";
			case 'blockquote':
				// An empty quote vanishes.
				if ( '' === $trimmed_inner ) {
					return '';
				}
				// cite="url": add the source as a last line unless the quote already mentions it.
				$quote_source = WPMD_Url::link_target( $node, 'cite', $base_url );
				if ( '' !== $quote_source && ! str_contains( $trimmed_inner, $quote_source ) ) {
					$trimmed_inner .= "\n\n— [" . $quote_source . '](' . $quote_source . ')';
				}
				// Prefix every line with "> ".
				return preg_replace( '/^/m', '> ', $trimmed_inner ) . "\n\n";
			case 'li':
				// Bullet prefix is added by the parent list; a task checkbox keeps exactly one space before the text.
				return preg_replace( '/^(\[[ x]\])\s+/', '$1 ', $trimmed_inner );
			case 'figure':
			case 'div':
			case 'section':
			case 'article':
			case 'header':
			case 'footer':
			case 'aside':
			case 'main':
			case 'nav':
			case 'address':
			case 'center':
			case 'form':
			case 'fieldset':
			case 'legend':
			case 'dialog':
			case 'hgroup':
			case 'search':
			case 'label':
			case 'button':
				// Block embed without iframe: wrapper contains only the bare URL → output as link.
				// Undo text escaping first: a URL must stay verbatim (e.g. "~user" paths).
				$bare_url = stripslashes( $trimmed_inner );
				if ( preg_match( '#^https?://\S+$#', $bare_url ) ) {
					return '[' . $bare_url . '](' . $bare_url . ")\n\n";
				}
				// Plain block wrapper: keep content, separate with a blank line.
				return $trimmed_inner . "\n\n";
		}
		return null;
	}
}
