<?php
/**
 * Markdown cache: transient keys, versioned invalidation and flush hooks.
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Markdown cache: transient keys, versioned invalidation and flush hooks.
 */
final class WPMD_Cache {

	/**
	 * Transient key of a post's cached Markdown. Contains a global version, so bumping it invalidates all posts at once.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function cache_key( $post_id ) {
		return 'wpmd_' . (int) get_option( 'wpmd_version', 1 ) . '_' . $post_id;
	}

	/**
	 * Cache lifetime in seconds (filter `wpmd_cache_ttl`); <= 0 disables caching.
	 *
	 * @param WP_Post|null $post Post the Markdown belongs to.
	 * @return int
	 */
	public static function ttl( $post = null ) {
		/**
		 * Filters how long generated Markdown is cached, in seconds (default: one day).
		 *
		 * @param int          $ttl  Lifetime in seconds; <= 0 disables caching.
		 * @param WP_Post|null $post Post.
		 */
		return (int) apply_filters( 'wpmd_cache_ttl', DAY_IN_SECONDS, $post );
	}

	/**
	 * Stores Markdown in a transient for ttl() seconds (nothing if caching is disabled).
	 *
	 * @param string       $key      Transient key.
	 * @param string       $markdown Markdown.
	 * @param WP_Post|null $post     Post the Markdown belongs to.
	 */
	public static function store( $key, $markdown, $post = null ) {
		$ttl = self::ttl( $post );
		if ( $ttl > 0 ) {
			set_transient( $key, $markdown, $ttl );
		}
	}

	/**
	 * Takes the build lock of a cache key (MySQL named lock: atomic without an object cache, released by the server
	 * if the request dies). Waits up to 10 s for a build that is already running; after that the caller builds anyway.
	 * Databases without GET_LOCK() return NULL here: no lock, no waiting.
	 *
	 * @param string $key Transient key.
	 * @return string Lock name for unlock().
	 */
	public static function lock( $key ) {
		global $wpdb;
		$name           = md5( $wpdb->prefix . $key );
		$was_suppressed = $wpdb->suppress_errors( true );
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 10 )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $was_suppressed );
		return $name;
	}

	/**
	 * Releases a lock from lock().
	 *
	 * @param string $name Lock name ('' = nothing was locked).
	 */
	public static function unlock( $name ) {
		global $wpdb;
		if ( '' === $name ) {
			return;
		}
		$was_suppressed = $wpdb->suppress_errors( true );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $was_suppressed );
	}

	/**
	 * Invalidates the cached Markdown of ALL posts by bumping the key version. Old transients expire on their own.
	 * For changes that affect many posts at once: term names, author names, permalinks, site URL.
	 *
	 * @listens edited_term
	 * @listens delete_term
	 * @listens profile_update
	 * @listens update_option_permalink_structure
	 * @listens update_option_home
	 * @listens update_option_siteurl
	 * @listens update_option_blogname
	 * @listens update_option_blogdescription
	 */
	public static function flush_all() {
		update_option( 'wpmd_version', (int) get_option( 'wpmd_version', 1 ) + 1 );
	}

	/**
	 * Invalidate cache.
	 *
	 * @listens save_post
	 * @listens deleted_post
	 * @param int $post_id Post ID.
	 */
	public static function flush( $post_id ) {
		// Revisions and autosaves never have a cache entry of their own; their parent is flushed by its own save.
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		delete_transient( self::cache_key( $post_id ) );
	}

	/**
	 * Invalidate cache on comment changes.
	 *
	 * @listens comment_post
	 * @listens edit_comment
	 * @listens deleted_comment
	 * @listens transition_comment_status
	 * @param mixed ...$comment_hook_args Comment ID or (new status, old status, comment object).
	 */
	public static function flush_comment( ...$comment_hook_args ) {
		// transition_comment_status passes the comment object last; the other hooks pass a comment ID first.
		$comment = is_object( end( $comment_hook_args ) ) ? end( $comment_hook_args ) : get_comment( $comment_hook_args[0] );
		// The comment may already be gone (e.g. deleted); then there is nothing to flush.
		if ( $comment ) {
			self::flush( $comment->comment_post_ID );
		}
	}
}
