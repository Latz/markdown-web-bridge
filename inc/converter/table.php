<?php
/**
 * HTML tables as Markdown: pipe tables with header row, column alignment and spans;
 * layout tables with block content are written out as plain paragraphs instead.
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Table converter.
 */
final class WPMD_Table {

	/**
	 * Maximum colspan/rowspan that is expanded (protects against absurd values).
	 */
	private const MAX_SPAN = 100;

	/**
	 * Maximum number of columns per row. Spans multiply (cells × colspan, plus rowspan carry-over), so without a cap
	 * a few KB of HTML expand to hundreds of MB of Markdown.
	 */
	private const MAX_COLUMNS = 100;

	/**
	 * Block content in a cell that a pipe table cannot hold: the table is then written as paragraphs.
	 */
	private const LINEAR_TAGS = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'blockquote', 'table', 'hr' );

	/**
	 * Converts a <table> to Markdown.
	 *
	 * @param DOMElement $table   <table> element.
	 * @param callable   $convert Converts a cell/caption node to Markdown: fn( DOMNode ): string.
	 * @return string Empty for tables without cells.
	 */
	public static function to_markdown( DOMElement $table, callable $convert ) {
		// Only rows and caption of THIS table: nested tables bring their own.
		$sections     = array(
			'thead' => array(),
			'tbody' => array(),
			'tfoot' => array(),
		);
		$caption_node = null;
		foreach ( $table->childNodes as $child ) {
			$name = strtolower( $child->nodeName );
			if ( 'caption' === $name && ! $caption_node ) {
				$caption_node = $child;
			} elseif ( 'tr' === $name ) {
				$sections['tbody'][] = $child;
			} elseif ( isset( $sections[ $name ] ) ) {
				foreach ( $child->childNodes as $row ) {
					if ( 'tr' === strtolower( $row->nodeName ) ) {
						$sections[ $name ][] = $row;
					}
				}
			}
		}
		$head = $sections['thead'];
		// <tfoot> is rendered after the body, wherever it stands in the source.
		$rows = array_merge( $sections['thead'], $sections['tbody'], $sections['tfoot'] );

		$grid    = self::grid( $rows, $convert, $linear );
		$grid    = array_values( array_filter( $grid ) );
		$caption = '';
		if ( $grid && $caption_node ) {
			$caption_text = trim( preg_replace( '/\s+/', ' ', $convert( $caption_node ) ) );
			$caption      = '' === $caption_text ? '' : '**' . $caption_text . "**\n\n";
		}
		// Empty table: output nothing.
		if ( ! $grid ) {
			return '';
		}
		if ( $linear ) {
			return $caption . self::paragraphs( $grid );
		}

		// Pad ragged rows to the widest row.
		$column_count = max( array_map( 'count', $grid ) );
		foreach ( $grid as $index => $line ) {
			$grid[ $index ] = array_pad( $line, $column_count, array( '', null ) );
		}

		// Header: <thead>, or a first row made only of <th>; otherwise an empty header row keeps all rows as data.
		$first_is_header = $head || self::only_th( $grid[0] );
		$header_line     = $first_is_header ? array_shift( $grid ) : array_fill( 0, $column_count, array( '', null ) );
		$alignment_line  = $first_is_header ? $header_line : $grid[0];

		$separator = '|';
		foreach ( $alignment_line as [ , $cell ] ) {
			$separator .= ' ' . self::separator( self::alignment( $cell ) ) . ' |';
		}
		$markdown_rows = array( self::row( $header_line ), $separator );
		foreach ( $grid as $line ) {
			$markdown_rows[] = self::row( $line );
		}
		return $caption . implode( "\n", $markdown_rows ) . "\n\n";
	}

	/**
	 * Builds the cell grid: one list of [ text, cell element or null ] per row. A cell with colspan N is followed by
	 * N-1 empty cells, a cell with rowspan N leaves an empty cell at the same column in the next N-1 rows.
	 *
	 * @param DOMElement[] $rows    <tr> elements in display order.
	 * @param callable     $convert Cell converter.
	 * @param bool|null    $linear  Set to true if a cell holds block content that needs paragraph output.
	 * @return array<int, array<int, array{0: string, 1: DOMElement|null}>>
	 */
	private static function grid( array $rows, callable $convert, &$linear ) {
		$linear  = false;
		$grid    = array();
		$pending = array(); // Column => number of following rows still covered by a rowspan.
		foreach ( $rows as $row ) {
			$line = array();
			$col  = 0;
			foreach ( $row->childNodes as $cell ) {
				if ( ! in_array( strtolower( $cell->nodeName ), array( 'td', 'th' ), true ) ) {
					continue;
				}
				/** @var DOMElement $cell */
				if ( $col >= self::MAX_COLUMNS ) {
					break;
				}
				// Columns covered by a rowspan from above come first.
				while ( ( $pending[ $col ] ?? 0 ) > 0 ) {
					$line[] = array( '', null );
					--$pending[ $col ];
					++$col;
				}
				foreach ( self::LINEAR_TAGS as $tag ) {
					if ( $cell->getElementsByTagName( $tag )->length ) {
						$linear = true;
					}
				}
				$text    = $convert( $cell );
				$colspan = max( 1, min( self::MAX_SPAN, (int) $cell->getAttribute( 'colspan' ) ) );
				$rowspan = max( 1, min( self::MAX_SPAN, (int) $cell->getAttribute( 'rowspan' ) ) );
				for ( $i = 0; $i < $colspan && $col < self::MAX_COLUMNS; $i++ ) {
					$line[] = array( 0 === $i ? $text : '', 0 === $i ? $cell : null );
					if ( $rowspan > 1 ) {
						$pending[ $col ] = $rowspan - 1;
					}
					++$col;
				}
			}
			// Trailing columns still covered by a rowspan.
			while ( ( $pending[ $col ] ?? 0 ) > 0 ) {
				$line[] = array( '', null );
				--$pending[ $col ];
				++$col;
			}
			$grid[] = $line;
		}
		return $grid;
	}

	/**
	 * Cells of a layout table one after another as paragraphs.
	 *
	 * @param array $grid Cell grid.
	 * @return string
	 */
	private static function paragraphs( array $grid ) {
		$paragraphs = array();
		foreach ( $grid as $line ) {
			foreach ( $line as [ $text ] ) {
				if ( '' !== trim( $text ) ) {
					$paragraphs[] = trim( $text );
				}
			}
		}
		return $paragraphs ? implode( "\n\n", $paragraphs ) . "\n\n" : '';
	}

	/**
	 * Whether every real cell of the row is a <th> (and there is at least one).
	 *
	 * @param array $line Row of the grid.
	 * @return bool
	 */
	private static function only_th( array $line ) {
		$cells = array_filter( array_column( $line, 1 ) );
		foreach ( $cells as $cell ) {
			if ( 'th' !== strtolower( $cell->nodeName ) ) {
				return false;
			}
		}
		return (bool) $cells;
	}

	/**
	 * One Markdown row: cell content on one line (block breaks become <br>), pipes escaped.
	 *
	 * @param array $line Row of the grid.
	 * @return string
	 */
	private static function row( array $line ) {
		$texts = array();
		foreach ( $line as [ $text ] ) {
			$text    = preg_replace( '/[ \t]+/', ' ', preg_replace( '/\s*\n\s*/', '<br>', trim( $text ) ) );
			$texts[] = str_replace( '|', '\|', $text );
		}
		return '| ' . implode( ' | ', $texts ) . ' |';
	}

	/**
	 * Column alignment of a cell: style "text-align", WordPress class "has-text-align-*", or the align attribute.
	 *
	 * @param DOMElement|null $cell Cell.
	 * @return string "left", "center", "right" or "".
	 */
	private static function alignment( $cell ) {
		if ( ! $cell ) {
			return '';
		}
		$align = strtolower( $cell->getAttribute( 'align' ) );
		if ( preg_match( '/(?:^|\s)has-text-align-(left|center|right)(?:\s|$)/', $cell->getAttribute( 'class' ), $matches ) ) {
			$align = $matches[1];
		}
		if ( preg_match( '/text-align\s*:\s*(left|center|right)/i', $cell->getAttribute( 'style' ), $matches ) ) {
			$align = strtolower( $matches[1] );
		}
		return in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : '';
	}

	/**
	 * Separator cell of the header line for an alignment.
	 *
	 * @param string $alignment "left", "center", "right" or "".
	 * @return string
	 */
	private static function separator( $alignment ) {
		return array(
			'left'   => ':---',
			'center' => ':---:',
			'right'  => '---:',
		)[ $alignment ] ?? '---';
	}
}
