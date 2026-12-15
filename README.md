# Koru

A fast, modern discussion forum for [Bonfire 2](https://github.com/lonnieezell/Bonfire2) and CodeIgniter 4.

Koru is the Māori word for the unfurling fern frond. It symbolises new life and growth, and also connection: the bonds that keep people close as they grow. Koru aims to be a forum that grows with its community: minimal and quick for a small group, and solid enough for a large, busy one.

> **Status: in development.** Koru isn't released yet and its APIs will change. Planned work is tracked in the [Phase 1 epic](https://github.com/lonnieezell/koru/issues/3).

## Features

Planned for the first release:

- **Forums and topics:** a tree of categories, forums and link forums; topics with flat, chronological replies and "replying to" links; tags; pinned and locked topics.
- **A writing experience that stays out of the way:** a Markdown editor with a toolbar, live preview, autosaved drafts, quoting, @mentions, and image and file uploads stored in Bonfire's media library.
- **Community:** emoji reactions, best answers, polls, member profiles, and Recent, Popular and Unanswered views.
- **Notifications:** in-app and email notifications, with per-topic and per-forum follow and mute.
- **Moderation:** an approval queue, reports, pin, lock, move, merge and split, soft delete with restore, a moderation log, IP lookup and bans.
- **Trust levels:** new members earn privileges over time, which keeps spam and abuse down without much moderator effort.
- **Search:** full-text search using the best index your database offers: SQLite FTS5, MySQL/MariaDB FULLTEXT or PostgreSQL tsvector, falling back to LIKE on other drivers.
- **Built for heavy traffic:** guest pages are cacheable by a CDN and by the app; every request is throttled by tier; a crawler policy (robots.txt, sitemap and bot rules) handles aggressive scrapers; and a "pressure mode" protects the site under load.
- **Privacy:** members' forum data is included in Bonfire's personal-data export and erasure.

Later: an importer for MyBB forums, covering members, forums, threads, posts, polls and attachments.

## How it fits into Bonfire

Koru is a Bonfire 2 add-on, not a standalone application:

- **Accounts and groups** come from Bonfire and CodeIgniter Shield. Koru doesn't add login, registration or account pages of its own.
- **Forum management** (forums, tags, trust levels, reports and the moderation log) lives in the Bonfire admin.
- **The public forum** is served under a configurable route prefix (default `/forum`). Every view can be overridden from your app.
- **Styling** is one plain, modern CSS file with no build step: cascade layers, custom properties, `light-dark()` and container queries. Koru's colours and fonts default to your site theme's `--site-*` custom properties, with Koru's own palette as the fallback, so the forum matches your site with little or no extra CSS.
- **Interactivity** uses [htmx](https://htmx.org) and [Alpine.js](https://alpinejs.dev), the same tools as the Bonfire admin.

## Requirements

- PHP 8.4+
- CodeIgniter 4.7+
- Bonfire 2 (tracks the `develop` branch until Koru's first release)
- SQLite 3 (with FTS5), MySQL/MariaDB, PostgreSQL or another CodeIgniter 4 database driver
- Recommended for busy sites: Redis or Memcached for caching and throttling, and a CDN or caching reverse proxy

## Installation

Once Koru is released:

```bash
composer require lonnieezell/koru
php spark migrate --all
php spark bonfire:permissions
php spark koru:install
```

`bonfire:permissions` gives Bonfire's admin groups Koru's moderation and management permissions.

`koru:install` copies Koru's CSS and JavaScript into your public folder. Then sign in to the Bonfire admin, open **Forums** to create your first categories and forums, and visit `/forum`.

## Development

Koru started from [codeigniter-package-skeleton](https://github.com/lonnieezell/codeigniter-package-skeleton). The repo includes a Docker setup (PHP 8.4, with the required extensions and Xdebug for coverage).

```bash
docker compose up               # start the dev environment
composer docker:test            # run the tests in Docker
composer docker:ci              # style, static analysis and tests

# or locally, without the docker: prefix
composer test
composer cs-fix
composer analyze
composer ci
```

The user docs live in `docs/` and are built with [Material for MkDocs](https://squidfunk.github.io/mkdocs-material/). Run `mkdocs serve` to preview them.

## Contributing

Issues and pull requests are welcome. Before starting on something sizeable, please check the [open issues](https://github.com/lonnieezell/koru/issues) and the [Phase 1 epic](https://github.com/lonnieezell/koru/issues/3). Commits follow [Conventional Commits](https://www.conventionalcommits.org), and CI must pass before a pull request is merged.

## Credits

Koru is created by [Lonnie Ezell](https://github.com/lonnieezell). Much of its domain logic (policies, trust levels, notifications and moderation) comes from [forum-example](https://github.com/lonnieezell/forum-example), an earlier CodeIgniter 4 forum built by Lonnie Ezell and [Michal Sniatala](https://github.com/michalsn), who contributed a great deal of it.

## License

MIT. See [LICENSE](LICENSE).
