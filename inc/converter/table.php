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
		[ $rows, $has_thead, $caption_node ] = self::collect( $table );
		$grid                                = array_values( array_filter( self::grid( $rows, $convert, $linear ) ) );
		// Empty table: output nothing.
		if ( ! $grid ) {
			return '';
		}
		$caption = '';
		if ( $caption_node ) {
			$caption_text = trim( preg_replace( '/\s+/', ' ', $convert( $caption_node ) ) );
			$caption      = '' === $caption_text ? '' : '**' . $caption_text . "**\n\n";
		}
		return $caption . ( $linear ? self::paragraphs( $grid ) : self::pipe_table( $grid, $has_thead ) );
	}

	/**
	 * Rows and caption of THIS table (nested tables bring their own).
	 *
	 * @param DOMElement $table <table> element.
	 * @return array{0: DOMNode[], 1: bool, 2: DOMNode|null} <tr> elements in display order, whether a <thead> row exists, caption element.
	 */
	private static function collect( DOMElement $table ) {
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
		// <tfoot> is rendered after the body, wherever it stands in the source.
		return array( array_merge( $sections['thead'], $sections['tbody'], $sections['tfoot'] ), (bool) $sections['thead'], $caption_node );
	}

	/**
	 * Renders the grid as a pipe table.
	 *
	 * @param array $grid      Non-empty cell grid.
	 * @param bool  $has_thead Whether the table has a <thead> row.
	 * @return string
	 */
	private static function pipe_table( array $grid, $has_thead ) {
		// Pad ragged rows to the widest row.
		$column_count = max( array_map( 'count', $grid ) );
		foreach ( $grid as $index => $line ) {
			$grid[ $index ] = array_pad( $line, $column_count, array( '', null ) );
		}

		// Header: <thead>, or a first row made only of <th>; otherwise an empty header row keeps all rows as data.
		$first_is_header = $has_thead || self::only_th( $grid[0] );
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
		return implode( "\n", $markdown_rows ) . "\n\n";
	}

	/**
	 * Builds the cell grid: one list of [ text, cell element or null ] per row. A cell with colspan N is followed by
	 * N-1 empty cells, a cell with rowspan N leaves an empty cell at the same column in the next N-1 rows.
	 *
	 * @param DOMNode[] $rows    <tr> elements in display order.
	 * @param callable  $convert Cell converter.
	 * @param bool      $linear  Set to true if a cell holds block content that needs paragraph output.
	 * @return array<int, array<int, array{0: string, 1: DOMElement|null}>>
	 */
	private static function grid( array $rows, callable $convert, &$linear ) {
		$linear  = false;
		$grid    = array();
		$pending = array(); // Column => number of following rows still covered by a rowspan.
		foreach ( $rows as $row ) {
			$grid[] = self::row_cells( $row, $convert, $pending, $linear );
		}
		return $grid;
	}

	/**
	 * Cells of one row, including the empty cells for spans.
	 *
	 * @param DOMNode        $row     <tr> element.
	 * @param callable       $convert Cell converter.
	 * @param array<int,int> $pending Column => following rows still covered by a rowspan (updated).
	 * @param bool           $linear  Set to true if a cell holds block content (updated).
	 * @return array<int, array{0: string, 1: DOMElement|null}>
	 */
	private static function row_cells( DOMNode $row, callable $convert, array &$pending, &$linear ) {
		$line = array();
		$col  = 0;
		foreach ( $row->childNodes as $cell ) {
			if ( ! in_array( strtolower( $cell->nodeName ), array( 'td', 'th' ), true ) ) {
				continue;
			}
			/**
			 * Cell nodes are always elements here.
			 *
			 * @var DOMElement $cell
			 */
			if ( $col >= self::MAX_COLUMNS ) {
				break;
			}
			// Columns covered by a rowspan from above come first.
			self::fill_pending( $line, $col, $pending );
			$linear = $linear || self::has_block_content( $cell );
			self::add_cell( $line, $col, $pending, $cell, $convert( $cell ) );
		}
		// Trailing columns still covered by a rowspan.
		self::fill_pending( $line, $col, $pending );
		return $line;
	}

	/**
	 * Appends a cell, followed by empty cells for its colspan, and registers its rowspan.
	 *
	 * @param array          $line    Row cells (updated).
	 * @param int            $col     Next column (updated).
	 * @param array<int,int> $pending Column => following rows still covered (updated).
	 * @param DOMElement     $cell    Cell.
	 * @param string         $text    Converted cell content.
	 */
	private static function add_cell( array &$line, &$col, array &$pending, DOMElement $cell, $text ) {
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

	/**
	 * Appends empty cells for the columns at $col that a rowspan from above still covers.
	 *
	 * @param array          $line    Row cells (updated).
	 * @param int            $col     Next column (updated).
	 * @param array<int,int> $pending Column => following rows still covered (updated).
	 */
	private static function fill_pending( array &$line, &$col, array &$pending ) {
		while ( ( $pending[ $col ] ?? 0 ) > 0 ) {
			$line[] = array( '', null );
			--$pending[ $col ];
			++$col;
		}
	}

	/**
	 * Whether a cell holds block content that a pipe table cannot hold.
	 *
	 * @param DOMElement $cell Cell.
	 * @return bool
	 */
	private static function has_block_content( DOMElement $cell ) {
		foreach ( self::LINEAR_TAGS as $tag ) {
			if ( $cell->getElementsByTagName( $tag )->length ) {
				return true;
			}
		}
		return false;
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
