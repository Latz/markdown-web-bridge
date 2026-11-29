<?php
/**
 * Sends Markdown responses: negotiated posts/lists and /llms.txt.
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends Markdown responses: negotiated posts/lists and /llms.txt.
 */
final class WPMD_Responder {

	/**
	 * Ends the request after a Markdown response. Can be disabled via the `wpmd_exit` filter (tests only).
	 */
	public static function exit() {
		if ( apply_filters( 'wpmd_exit', true ) ) {
			exit;
		}
	}

	/**
	 * Answers Markdown requests for published, unprotected single posts.
	 *
	 * @listens template_redirect
	 */
	public static function serve() {
		// Feeds, robots.txt and 404s are never negotiated.
		if ( is_feed() || is_robots() || is_404() ) {
			return;
		}
		// The same URL may serve HTML or Markdown depending on the Accept header. Send Vary on HTML responses too,
		// otherwise a page cache/CDN could hand the cached HTML to a Markdown client (or vice versa).
		header( 'Vary: Accept', false );
		if ( ! WPMD_Request::wants_markdown() ) {
			return;
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			// Never expose drafts, private posts or password-protected content; fall back to the normal HTML response.
			if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || post_password_required( $post ) ) {
				return;
			}
			/**
			 * Filters which post types are served as Markdown. Return an array of post type names to restrict;
			 * the default (null) allows every type.
			 *
			 * @param string[]|null $post_types Allowed post types or null for all.
			 * @param WP_Post       $post        Requested post.
			 */
			$allowed_post_types = apply_filters( 'wpmd_post_types', null, $post );
			if ( is_array( $allowed_post_types ) && ! in_array( $post->post_type, $allowed_post_types, true ) ) {
				return;
			}
			$markdown    = WPMD_Builder::build( $post );
			$dated_posts = array( $post );
		} else {
			// Home, archives, search: a list of links instead of a single post.
			$markdown    = WPMD_Builder::build_list();
			$dated_posts = $GLOBALS['wp_query']->posts;
		}
		// The ETag is the content hash, so unchanged Markdown can be answered with 304.
		$markdown_hash = md5( $markdown );
		header( 'ETag: "' . $markdown_hash . '"' );
		// Modification date of the newest post shown (cache hint for crawlers; revalidation still uses the ETag).
		$last_modified = WPMD_Builder::last_modified( $dated_posts );
		if ( '' !== $last_modified ) {
			header( 'Last-Modified: ' . $last_modified );
		}
		// The Markdown variant duplicates the HTML page: keep it out of search indexes and point to the HTML as canonical.
		header( 'X-Robots-Tag: noindex' );
		$canonical_url = is_singular() ? get_permalink( $post ) : get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ) );
		header( 'Link: <' . esc_url_raw( $canonical_url ) . '>; rel="canonical"' );
		// Shared caches (page cache/CDN) should serve Markdown only after revalidation, not blindly to browsers.
		header( 'Cache-Control: no-cache' );
		// Conditional request: the client already has this exact version → 304 without a body.
		if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && str_contains( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ), $markdown_hash ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Hash comparison; tolerates the W/ prefix and -gzip suffix added by proxies/mod_deflate.
			status_header( 304 );
			self::exit();
			return;
		}
		header( 'Content-Type: text/markdown; charset=utf-8' );
		echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput -- Markdown, not HTML.
		self::exit();
	}

	/**
	 * Serves /llms.txt: description and list of the latest posts (public only).
	 *
	 * @listens init
	 */
	public static function llms_txt() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? strtok( wp_unslash( $_SERVER['REQUEST_URI'] ), '?' ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		// Cheap pre-check before home_url()/wp_parse_url() run on every request.
		if ( ! str_ends_with( $request_uri, '/llms.txt' ) || wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH ) !== $request_uri ) {
			return;
		}
		// Post types to list (type => section heading) and the maximum number of entries per type.
		$post_types = apply_filters(
			'wpmd_llms_post_types',
			array(
				'post' => 'Posts',
				'page' => 'Pages',
			)
		);
		$limit      = (int) apply_filters( 'wpmd_llms_limit', 50 );
		$sections   = array();
		foreach ( $post_types as $post_type => $heading ) {
			$items = '';
			// Latest published entries without password protection; link to the Markdown variant.
			$recent_posts = get_posts(
				array(
					'post_type'              => $post_type,
					'numberposts'            => $limit,
					'has_password'           => false,
					'update_post_meta_cache' => false,
				)
			);
			foreach ( $recent_posts as $recent_post ) {
				$items .= '- [' . WPMD_Inline::one_line( html_entity_decode( get_the_title( $recent_post ), ENT_QUOTES, 'UTF-8' ) ) . '](' . WPMD_Frontend::markdown_url( $recent_post ) . ')' . "\n";
			}
			// Skip types without entries instead of printing an empty heading.
			if ( '' !== $items ) {
				$sections[] = '## ' . $heading . "\n\n" . $items;
			}
		}
		// llms.txt format: H1 site name, blockquote summary, then one link list per section.
		$markdown = '# ' . get_bloginfo( 'name' ) . "\n\n> " . get_bloginfo( 'description' ) . "\n\n" . implode( "\n", $sections );
		// WordPress would otherwise answer with 404 for this virtual file.
		status_header( 200 );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		// Crawlers poll this file often; let clients and shared caches reuse it for an hour.
		header( 'Cache-Control: public, max-age=3600' );
		echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput -- Markdown, not HTML.
		self::exit();
	}
}
