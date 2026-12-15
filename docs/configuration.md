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
