=== Markdown Web Bridge ===
Contributors: latz
Tags: markdown, llms-txt, content-negotiation, ai, bonbon
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Serves your posts, pages and archives as Markdown especially for bonBon browser (bon://). AI agents will love the format, too.

== Description ==

Markdown Web Bridge makes your WordPress site readable as Markdown, with no configuration. It is built for the [bonBon browser](https://github.com/scripting/bonBon) (including `bon://` links).

A page is returned as Markdown when the request

* sends an `Accept: text/markdown` header (this is what bonBon does),
* ends in `.md`, for example `https://example.com/my-post.md`, or
* has `?format=markdown` in the URL.

**What you get**

* **Posts and pages** as Markdown with YAML front matter: `title`, `author`, `pubDate`, `description`, `link`, plus `categories`, `tags` and `image` when present.
* **Home page, archives, categories, tags and search** as a Markdown list of posts with links and "newer / older" pagination links.
* **Approved comments** as a "Comments" section under the post.
* **Headings, paragraphs, links, images, lists (also nested), quotes, code blocks with language, tables (colspan/rowspan, alignment, layout tables as paragraphs), strikethrough, captions, embeds, lazy-loaded images, `<picture>`, video/audio, definition lists, `<details>`, sup/sub and link/image titles** are converted. Relative URLs are made absolute.
* **`/llms.txt`** with the site description and the 50 latest public posts and pages, linked to their `.md` variant. Filters: `wpmd_llms_post_types` (type => heading) and `wpmd_llms_limit`.
* **`<link rel="alternate" type="text/markdown">`** in the page head, so clients can discover the Markdown version.
* **"Open in bonBon" link** (`bon://`) under single posts. Disable it with `add_filter( 'wpmd_show_bon_link', '__return_false' );`.
* **Caching**: generated Markdown is cached per post and refreshed when a post or its comments change. Responses carry an `ETag` and answer `If-None-Match` with `304`.

Only published posts without a password are served as Markdown. Private posts, drafts and password-protected posts are never included in the Markdown output or in lists.

The plugin has no settings page and no dependencies.

== Installation ==

1. Upload the `markdown-web-bridge` folder to `/wp-content/plugins/`, or install the plugin from the Plugins screen.
2. Activate the plugin.
3. Open any post in bonBon (`bon://example.com/my-post/`) or request it with `curl -H 'Accept: text/markdown' https://example.com/my-post/`.

No configuration is needed. If you use a page cache or CDN, make sure it does not ignore the `Accept` header for HTML pages, or use the `.md` URL instead.

== Frequently Asked Questions ==

= What is bonBon? =

bonBon is a desktop browser for Markdown pages. It opens `bon://` links by rewriting them to `http://` and asking the server for `text/markdown`.

= Does it work without bonBon? =

Yes. Any client can use the `Accept` header, the `.md` suffix or `?format=markdown`.

= Why does bonBon show HTML for my home page? =

Make sure the plugin is active on the site you are opening. The home page, archives and search are served as Markdown lists since version 0.1.0.

= Are private or password-protected posts exposed? =

No. Only published posts without a password are returned as Markdown.

= How do I hide the "Open in bonBon" link? =

Add `add_filter( 'wpmd_show_bon_link', '__return_false' );` to your theme's `functions.php` or a small plugin.

= Where is the cache stored? =

As transients (`wpmd_{version}_{post_id}`), posts only; archive/search lists are rendered on every request. Posts are flushed when saved or commented on; term, author, permalink, site URL and site title changes bump the version and invalidate everything. The lifetime is filterable via `wpmd_cache_ttl`. Everything is removed when you delete the plugin (on every site of a multisite network).

= Which filters are available? =

`wpmd_front_matter` (fields, post), `wpmd_html` (HTML before conversion, post), `wpmd_cache_ttl` (seconds, post), `wpmd_post_types` (restrict served post types), `wpmd_llms_post_types`, `wpmd_llms_limit`, `wpmd_show_bon_link` and `wpmd_exit` (tests only). Examples are in the GitHub README.

= Does the plugin send data anywhere? =

No. It makes no external requests and stores no personal data.

== Changelog ==

= 0.1.0 =
* Posts, pages, home page, archives, categories, tags and search are served as Markdown (`Accept: text/markdown`, `.md` suffix or `?format=markdown`).
* Post title as H1 heading below the YAML front matter.
* YAML front matter with `title`, `author`, `pubDate`, `description` (max. 200 characters), `link`, `categories`, `tags` and `image`.
* HTML to Markdown converter without dependencies: headings, paragraphs, links, images, nested lists, quotes, code blocks with language, tables, strikethrough, figure captions, embeds, relative URLs made absolute.
* Approved comments as a section under the post.
* `/llms.txt` with the latest posts.
* `<link rel="alternate" type="text/markdown">` in the head and an optional `bon://` link under single posts.
* Per-post transient cache, `ETag` / `304` support, `Cache-Control: no-cache` on Markdown responses.
* `uninstall.php` removes all cached Markdown.

== Upgrade Notice ==

= 0.1.0 =
First release.
