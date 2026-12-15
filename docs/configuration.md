# Configuration

Koru's settings live in `Koru\Config\Koru`. To change them, create `app/Config/Koru.php` in your app that extends it:

```php
<?php

namespace Config;

class Koru extends \Koru\Config\Koru
{
    public string $routePrefix = 'community';
}
```

| Setting | Default | What it does |
|---|---|---|
| `$routePrefix` | `forum` | The URI the public forum lives under. `community` serves it at `/community`. |
| `$home` | `feed` | What the forum home shows: `feed` (recent discussions across all forums) or `index` (categories and their forums). The feed is still a placeholder. |
| `$theme` | `App` | The Bonfire theme the public forum renders in. |
| `$layout` | `master` | The theme layout Koru's views extend. |
| `$section` | `main` | The section of that layout Koru's views fill. |
| `$topicsPerPage` | `25` | How many topics a forum page lists. |
| `$postsPerPage` | `20` | How many posts a topic page shows. Changing it moves posts to other pages, so old links to page 3 land somewhere else. Post permalinks (`/forum/p/{id}`) still find the right page. |
| `$maxTopicListPage` | `10` | How deep `?page=N` goes in a forum's topic list. Past it, an "Older topics" link pages on with a `?before=` cursor, which costs the same however deep it goes. A higher page number gets a 404. |

## Counters and test data

Forums, topics and members keep counts, such as a topic's replies and a forum's latest post, so pages never count rows.
If they drift, for example after editing the database by hand, rebuild them all from the posts:

```console
php spark koru:recount
```

To try Koru with realistic volumes, seed about 50,000 fake posts across new forums and members. It needs
`fakerphp/faker`, which a CodeIgniter app has as a dev dependency:

```console
php spark db:seed "Koru\Database\Seeds\KoruSeeder"
```

## Overriding Koru's views

Every public Koru view can be replaced from your theme. Copy the view from Koru's `src/Views/` into a `koru/` folder
in your theme, keeping its name. For example, to change the forum home in the `App` theme, create
`themes/App/koru/home.php`. Koru uses your copy instead of its own.

An overriding view receives the same data as Koru's. Koru's pages extend `$shell`, the forum's layout with its header
and rails, and fill its `koru` section:

```php
<?php $this->extend($shell) ?>

<?php $this->section('koru') ?>
    <!-- your markup -->
<?php $this->endSection() ?>
```

The shell is the `layout` view, so `koru/layout.php` in your theme replaces it. It extends your theme's `$layout` and
fills `$section`. A page can skip the shell and extend `$layout` directly, filling `$section`.

## Styling

Koru links `koru.css`, served from the package. Its rules sit in `koru.*` cascade layers, so your theme's own styles
always win. Each `--koru-*` custom property reads a matching `--site-*` property first, so a theme can restyle the forum
by setting, for example, `--site-accent`, `--site-bg`, `--site-text` and `--site-font` on `:root`.
