<?php
/**
 * Plugin Name: Markdown Web Bridge
 * Description: Serves posts, pages and archives as Markdown (Accept: text/markdown, .md suffix, ?format=markdown) for Markdown browsers such as bonBon (bon://) and AI agents.
 * Version: 0.1.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: markdown-web-bridge
 */

defined( 'ABSPATH' ) || exit;

// Load order follows the dependencies: url → inline/media/blocks/table → inline-tags/block-tags → converter → request/cache/frontend → builder → responder.
// Folders: converter/ (HTML → Markdown), http/ (request, response, HTML page extras), markdown/ (building and caching).
foreach ( array( 'converter/url', 'converter/inline', 'converter/media', 'converter/blocks', 'converter/table', 'converter/inline-tags', 'converter/block-tags', 'converter/converter', 'http/request', 'markdown/cache', 'http/frontend', 'markdown/builder', 'http/responder' ) as $wpmd_module ) {
	require_once __DIR__ . '/inc/' . $wpmd_module . '.php';
}

add_action( 'plugins_loaded', array( 'WPMD_Request', 'strip_suffix' ) );
add_action( 'template_redirect', array( 'WPMD_Responder', 'serve' ), 0 );
add_action( 'save_post', array( 'WPMD_Cache', 'flush' ) );
add_action( 'deleted_post', array( 'WPMD_Cache', 'flush' ) );
add_action( 'comment_post', array( 'WPMD_Cache', 'flush_comment' ) );
add_action( 'edit_comment', array( 'WPMD_Cache', 'flush_comment' ) );
add_action( 'deleted_comment', array( 'WPMD_Cache', 'flush_comment' ) );
add_action( 'transition_comment_status', array( 'WPMD_Cache', 'flush_comment' ), 10, 3 );
// Changes that affect many posts at once: bump the cache version instead of deleting each transient.
foreach ( array( 'edited_term', 'delete_term', 'profile_update', 'update_option_permalink_structure', 'update_option_home', 'update_option_siteurl', 'update_option_blogname', 'update_option_blogdescription' ) as $wpmd_hook ) {
	add_action( $wpmd_hook, array( 'WPMD_Cache', 'flush_all' ) );
}
add_action( 'init', array( 'WPMD_Responder', 'llms_txt' ) );
add_action( 'wp_head', array( 'WPMD_Frontend', 'head_link' ) );
add_filter( 'the_content', array( 'WPMD_Frontend', 'bon_link' ) );
