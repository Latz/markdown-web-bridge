<?php
/**
 * Request detection: .md suffix, ?format=markdown and Accept negotiation.
 *
 * @package markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Request detection: .md suffix, ?format=markdown and Accept negotiation.
 */
final class WPMD_Request {

	/**
	 * Whether the current request was made via the .md suffix.
	 *
	 * @var bool
	 */
	public static $suffix = false;

	/**
	 * Strips a .md suffix from the request URI before WordPress routes.
	 *
	 * @listens plugins_loaded
	 */
	public static function strip_suffix() {
		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		// Path without the query string (strtok returns false for an empty string).
		$request_path = strtok( $request_uri, '?' );
		if ( is_string( $request_path ) && str_ends_with( $request_path, '.md' ) ) {
			// Remember the suffix request so wants_markdown() can answer later in the request.
			self::$suffix = true;
			// Rewrite "/post.md?x=1" to "/post?x=1": drop the 3-char suffix, keep the original query string.
			$_SERVER['REQUEST_URI'] = substr( $request_path, 0, -3 ) . substr( $request_uri, strlen( $request_path ) );
			// Otherwise WP would redirect /post to /post/ and lose the suffix.
			add_filter( 'redirect_canonical', '__return_false' );
		}
	}

	/**
	 * Checks whether Markdown was requested.
	 *
	 * @return bool
	 */
	public static function wants_markdown() {
		// 1) Explicit ".md" URL suffix.
		if ( self::$suffix ) {
			return true;
		}
		// 2) Explicit query parameter "?format=markdown".
		if ( isset( $_GET['format'] ) && 'markdown' === sanitize_key( wp_unslash( $_GET['format'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return true;
		}
		// 3) Content negotiation via "Accept: text/markdown".
		$accept_header = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
		return self::accepts_markdown( $accept_header );
	}

	/**
	 * Whether an Accept header prefers Markdown: text/markdown is acceptable (q > 0) and
	 * ranked at least as high as text/html. Wildcards are ignored so browsers keep getting HTML.
	 *
	 * @param string $accept_header Raw Accept header value.
	 * @return bool
	 */
	public static function accepts_markdown( $accept_header ) {
		$quality_by_type = array(
			'text/markdown' => 0.0,
			'text/html'     => 0.0,
		);
		foreach ( explode( ',', strtolower( $accept_header ) ) as $media_range ) {
			$parameters = array_map( 'trim', explode( ';', $media_range ) );
			$media_type = array_shift( $parameters );
			if ( ! isset( $quality_by_type[ $media_type ] ) ) {
				continue;
			}
			// Default quality is 1; an explicit q=... parameter overrides it.
			$quality = 1.0;
			foreach ( $parameters as $parameter ) {
				if ( str_starts_with( $parameter, 'q=' ) ) {
					$quality = (float) substr( $parameter, 2 );
				}
			}
			$quality_by_type[ $media_type ] = max( $quality_by_type[ $media_type ], $quality );
		}
		return $quality_by_type['text/markdown'] > 0 && $quality_by_type['text/markdown'] >= $quality_by_type['text/html'];
	}
}
