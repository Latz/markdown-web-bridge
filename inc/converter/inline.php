<?php
/**
 * Inline Markdown helpers: text escaping, code spans and link/image titles.
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Inline Markdown helpers.
 */
final class WPMD_Inline {

	/**
	 * Replacement that keeps groups 1 and 2 and puts a backslash between them.
	 */
	private const BACKSLASH_BEFORE_MARKER = '$1\\\\$2';

	/**
	 * Escapes characters in plain text that Markdown would otherwise interpret as syntax.
	 *
	 * @param string $text           Text with collapsed whitespace.
	 * @param bool   $at_block_start Whether the text starts a block (first child), where "# ", "> ", "- ", "1. " would become syntax.
	 * @return string
	 */
	public static function escape_text( $text, $at_block_start ) {
		// Inline syntax: backslash, backtick, emphasis (*), strikethrough (~), link brackets.
		$text = preg_replace( '/[\\\\`*~\[\]]/', '\\\\$0', $text );
		// Underscores only count at word boundaries (snake_case stays readable).
		$text = preg_replace( '/(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/u', '\\\\_', $text );
		// A "<" followed by a letter, "/" or "!" could be read as an HTML tag.
		$text = preg_replace( '/<(?=[a-z\/!])/i', '\\\\<', $text );
		if ( $at_block_start ) {
			// Heading, blockquote and bullet markers, then ordered-list markers ("1." → "1\.").
			$text = preg_replace( '/^(\s*)([#>+-])/', self::BACKSLASH_BEFORE_MARKER, $text );
			$text = preg_replace( '/^(\s*\d+)([.)])/', self::BACKSLASH_BEFORE_MARKER, $text );
			// A line of only "=" would turn the previous line into a setext heading.
			$text = preg_replace( '/^(\s*)(=+\s*)$/', self::BACKSLASH_BEFORE_MARKER, $text );
		}
		return $text;
	}

	/**
	 * Plain text as one line of Markdown inline text (link text, heading, bold name): whitespace collapsed, syntax escaped,
	 * so user-controlled text (comment author, search term, titles) cannot inject links or markup.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	public static function one_line( $text ) {
		return self::escape_text( trim( preg_replace( '/\s+/', ' ', $text ) ), false );
	}

	/**
	 * Backtick fence that is longer than any backtick run inside the text (CommonMark rule for code spans/blocks).
	 *
	 * @param string $text       Code text.
	 * @param int    $min_length Minimum fence length (1 for inline code, 3 for code blocks).
	 * @return string
	 */
	public static function backtick_fence( $text, $min_length ) {
		preg_match_all( '/`+/', $text, $runs );
		$longest_run = $runs[0] ? max( array_map( 'strlen', $runs[0] ) ) : 0;
		return str_repeat( '`', max( $min_length, $longest_run + 1 ) );
	}

	/**
	 * Inline code span. Uses raw text so nested markup isn't converted.
	 *
	 * @param string $text Code text.
	 * @return string
	 */
	public static function code_span( $text ) {
		// A fence longer than any backtick inside; pad with spaces if the text starts/ends with a backtick.
		$fence = self::backtick_fence( $text, 1 );
		$pad   = str_starts_with( $text, '`' ) || str_ends_with( $text, '`' ) ? ' ' : '';
		return $fence . $pad . $text . $pad . $fence;
	}

	/**
	 * Markdown link/image title suffix (` "title"`), empty without a title attribute.
	 *
	 * @param DOMElement $element Element with an optional title attribute.
	 * @return string
	 */
	public static function title_suffix( DOMElement $element ) {
		$title = trim( preg_replace( '/\s+/', ' ', $element->getAttribute( 'title' ) ) );
		return '' === $title ? '' : ' "' . str_replace( '"', '\\"', $title ) . '"';
	}

	/**
	 * Wraps inline content in Markdown markers, moving edge whitespace outside of them
	 * ("a<b> x </b>c" → "a **x** c"; markers directly next to spaces would not render).
	 *
	 * @param string $inner  Converted inner Markdown.
	 * @param string $before Opening marker.
	 * @param string $after  Closing marker.
	 * @return string Whitespace only for blank content, otherwise the wrapped text.
	 */
	public static function wrap( $inner, $before, $after ) {
		preg_match( '/^(\s*)(.*?)(\s*)$/s', $inner, $parts );
		if ( '' === $parts[2] ) {
			return '' === $parts[1] . $parts[3] ? '' : ' ';
		}
		return ( '' === $parts[1] ? '' : ' ' ) . $before . $parts[2] . $after . ( '' === $parts[3] ? '' : ' ' );
	}
}
