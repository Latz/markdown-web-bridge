<div align="center">

# Markdown Web Bridge

**Serve your WordPress site as Markdown, for Markdown browsers and AI agents.**

No settings. No dependencies. Drafts and private posts are never exposed.

![WordPress 6.0+](https://img.shields.io/badge/WordPress-6.0%2B-21759b?logo=wordpress&logoColor=white)
![PHP 8.0+](https://img.shields.io/badge/PHP-8.0%2B-777bb4?logo=php&logoColor=white)
![License GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)
![Plugin Check passing](https://img.shields.io/badge/Plugin%20Check-passing-brightgreen)

</div>

---

Markdown Web Bridge answers requests for posts, pages and archives with clean `text/markdown`: YAML front matter, converted content, comments. It is built for [bonBon](https://github.com/scripting/bonBon) (`bon://` links) and works just as well for LLM crawlers and any client that prefers Markdown over HTML.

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

# My post

Post content as Markdown…
```

## Three ways to ask for Markdown

| How | Example |
|---|---|
| `Accept` header | `Accept: text/markdown` (what bonBon sends, it rewrites `bon://host/path` to `http://host/path`) |
| `.md` suffix | `https://example.com/my-post.md` |
| Query parameter | `https://example.com/my-post/?format=markdown` |

Browsers keep getting HTML: wildcards in `Accept` are ignored, and `text/markdown` must rank at least as high as `text/html`.

## Features

- **Posts and pages** with front matter (`title`, `author`, `pubDate`, `description`, `link`, `categories`, `tags`, `image`) and the approved comments as a section underneath.
- **Home, archives, categories, tags and search** as a list of links with "newer / older" pagination.
- **`/llms.txt`** with the site description and the latest public posts and pages, linked to their `.md` variant.
- **Discovery**: `<link rel="alternate" type="text/markdown">` in the page head and an optional "Open in bonBon" link under single posts.
- **A real HTML → Markdown converter**, written for this plugin (no library):
  - headings, paragraphs, links, images, quotes, nested and numbered lists, task lists, definition lists, `<details>`
  - code blocks with language (`language-x` / `lang-x`), inline code, and fences that grow around backticks in the code
  - tables with `colspan` / `rowspan`, column alignment, captions and `<tfoot>`; layout tables with block content become paragraphs
  - lazy-loaded images (`data-src`, `srcset`), `<picture>`, `<video>` / `<audio>` / `<iframe>` / `<object>` as links
  - relative URLs are made absolute; `javascript:` and `vbscript:` links are never emitted
- **HTTP done right**: `ETag` with `304`, `Last-Modified`, `Vary: Accept`, `X-Robots-Tag: noindex` and a canonical `Link` header on Markdown responses.

## Safe by default

- Only **published posts without a password** are served. Drafts, private and password-protected posts fall back to the normal HTML response and never show up in lists.
- Text that visitors control (comment text and author, search terms, titles) is escaped, so a comment like `[click](javascript:…)` cannot become a link.
- No external requests, no personal data stored.

## Fast by default

- Generated Markdown is cached per post (transient) and invalidated when the post or its comments change. Term, author, permalink and site-title changes bump a version and invalidate everything.
- A cold cache is protected against stampedes: concurrent requests for the same post wait for one build instead of all rendering it.
- The content is rendered once per build, lists are rendered on the fly (search terms would otherwise create unbounded cache entries), and pathological HTML (span bombs, thousands of nesting levels) stays cheap.

## Installation

1. Download the release zip, or build it yourself with `make dist` (creates `dist/markdown-web-bridge-<version>.zip`).
2. Upload `markdown-web-bridge` to `wp-content/plugins/` and activate it.
3. Open a post in bonBon: `bon://example.com/my-post/`.

Requires WordPress 6.0+, PHP 8.0+ and the `mbstring` extension. With a page cache or CDN, make sure it does not ignore `Accept` for HTML pages, or hand out the `.md` URL instead.

## Customization

| Filter | Purpose |
|---|---|
| `wpmd_front_matter` | Add, change or remove front matter fields (`$fields`, `$post`) |
| `wpmd_html` | Change the rendered HTML before it is converted (`$html`, `$post`) |
| `wpmd_cache_ttl` | Cache lifetime in seconds, default one day; `<= 0` disables caching (`$ttl`, `$post`) |
| `wpmd_post_types` | Restrict which post types are served; default `null` = all |
| `wpmd_llms_post_types` | `/llms.txt` sections as `post type => heading` |
| `wpmd_llms_limit` | Entries per `/llms.txt` section, default 50 |
| `wpmd_show_bon_link` | Show the "Open in bonBon" link, default `true` |

```php
// Hide the "Open in bonBon" link.
add_filter( 'wpmd_show_bon_link', '__return_false' );

// Add or remove front matter fields (field => string|string[]; empty values are omitted).
add_filter( 'wpmd_front_matter', function ( $fields, $post ) {
	unset( $fields['author'] );
	$fields['lang'] = get_locale();
	return $fields;
}, 10, 2 );

// Strip sidebars before conversion.
add_filter( 'wpmd_html', fn( $html, $post ) => preg_replace( '#<aside.*?</aside>#s', '', $html ), 10, 2 );

// Cache posts for an hour.
add_filter( 'wpmd_cache_ttl', fn() => HOUR_IN_SECONDS );

// Serve only posts and pages; list them under "Articles" in /llms.txt, 20 each.
add_filter( 'wpmd_post_types', fn() => array( 'post', 'page' ) );
add_filter( 'wpmd_llms_post_types', fn() => array( 'post' => 'Articles' ) );
add_filter( 'wpmd_llms_limit', fn() => 20 );
```

## Project layout

```
markdown-web-bridge.php   hook registration
uninstall.php             removes wpmd_* transients (every site of a network)
inc/
├── converter/            HTML → Markdown (no WordPress dependency except wp_parse_url)
│   ├── converter.php       dispatcher: text, special elements, children
│   ├── inline-tags.php     emphasis, code, quotes, links, sup/sub
│   ├── block-tags.php      headings, paragraphs, quotes, definitions, containers
│   ├── blocks.php          code blocks, lists
│   ├── table.php           tables
│   ├── media.php           images, embeds
│   ├── inline.php          escaping, code spans, titles
│   └── url.php             relative → absolute URLs
├── http/                 request and response
│   ├── request.php         .md suffix, ?format, Accept negotiation
│   ├── responder.php       Markdown responses, /llms.txt
│   └── frontend.php        <head> alternate link, bon:// link
└── markdown/             building and caching
    ├── builder.php         Markdown for posts and lists
    └── cache.php           keys, versioned invalidation, build lock
tests/                    self-test, integration test, PHPUnit (for Infection), e2e
```

## Development

```sh
make test                      # HTML → Markdown self-test, no WordPress needed
make dist                      # WordPress.org release in dist/ (checks Stable tag = Version)
```

**Integration and end-to-end tests** (Vitest, WP-CLI, [Plugin Check](https://wordpress.org/plugins/plugin-check/)):

```sh
cd tests/e2e && npm install
npm test                       # HTTP tests, PHP integration tests with coverage, Plugin Check
npm run lint && npm run format:check
```

`npm test` runs `tests/integration.php` through WP-CLI with [pcov](https://github.com/krakjoe/pcov) and fails below 95 % line coverage (`WPMD_MIN_COVERAGE`). The test creates posts, comments and terms and removes them afterwards. Configuration through environment variables: `WP_BASE_URL` (default `http://localhost/wp`), `WP_PATH` (WordPress path for WP-CLI) and `WP_PLUGIN` (default `markdown-web-bridge`).

**Mutation tests** with [Infection](https://infection.github.io/), covering all of `inc/`:

```sh
cd tests/mutation && composer install
composer test                  # PHPUnit 12 + WordPress test library (needs pcov and a MySQL test database)
composer mutate                # Infection, fails below 95 % MSI
```

The WordPress-facing classes run against the [wp-phpunit](https://github.com/wp-phpunit/wp-phpunit) test library inside a rolled-back DB transaction per test. Database settings: `WPMD_TEST_DB_NAME`, `WPMD_TEST_DB_USER`, `WPMD_TEST_DB_PASSWORD`, `WPMD_TEST_DB_HOST`; core path `WP_CORE_DIR`. Tables use the prefix `wpmdt_`, so other tables in that database stay untouched. Infection only mutates classes, which is why the logic lives in classes and `markdown-web-bridge.php` just registers hooks. Equivalent mutants are excluded in `infection.json5`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

GPL-2.0-or-later
