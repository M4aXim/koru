# Changelog

## [Unreleased]

- Koru installs into a Bonfire 2 app as a package module: an empty forum home at `/forum` (configurable), a Forum
  admin page, and the `koru.moderate`, `koru.manage` and `koru.bypass-throttle` permissions.
- Themes can override any public Koru view with `koru/{view}.php`.
- The forum tree: categories, forums and link forums, managed at **Forums** in the admin, which replaces the Forum
  admin page. It needs the new `koru.forums.list`, `koru.forums.create` and `koru.forums.edit` permissions;
  `koru.manage` no longer opens it.
- `$home = 'index'` shows the categories and their forums, with counts and a last-post slot, inside the forum's layout
  shell. `koru.css` styles it.
- Requires PHP 8.4+.
