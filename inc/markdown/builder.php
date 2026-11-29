<?php
/**
 * Builds the Markdown for single posts and for home/archive/search lists.
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the Markdown for single posts and for home/archive/search lists.
 */
final class WPMD_Builder {

	/**
	 * Term names of a post as a list (empty if the taxonomy doesn't exist for the post type).
	 *
	 * @param WP_Post $post     Post.
	 * @param string  $taxonomy Taxonomy.
	 * @return string[]
	 */
	public static function term_names( WP_Post $post, $taxonomy ) {
		// Returns a WP_Error for unknown taxonomies, hence the is_array() check below.
		// get_the_terms() reads the term cache primed by the main query (wp_get_post_terms() queries every time); false if the post has none.
		$terms = get_the_terms( $post, $taxonomy );
		return is_array( $terms ) ? array_values( wp_list_pluck( $terms, 'name' ) ) : array();
	}

	/**
	 * Approved comments as a Markdown section ("" if none).
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function comments( WP_Post $post ) {
		$comments_markdown = '';
		// Only approved comments, oldest first; at most 100 so a heavily commented post stays cheap (ponytail: no paging, raise via a filter if needed).
		$comments = get_comments(
			array(
				'post_id' => $post->ID,
				'status'  => 'approve',
				'order'   => 'ASC',
				'number'  => 100,
			)
		);
		foreach ( $comments as $comment ) {
			// Strip HTML from the comment body; it is rendered as a plain-text blockquote. Anyone can comment, so every line is
			// escaped: "[x](javascript:…)" must not become a link.
			$comment_lines = array_map(
				fn( $line ) => '> ' . WPMD_Inline::escape_text( $line, true ),
				preg_split( '/\R/', trim( wp_strip_all_tags( $comment->comment_content ) ) )
			);
			// Format: "**Author** (date):" followed by the quoted text.
			$comments_markdown .= '**' . WPMD_Inline::one_line( $comment->comment_author ) . '** (' . mysql2date( 'Y-m-d', $comment->comment_date ) . "):\n" . implode( "\n", $comment_lines ) . "\n\n";
		}
		// No comments → no heading at all.
		return '' === $comments_markdown ? '' : "\n## " . __( 'Comments', 'markdown-web-bridge' ) . "\n\n" . rtrim( $comments_markdown ) . "\n";
	}

	/**
	 * Builds the Markdown (front matter + content) for a post, cached via transient.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function build( WP_Post $post ) {
		// One transient per post; invalidated by flush() / flush_comment().
		$transient_key   = WPMD_Cache::cache_key( $post->ID );
		$cached_markdown = get_transient( $transient_key );
		// get_transient() returns false on a miss, so only a string counts as a hit.
		if ( is_string( $cached_markdown ) ) {
			return $cached_markdown;
		}
		// One build per post at a time: concurrent requests (crawler burst, cold cache after flush_all) wait here and then find the transient filled.
		// Without caching there is nothing to wait for.
		$lock            = WPMD_Cache::ttl( $post ) > 0 ? WPMD_Cache::lock( $transient_key ) : '';
		$cached_markdown = get_transient( $transient_key );
		if ( is_string( $cached_markdown ) ) {
			WPMD_Cache::unlock( $lock );
			return $cached_markdown;
		}
		$markdown = self::render( $post );
		WPMD_Cache::store( $transient_key, $markdown, $post );
		WPMD_Cache::unlock( $lock );
		return $markdown;
	}

	/**
	 * Builds the Markdown (front matter + content + comments) for a post, uncached.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function render( WP_Post $post ) {
		// Render the content like the theme would (shortcodes, blocks, autop), then convert to Markdown.
		$post_html = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		/**
		 * Filters the rendered HTML right before it is converted to Markdown.
		 *
		 * @param string  $post_html Rendered post content.
		 * @param WP_Post $post      Post.
		 */
		$post_html = apply_filters( 'wpmd_html', $post_html, $post );
		// Description: manual excerpt, else the rendered content (get_the_excerpt() would render it a second time); no HTML, whitespace collapsed.
		$description = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( '' !== $post->post_excerpt ? $post->post_excerpt : $post_html ) ) );
		// YAML front matter fields; empty values are skipped when writing.
		$front_matter = array(
			'title'       => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			'author'      => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'pubDate'     => get_post_time( 'c', true, $post ),
			// Truncate to 200 characters (multibyte-safe) with an ellipsis.
			'description' => mb_strimwidth( $description, 0, 200, '…' ),
			'link'        => get_permalink( $post ),
			'categories'  => self::term_names( $post, 'category' ),
			'tags'        => self::term_names( $post, 'post_tag' ),
			// get_the_post_thumbnail_url() returns false without a featured image → cast to ''.
			'image'       => (string) get_the_post_thumbnail_url( $post, 'full' ),
		);
		/**
		 * Filters the front matter fields of a post's Markdown (field name => string|string[]; empty values are omitted).
		 *
		 * @param array   $front_matter Fields.
		 * @param WP_Post $post         Post.
		 */
		$front_matter = apply_filters( 'wpmd_front_matter', $front_matter, $post );
		// Opening front matter delimiter.
		$markdown = "---\n";
		foreach ( $front_matter as $field_name => $field_value ) {
			// Omit empty fields (no tags, no image, ...).
			if ( array() === $field_value || '' === $field_value ) {
				continue;
			}
			// JSON arrays/strings are valid YAML.
			$markdown .= $field_name . ': ' . wp_json_encode( $field_value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n";
		}
		// Title as H1 (front matter is invisible in Markdown browsers); follows the filtered front matter title.
		$heading = isset( $front_matter['title'] ) && is_string( $front_matter['title'] ) && '' !== $front_matter['title'] ? '# ' . WPMD_Inline::one_line( $front_matter['title'] ) . "\n\n" : '';
		// Closing delimiter, title, body (permalink as base for relative links), then the comments section.
		$markdown .= "---\n\n" . $heading . WPMD_Converter::to_markdown( $post_html, get_permalink( $post ) ) . "\n" . self::comments( $post );
		return $markdown;
	}

	/**
	 * Markdown for home/archives/search (not cached: search terms would create unbounded transients, and rendering is cheaper than the lookup): posts of the main query + pagination links.
	 *
	 * @return string
	 */
	public static function build_list() {
		global $wp_query;
		// Document title as plain text (WordPress returns HTML entities).
		$page_title = html_entity_decode( wp_get_document_title(), ENT_QUOTES, 'UTF-8' );
		// Canonical URL of the current listing page.
		$page_link = get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ) );
		// Archive description (category/tag text); empty for home and search.
		$description = is_archive() ? trim( wp_strip_all_tags( get_the_archive_description() ) ) : '';
		// Front matter with title and link (and description if present).
		$markdown = "---\ntitle: " . wp_json_encode( $page_title, JSON_UNESCAPED_UNICODE ) . "\nlink: " . wp_json_encode( $page_link, JSON_UNESCAPED_SLASHES ) . "\n";
		if ( '' !== $description ) {
			$markdown .= 'description: ' . wp_json_encode( $description, JSON_UNESCAPED_UNICODE ) . "\n";
		}
		$markdown .= "---\n\n# " . WPMD_Inline::one_line( $page_title ) . "\n\n" . ( '' !== $description ? $description . "\n\n" : '' );
		// One bullet per post of the main query: "- [Title](permalink) – date".
		foreach ( $wp_query->posts as $listed_post ) {
			// Skip non-public and password-protected posts.
			if ( 'publish' !== $listed_post->post_status || post_password_required( $listed_post ) ) {
				continue;
			}
			$markdown .= '- [' . WPMD_Inline::one_line( html_entity_decode( get_the_title( $listed_post ), ENT_QUOTES, 'UTF-8' ) ) . '](' . get_permalink( $listed_post ) . ') – ' . get_the_date( 'Y-m-d', $listed_post ) . "\n";
		}
		// 'paged' is 0 on the first page, so clamp to 1.
		$current_page     = max( 1, (int) get_query_var( 'paged' ) );
		$pagination_links = array();
		// Not on the first page → link to the newer posts.
		if ( $current_page > 1 ) {
			$pagination_links[] = '[← ' . __( 'Newer', 'markdown-web-bridge' ) . '](' . get_pagenum_link( $current_page - 1 ) . ')';
		}
		// Not on the last page → link to the older posts.
		if ( $current_page < $wp_query->max_num_pages ) {
			$pagination_links[] = '[' . __( 'Older', 'markdown-web-bridge' ) . ' →](' . get_pagenum_link( $current_page + 1 ) . ')';
		}
		return $markdown . ( $pagination_links ? "\n" . implode( ' · ', $pagination_links ) . "\n" : '' );
	}

	/**
	 * Last-Modified header value for the newest of the given posts ('' if none has a date).
	 *
	 * @param WP_Post[] $posts Posts shown in the response.
	 * @return string HTTP date, e.g. "Tue, 03 Feb 2026 10:00:00 GMT".
	 */
	public static function last_modified( array $posts ) {
		$latest = 0;
		foreach ( $posts as $listed_post ) {
			$latest = max( $latest, (int) strtotime( $listed_post->post_modified_gmt . ' UTC' ) );
		}
		return $latest ? gmdate( 'D, d M Y H:i:s', $latest ) . ' GMT' : '';
	}
}
