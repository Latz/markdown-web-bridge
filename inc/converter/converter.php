<?php
/**
 * HTML→Markdown converter (no WordPress dependency).
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTML→Markdown converter.
 */
final class WPMD_Converter {

	/**
	 * Block-level tags: whitespace-only text next to them is dropped, they never share a line with inline content.
	 */
	private const BLOCK_TAGS = array(
		'p', 'div', 'section', 'article', 'header', 'footer', 'aside', 'main', 'nav', 'address', 'center', 'form', 'fieldset', 'legend',
		'figure', 'figcaption', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'blockquote', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th',
		'hr', 'br', 'dl', 'dt', 'dd', 'details', 'summary', 'dialog', 'hgroup', 'search', 'ul', 'ol', 'menu', 'dir', 'li', 'label', 'button',
	);

	/**
	 * Block tags that must start on their own line when inline content precedes them in the same element
	 * (lists are excluded: they add their own line break and must stay "tight").
	 */
	private const SEPARATE_BEFORE = array(
		'p', 'div', 'section', 'article', 'header', 'footer', 'aside', 'main', 'nav', 'address', 'center', 'form', 'fieldset',
		'figure', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'blockquote', 'table', 'hr', 'dl', 'details', 'dialog', 'hgroup', 'search',
	);

	/**
	 * Tags whose content is not page text: scripts, styles, <noscript> fallbacks (duplicate lazy-loaded images), SVG internals, templates, form data.
	 */
	private const SKIP_TAGS = array( 'script', 'style', 'noscript', 'svg', 'template', 'select', 'textarea', 'head', 'title' );

	/**
	 * List tags (<dir> and <menu> are obsolete but still around in old content).
	 */
	private const LIST_TAGS = array( 'ul', 'ol', 'menu', 'dir' );

	/**
	 * Whether a node is an element with one of the given tag names.
	 *
	 * @param DOMNode|null $node Node.
	 * @param string[]     $tags Lowercase tag names.
	 * @return bool
	 */
	private static function is_tag( $node, array $tags ) {
		return $node && XML_ELEMENT_NODE === $node->nodeType && in_array( strtolower( $node->nodeName ), $tags, true );
	}

	/**
	 * Whether a text node starts a Markdown block, i.e. nothing precedes it in its element and the
	 * element is not an inline element that itself follows other content ("Am <time>1. Jan</time>" is mid-line).
	 *
	 * @param DOMNode $node Text node.
	 * @return bool
	 */
	private static function starts_block( DOMNode $node ) {
		// After a <br> the next text starts a new line, where "- ", "1. " or "===" would become syntax.
		if ( self::is_tag( $node->previousSibling, array( 'br' ) ) ) {
			return true;
		}
		$inline_tags = array( 'a', 'strong', 'b', 'em', 'i', 'del', 's', 'strike', 'sup', 'sub', 'span', 'time', 'small', 'u', 'mark', 'abbr', 'cite', 'q', 'font', 'label' );
		while ( null === $node->previousSibling ) {
			$parent = $node->parentNode;
			if ( ! $parent || ! in_array( strtolower( $parent->nodeName ), $inline_tags, true ) ) {
				return true;
			}
			$node = $parent;
		}
		return false;
	}

	/**
	 * Converts a text node: whitespace collapsed (HTML ignores runs of whitespace, Markdown should too) and Markdown syntax escaped.
	 *
	 * @param DOMNode $node Text node.
	 * @return string
	 */
	private static function text( DOMNode $node ) {
		// Non-breaking spaces count as ordinary whitespace (no stray U+00A0 characters, "&nbsp;" paragraphs vanish).
		$text = str_replace( "\xC2\xA0", ' ', $node->textContent );
		// Discard whitespace between block elements.
		// A single space between two inline siblings ("<em>a</em> <a>b</a>") is content and stays.
		$between_inline = $node->previousSibling && $node->nextSibling && ! self::is_tag( $node->previousSibling, self::BLOCK_TAGS ) && ! self::is_tag( $node->nextSibling, self::BLOCK_TAGS );
		if ( '' === trim( $text ) && ! $between_inline && ! in_array( strtolower( $node->parentNode->nodeName ), array( 'p', 'li', 'a', 'strong', 'em', 'b', 'i' ), true ) ) {
			return '';
		}
		return WPMD_Inline::escape_text( preg_replace( '/\s+/', ' ', $text ), self::starts_block( $node ) );
	}

