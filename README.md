<div align="center">

# Markdown Web Bridge

**Serve your WordPress site as Markdown, for Markdown browsers and AI agents.**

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

| How             | Example                                                                                          |
| --------------- | ------------------------------------------------------------------------------------------------ |
| `Accept` header | `Accept: text/markdown` (what bonBon sends, it rewrites `bon://host/path` to `http://host/path`) |
| `.md` suffix    | `https://example.com/my-post.md`                                                                 |
| Query parameter | `https://example.com/my-post/?format=markdown`                                                   |

Browsers keep getting HTML: wildcards in `Accept` are ignored, and `text/markdown` must rank at least as high as `text/html`.

## Installation

1. Download the release zip, or build it yourself with `make dist` (creates `dist/markdown-web-bridge-<version>.zip`).
2. Upload `markdown-web-bridge` to `wp-content/plugins/` and activate it.
3. Open a post in bonBon: `bon://example.com/my-post/`.

Requires WordPress 6.0+, PHP 8.0+ and the `mbstring` extension. With a page cache or CDN, make sure it does not ignore `Accept` for HTML pages, or hand out the `.md` URL instead.

## Customization

| Filter                 | Purpose                                                                               |
| ---------------------- | ------------------------------------------------------------------------------------- |
| `wpmd_front_matter`    | Add, change or remove front matter fields (`$fields`, `$post`)                        |
| `wpmd_html`            | Change the rendered HTML before it is converted (`$html`, `$post`)                    |
| `wpmd_cache_ttl`       | Cache lifetime in seconds, default one day; `<= 0` disables caching (`$ttl`, `$post`) |
| `wpmd_post_types`      | Restrict which post types are served; default `null` = all                            |
| `wpmd_llms_post_types` | `/llms.txt` sections as `post type => heading`                                        |
| `wpmd_llms_limit`      | Entries per `/llms.txt` section, default 50                                           |
| `wpmd_show_bon_link`   | Show the "Open in bonBon" link, default `true`                                        |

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

# 

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

GPL-2.0-or-later
