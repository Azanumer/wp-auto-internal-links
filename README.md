# WP Auto Internal Links

Automatically links keywords in your posts to your own pages — the internal-linking SEO work nobody has time to do by hand.

You define rules like `wordpress hosting | /hosting/` and every time a post is viewed, the first occurrence of each keyword becomes a link to that page. The post itself is never modified, so changing a rule updates every post instantly.

## Features

- **Keyword → URL rules** — one per line (`keyword | URL`), `#` comments supported, duplicate keywords ignored (first wins).
- **Same-site only** — external URLs are skipped, so a typo can never turn an internal link into an outbound one.
- **Longest keyword wins** — "wordpress hosting" is linked before plain "wordpress", so phrases never get half-linked.
- **Never breaks your markup** — replacements happen only in plain text: never inside an existing link, a heading (optional), or `<script>`, `<style>`, `<pre>`, `<code>`.
- **Caps** — max links per post (default 3) and max links per keyword (default 1), so pages never look spammy.
- **Case-insensitive by default** — "WordPress", "wordpress" and "WORDPRESS" all match; the original capitalisation is kept in the link text.
- **Filterable** — `wail_rules` lets code add or override rules without touching the settings page.

## Settings

**Settings → Auto Internal Links**: rules, max links per post, max links per keyword, case sensitivity, skip headings, open in new tab.

## Notes

- Linking happens on render (`the_content`, priority 12) on single posts and pages only — feeds, archives and excerpts are untouched.
- Because links are generated on the fly, page-cache plugins cache the linked output like any other content; clearing the cache after a rule change is enough.
- A keyword that already appears inside a link is left alone — the plugin never nests links.

## Requirements

- WordPress 5.8+
- PHP 7.4+

## License

GPL-2.0-or-later — see [LICENSE](LICENSE).
