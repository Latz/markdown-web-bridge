<?php
/**
 * Block elements with their own Markdown structure: code blocks and lists.
 *
 * Lists contain arbitrary child content, so they receive a callable that converts a child node
 * (keeps this class independent of the converter's recursion).
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Block converter.
 */
final class WPMD_Blocks {

	/**
	 * Fenced code block from a <pre>, using the raw text (no inline conversion inside code).
	 *
	 * @param DOMElement $pre <pre> element.
	 * @return string
	 */
	public static function code_block( DOMElement $pre ) {
		// <br> inside code is a line break; textContent would silently drop it.
		foreach ( iterator_to_array( $pre->getElementsByTagName( 'br' ) ) as $line_break ) {
			$line_break->parentNode->replaceChild( $pre->ownerDocument->createTextNode( "\n" ), $line_break );
		}
		// Language from class="language-x"/"lang-x" or lang="x" on <pre> or <code> (Prism, Highlight.js, WP code block).
		$language = '';
		// Elements to inspect for a language hint: the <pre> itself and its first <code> child.
		$language_sources = array( $pre );
		foreach ( $pre->getElementsByTagName( 'code' ) as $code_element ) {
			$language_sources[] = $code_element;
			break; // Only the first <code> matters.
		}
		foreach ( $language_sources as $source_element ) {
			// First try the class attribute ("language-php" / "lang-php"), then the lang attribute.
			if ( preg_match( '/(?:^|\s)(?:language|lang)-([\w+#-]+)/', $source_element->getAttribute( 'class' ), $matches ) ) {
				$language = $matches[1];
			} elseif ( preg_match( '/^[\w+#-]+$/', $source_element->getAttribute( 'lang' ) ) ) {
				$language = $source_element->getAttribute( 'lang' );
			}
			// Stop at the first element that yielded a language.
			if ( '' !== $language ) {
				break;
			}
		}
		// Fence longer than any backtick run inside the code, so the block can't be closed early.
		$code_text = rtrim( $pre->textContent );
		$fence     = WPMD_Inline::backtick_fence( $code_text, 3 );
		return $fence . $language . "\n" . $code_text . "\n" . $fence . "\n\n";
	}

	/**
	 * Non-empty list entries as [ number, text ]; a list directly inside a list is appended to the previous entry.
	 *
	 * @param DOMElement $list_node    List element.
	 * @param callable   $convert_item Converts an <li> (or nested list) node to Markdown.
	 * @param int        $item_number  Number of the first item.
	 * @return array<int, array{0: int, 1: string}>
	 */
	private static function list_entries( DOMElement $list_node, callable $convert_item, $item_number ) {
		$items = array();
		foreach ( $list_node->childNodes as $child ) {
			$child_name = strtolower( $child->nodeName );
			if ( 'li' === $child_name ) {
				/**
				 * Only element nodes carry a value attribute.
				 *
				 * @var DOMElement $child
				 */
				$value = (int) $child->getAttribute( 'value' );
				if ( $value > 0 ) {
					$item_number = $value;
				}
				$item_text = $convert_item( $child );
				// Skip empty items instead of printing a bare bullet.
				if ( '' !== trim( $item_text ) ) {
					$items[] = array( $item_number++, $item_text );
				}
			} elseif ( $items && in_array( $child_name, array( 'ul', 'ol', 'menu', 'dir' ), true ) ) {
				// <ul><li>a</li><ul>…</ul></ul>: the inner list belongs to the previous item.
				$items[ count( $items ) - 1 ][1] .= "\n" . rtrim( $convert_item( $child ) );
			}
			// Anything else between items (whitespace, stray text) is ignored.
		}
		return $items;
	}

	/**
	 * Bullet or numbered list from a <ul>/<ol>/<menu>. Empty items are skipped, <ol start> and <li value> set the numbering,
	 * and a list placed directly inside a list (invalid but common in old content) is nested under the previous item.
	 *
	 * @param DOMElement $list_node         List element.
	 * @param callable   $convert_item Converts an <li> (or nested list) node to Markdown: fn( DOMNode ): string.
	 * @return string
	 */
	public static function list_items( DOMElement $list_node, callable $convert_item ) {
		$is_ordered  = 'ol' === strtolower( $list_node->nodeName );
		$item_number = max( 1, (int) $list_node->getAttribute( 'start' ) ); // Counter for ordered lists; honors <ol start="3">.
		$items       = self::list_entries( $list_node, $convert_item, $item_number );
		if ( ! $items ) {
			return '';
		}
		$list_markdown = '';
		foreach ( $items as list( $number, $item_text ) ) {
			// "1. " / "2. " for <ol>, "- " for <ul>.
			$bullet_prefix = $is_ordered ? $number . '. ' : '- ';
			// Indent continuation lines (nested lists) by the width of the bullet prefix.
			$item_text      = preg_replace( '/\n(?=.)/', "\n" . str_repeat( ' ', strlen( $bullet_prefix ) ), $item_text );
			$list_markdown .= $bullet_prefix . $item_text . "\n";
		}
		// Nested: put it on its own line so it doesn't stick to the parent <li> text.
		return ( $list_node->parentNode && 'li' === strtolower( $list_node->parentNode->nodeName ) ? "\n" : '' ) . $list_markdown . "\n";
	}
}
