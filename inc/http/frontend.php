<?php
/**
 * Frontend pieces for HTML pages: Markdown alternate link and bon:// link.
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Frontend pieces for HTML pages: Markdown alternate link and bon:// link.
 */
final class WPMD_Frontend {

	/**
	 * URL of the Markdown variant of a post: "/slug.md" for pretty permalinks, "?format=markdown" for plain ones.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function markdown_url( WP_Post $post ) {
		$permalink = get_permalink( $post );
		return str_contains( $permalink, '?' ) ? add_query_arg( 'format', 'markdown', $permalink ) : untrailingslashit( $permalink ) . '.md';
	}

	/**
	 * Markdown alternate link in <head> (bonBon fallback for HTML responses).
	 *
	 * @listens wp_head
	 */
	public static function head_link() {
		// Advertise the Markdown version of single posts/pages to crawlers and Markdown browsers.
		if ( is_singular() ) {
			printf( '<link rel="alternate" type="text/markdown" href="%s">' . "\n", esc_url( add_query_arg( 'format', 'markdown', get_permalink() ) ) );
		}
	}

	/**
	 * Appends a bon:// link to single posts.
	 *
	 * @listens the_content
	 * @param string $content Content.
	 * @return string
	 */
	public static function bon_link( $content ) {
		// Only for the main post content on single views, and only if not disabled via the filter.
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || ! apply_filters( 'wpmd_show_bon_link', true ) ) {
			return $content;
		}
		// Replace "https://" / "http://" with the bon:// scheme.
		$bon_url = 'bon://' . preg_replace( '#^https?://#', '', get_permalink() );
		return $content . sprintf(
			'<p class="wpmd-bon"><a href="%s">%s</a></p>',
			esc_url( $bon_url, array( 'bon' ) ),
			esc_html__( 'Open in bonBon', 'markdown-web-bridge' )
		);
	}
}
