# Markdown Web Bridge

WordPress plugin that serves posts, pages and archives as Markdown, for Markdown browsers like [bonBon](https://github.com/scripting/bonBon) (`bon://` links) and AI agents. No settings, no dependencies.

## How it works

A page is returned as `text/markdown` when the request

- sends `Accept: text/markdown` (bonBon does this; it rewrites `bon://host/path` to `http://host/path`),
- ends in `.md`: `https://example.com/my-post.md`, or
- has `?format=markdown`.

```sh
curl -H 'Accept: text/markdown' https://example.com/my-post/
```

```markdown
---
title: "My post"
author: "admin"
pubDate: "2026-11-26T10:00:00+00:00"
description: "First 200 characters of the excerpt…"
link: "https://example.com/my-post/"
categories: ["News"]
tags: ["markdown"]
image: "https://example.com/wp-content/uploads/cover.jpg"
---

Post content as Markdown…
```

## Features

- **Posts and pages**: YAML front matter (`title`, `author`, `pubDate`, `description`, `link`, `categories`, `tags`, `image`) plus converted content.
- **Home, archives, categories, tags, search**: list of posts with links and "newer / older" pagination.
- **Comments**: approved comments as a section under the post.
- **Converter** (no library): headings, paragraphs, links, images, nested lists, quotes, code blocks with language (`language-x` / `lang-x` on `<pre>` or `<code>`), tables (`colspan`/`rowspan`, column alignment, empty header row for tables without `<th>`, layout tables with headings/code/nested tables as paragraphs), strikethrough, figure captions, bare-URL embeds and iframes as links, lazy-loaded images (`data-src`/`srcset`), `<picture>`, `<video>`/`<audio>` as links, definition lists, `<details>`, sectioning blocks (`section`, `article`, `header`, …), table captions, `<kbd>`/`<q>`/`<cite>`, `<object>`/`<embed>` as links, `<sup>`/`<sub>`, link/image titles, code containing backticks (longer fences). Relative URLs are made absolute.
- **`/llms.txt`**: site description and the 50 latest public posts and pages, linked to their `.md` variant. Filters: `wpmd_llms_post_types` (type => heading) and `wpmd_llms_limit`.
- **Discovery**: `<link rel="alternate" type="text/markdown">` in the head, optional "Open in bonBon" (`bon://`) link under single posts.
- **Caching**: per-post transient, invalidated on post and comment changes; `ETag` with `304`; `Cache-Control: no-cache` on Markdown responses.

Only published posts without a password are served. Private posts, drafts and password-protected posts are never included.

## Installation

1. Copy the `markdown-web-bridge` folder to `wp-content/plugins/`.
2. Activate it.
3. Open a post in bonBon: `bon://example.com/my-post/`.

Requires WordPress 6.0+, PHP 8.0+ and the `mbstring` extension. With a page cache or CDN, make sure it does not ignore `Accept` for HTML pages, or use the `.md` URL.

## Customization

```php
// Hide the "Open in bonBon" link under single posts.
add_filter( 'wpmd_show_bon_link', '__return_false' );

// Add or remove front matter fields (field => string|string[]; empty values are omitted).
add_filter( 'wpmd_front_matter', function ( $fields, $post ) {
	unset( $fields['author'] );
	$fields['lang'] = get_locale();
	return $fields;
}, 10, 2 );

// Adjust the rendered HTML before it is converted to Markdown.
add_filter( 'wpmd_html', fn( $html, $post ) => preg_replace( '#<aside.*?</aside>#s', '', $html ), 10, 2 );

// Cache lifetime in seconds (default: 1 day for posts, 1 hour for lists); <= 0 disables caching. $post is null for lists.
add_filter( 'wpmd_cache_ttl', fn( $ttl, $post ) => $post ? 3600 : 300, 10, 2 );

// Serve only these post types as Markdown (default: all).
add_filter( 'wpmd_post_types', fn() => array( 'post', 'page' ) );

// /llms.txt: sections (post type => heading) and entries per section.
add_filter( 'wpmd_llms_post_types', fn() => array( 'post' => 'Articles' ) );
add_filter( 'wpmd_llms_limit', fn() => 20 );
```

## Development

```sh
php tests/test-converter.php   # self-test for the HTML → Markdown converter, no WordPress needed

cd tests/e2e && npm install
npm test                       # Vitest: HTTP tests, PHP integration tests with coverage, Plugin Check (PCP)
npm run lint                   # ESLint
npm run format                 # Prettier
```

`npm test` also runs `tests/integration.php` through WP-CLI with [pcov](https://github.com/krakjoe/pcov) (needs the `pcov` PHP extension) and fails below 95 % line coverage (`WPMD_MIN_COVERAGE`). The test creates posts, comments and terms and removes them afterwards. Only the `exit;` in `wpmd_exit()` stays uncovered; the `wpmd_exit` filter exists so tests can run the response paths without ending the process.

The e2e tests read `WP_BASE_URL` (default `http://localhost/wp`), `WP_PATH` (WordPress path for WP-CLI, default `/home/latz/www/wp`) and `WP_PLUGIN` (default `markdown-web-bridge`). The PCP test needs WP-CLI and the Plugin Check plugin active on that site.

Mutation tests ([Infection](https://infection.github.io/), the PHP counterpart of StrykerJS, which only mutates JS/TS) cover all of `inc/`:

```sh
cd tests/mutation && composer install
composer test      # PHPUnit 12 + WordPress test library (needs pcov and a MySQL test database)
composer mutate    # Infection, fails below 95 % MSI (~7 min with 4 threads)
```

`inc/converter/converter.php` (`WPMD_Converter`) is tested without WordPress internals; the WordPress-facing classes (`WPMD_Request`, `WPMD_Cache`, `WPMD_Builder`, `WPMD_Responder`, `WPMD_Frontend`) run against the WordPress test library ([wp-phpunit](https://github.com/wp-phpunit/wp-phpunit), PHPUnit 12 without `WP_UnitTestCase`, which only supports PHPUnit 9). Every test runs in a DB transaction that is rolled back. Database settings: `WPMD_TEST_DB_NAME` (default `hx29_wptests`), `WPMD_TEST_DB_USER`, `WPMD_TEST_DB_PASSWORD`, `WPMD_TEST_DB_HOST`, core path `WP_CORE_DIR`. Tables use the prefix `wpmdt_` (`wpmdt<n>_` per Infection thread), so other tables in that database stay untouched.

Infection only mutates classes and methods, not plain global functions, which is why the logic lives in classes (`markdown-web-bridge.php` only registers hooks; `wpmd_html_to_md()` is a thin wrapper). Equivalent mutants (for example `strtolower()` on DOM node names, `header()` calls that cannot be checked on the CLI) are excluded in `infection.json5`; the HTTP tests in `tests/e2e` cover the headers.

Layout: `markdown-web-bridge.php` (hook registration), `inc/http/request.php` (suffix/`format`/`Accept` detection), `inc/markdown/cache.php` (keys, versioned invalidation, flush hooks), `inc/markdown/builder.php` (Markdown for posts and lists), `inc/http/responder.php` (responses, `/llms.txt`), `inc/http/frontend.php` (`<head>` alternate and `bon://` link), `inc/converter/url.php` (relative → absolute URLs), `inc/converter/converter.php` (HTML → Markdown dispatcher) with `inc/converter/inline-tags.php` (emphasis, code, links), `inc/converter/block-tags.php` (headings, paragraphs, quotes, containers), `inc/converter/blocks.php` (code blocks, lists), `inc/converter/table.php` (tables), `inc/converter/media.php` (images, embeds) and `inc/converter/inline.php` (escaping, code spans, titles), `infection.json5`, `uninstall.php` (removes `wpmd_*` transients), `tests/` (PHP self-test and `tests/e2e` Vitest suite), `readme.txt` (WordPress.org), `CHANGELOG.md`.

## License

GPL-2.0-or-later