	/**
	 * Elements with their own structure (code block, table, embeds, image, lists) or without convertible children
	 * (checkbox, line break, rule). See WPMD_Blocks / WPMD_Table / WPMD_Media.
	 *
	 * @param DOMElement $node     Element.
	 * @param string     $tag_name Lowercase tag name.
	 * @param string     $base_url Base URL for resolving relative links.
	 * @return string|null Markdown, or null if the element is converted generically (children first, then wrapped).
	 */
	private static function special_element( DOMElement $node, $tag_name, $base_url ) {
		if ( 'pre' === $tag_name ) {
			return WPMD_Blocks::code_block( $node );
		}
		if ( 'table' === $tag_name ) {
			return WPMD_Table::to_markdown( $node, fn( DOMNode $cell ) => self::node( $cell, $base_url ) );
		}
		if ( in_array( $tag_name, array( 'iframe', 'video', 'audio', 'object', 'embed' ), true ) ) {
			return WPMD_Media::link_to_source( $node, $base_url );
		}
		if ( 'img' === $tag_name ) {
			return WPMD_Media::image( $node, $base_url );
		}
		if ( in_array( $tag_name, self::LIST_TAGS, true ) ) {
			return WPMD_Blocks::list_items( $node, fn( DOMNode $item ) => self::node( $item, $base_url ) );
		}
		// Checkbox (task list item): GitHub-style "[x] " / "[ ] "; other form controls have no content.
		if ( 'input' === $tag_name ) {
			if ( 'checkbox' !== strtolower( $node->getAttribute( 'type' ) ) ) {
				return '';
			}
			return $node->hasAttribute( 'checked' ) ? '[x] ' : '[ ] ';
		}
		// Line break: two trailing spaces force a hard break in Markdown.
		if ( 'br' === $tag_name ) {
			return "  \n";
		}
		// Horizontal rule.
		if ( 'hr' === $tag_name ) {
			return "---\n\n";
		}
		return null;
	}

	/**
	 * Converts the children of an element and joins them.
	 *
	 * @param DOMElement $node     Element.
	 * @param string     $base_url Base URL for resolving relative links.
	 * @return string
	 */
	private static function children( DOMElement $node, $base_url ) {
		$inner_markdown = '';
		foreach ( $node->childNodes as $child_node ) {
			$child_markdown = self::node( $child_node, $base_url );
			// Mixed content ("text<p>para</p>"): a block starts on its own line instead of gluing to the text before it.
			// A list after text needs a blank line too, except inside list items where it is nested directly.
			$starts_block = self::is_tag( $child_node, self::SEPARATE_BEFORE )
				|| ( self::is_tag( $child_node, self::LIST_TAGS ) && ! self::is_tag( $node, array_merge( array( 'li' ), self::LIST_TAGS ) ) );
			if ( '' !== $child_markdown && '' !== $inner_markdown && ! str_ends_with( $inner_markdown, "\n" ) && $starts_block ) {
				$inner_markdown .= "\n\n";
			}
			$inner_markdown .= $child_markdown;
		}
		return $inner_markdown;
	}

	/**
	 * Recursively converts a DOM node to Markdown.
	 *
	 * @param DOMNode $node     Node.
	 * @param string  $base_url Base URL for resolving relative links.
	 * @return string
	 */
	private static function node( DOMNode $node, $base_url ) {
		if ( XML_TEXT_NODE === $node->nodeType ) {
			return self::text( $node );
		}
		// Comments, CDATA, etc. produce no output.
		if ( XML_ELEMENT_NODE !== $node->nodeType ) {
			return '';
		}
		/**
		 * Non-element nodes returned above.
		 *
		 * @var DOMElement $node
		 */
		$tag_name = strtolower( $node->nodeName );
		if ( in_array( $tag_name, self::SKIP_TAGS, true ) ) {
			return '';
		}
		$special = self::special_element( $node, $tag_name, $base_url );
		if ( null !== $special ) {
			return $special;
		}
		// All remaining elements: convert children first, then wrap the result according to the tag.
		$inner_markdown = self::children( $node, $base_url );
		return WPMD_InlineTags::convert( $node, $tag_name, $inner_markdown, $base_url )
			?? WPMD_BlockTags::convert( $node, $tag_name, $inner_markdown, $base_url )
			// Unknown tags (span, ...): pass the children through unchanged.
			?? $inner_markdown;
	}

	/**
	 * Converts HTML to Markdown.
	 *
	 * @param string $html HTML.
	 * @param string $base_url Base URL for resolving relative links (empty = unchanged).
	 * @return string
	 */
	public static function to_markdown( $html, $base_url = '' ) {
		$document = new DOMDocument();
		// Real-world HTML is rarely valid: collect parser errors silently instead of emitting warnings.
		$previous_error_mode = libxml_use_internal_errors( true );
		// The XML prolog forces UTF-8; the wrapper <div> gives us a single root for HTML fragments.
		$document->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		// Global libxml state: leave it as other plugins expect it.
		libxml_use_internal_errors( $previous_error_mode );
		$root_element = $document->getElementsByTagName( 'div' )->item( 0 );
		// Collapse runs of 3+ newlines to a single blank line, then trim the whole result.
		return $root_element ? trim( preg_replace( "/\n{3,}/", "\n\n", self::node( $root_element, $base_url ) ) ) : '';
	}
}

/**
 * Converts HTML to Markdown (shorthand for WPMD_Converter::to_markdown()).
 *
 * @param string $html HTML.
 * @param string $base_url Base URL for resolving relative links (empty = unchanged).
 * @return string
 */
function wpmd_html_to_md( $html, $base_url = '' ) {
	return WPMD_Converter::to_markdown( $html, $base_url );
}
