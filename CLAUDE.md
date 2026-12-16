# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What This Is

Koru is a discussion forum add-on **package** for Bonfire 2 (CodeIgniter 4), not an app. `Koru\` maps to `src/`. The
plan lives in the Phase 1 epic, issue #3 on lonnieezell/koru, which holds the full PRD; each slice is a sub-issue.

## Commands

The local PHP may be older than `roave/security-advisories` allows, so run everything in Docker (PHP 8.4):

```bash
docker compose run --rm --entrypoint composer app update        # install dependencies
docker compose run --rm --entrypoint vendor/bin/phpunit app --no-coverage
docker compose run --rm --entrypoint vendor/bin/phpstan app analyze
docker compose run --rm --entrypoint vendor/bin/rector app process --dry-run
docker compose run --rm --entrypoint vendor/bin/php-cs-fixer app fix
```

`composer ci` (or `composer docker:ci`) runs style, duplicate detection, analysis and tests together.

## Architecture

- **Bonfire module.** `src/Config/Registrar.php` adds Koru to `Config\Bonfire::$packageModules`, so Bonfire boots
  `src/Module.php`. `initAdmin()` adds admin menu items and widgets. Modules can't add routes, so routes live in
  `src/Config/Routes.php`.
- **Permissions** are declared in the Registrar's `AuthGroups()`, with default grants under `moduleGrants`. Grants
  are applied by `php spark bonfire:permissions`, not on each request.
- **Policies** in `src/Policies/` decide what a user, or a guest (null), may do with a forum or topic. Ask
  `service('koruPolicy')->can('forums.start', $forum)`, in views too. `ForumAccess` resolves and caches the group access
  behind them: call its `save()` to change it, and never write to `koru_forum_access` directly. Load forums and topics for
  a reader only through the models' reader methods (`tree()`, `findReadable()`, `findForReading()`…), which apply it.
- **Posting.** `service('koruPosting')` is the only way to save a topic or reply: it keeps positions, counters and `last_*`
  pointers right in one transaction. Ask its `refusal()` first, which combines the policies with the site's `PostingRule`.
  `PostForm` holds and checks the form. Show names from `$post->author` and `$topic->author`, which the models' lists load
  through the site's `AuthorProvider`, never `author_name`.
- **Rendering** happens once, at save, by the `Renderer` for the post's `body_format`. Print `body_html` as it is. `body_text`
  is plain text, so escape it.
- **Public pages** extend `Koru\Controllers\BaseController`, which renders inside the site theme set by
  `Config\Koru::$theme`. Call `$this->view('name', $canonical)`: it uses the theme's `koru/name.php` if there is one,
  otherwise `src/Views/name.php`. Pages extend `$shell` (Koru's `layout` view, overridable the same way) and fill its
  `koru` section; the shell extends the site theme's `$layout` and fills `$section`.
- **Crawlers.** `$canonical` is the address search engines should list a page under. For a filter, sort or cursor page
  it's the whole list's, links to it need `rel="nofollow"`, and `CrawlersController::robots()` must disallow its
  parameter.
- **Guests get no session.** The `GuestSession` filter on the public routes gives visitors without a session cookie a
  `LazySession`, which starts on the first write. Reading `auth()` or `session()` is safe on a public page. Writing,
  which includes `csrf_field()` and making a `PostForm`, sets a cookie and makes a guest's page uncacheable. Public POST
  routes need `'filter' => 'csrf'`.
- **Guests' pages are cached** by the `GuestCache` filter, on routes with a `cached` option that names what the page
  depends on and the query parameters it reads: `'lists tab before'`, or `'topic'`. A new GET parameter must be added
  there. Koru's models and `ForumAccess` tell `service('pageVersions')` what a write outdated; a write that bypasses their
  callbacks, such as with a query builder, must do so itself. A guest's page must not differ by visitor.
- **Pressure mode** (`service('pressureMode')`) is enforced in `GuestCache` too: guests then get only cached pages, and a
  503 or the site's `ChallengeProvider` for the rest. `TieredThrottle` halves their limits.
- **Public routes are throttled** by the `TieredThrottle` filter, with the limits of `Config\Koru::$throttle`. It takes
  anything but GET and HEAD for a `write`. Give a costly GET route, such as search, the option
  `'throttle' => 'expensive'`.
- **Admin pages** extend `Bonfire\Core\AdminController` and use the admin theme's `<x-…>` components. Check the
  Koru permission at the top of each action, the way Bonfire's own controllers do.
- **Strings** go in `src/Language/en/Koru.php`.

## Tests

- `tests/_support/bootstrap.php` boots CodeIgniter's stand-in app from `vendor/codeigniter4/framework/app`, plus
  Bonfire, the way Bonfire's own test suite does. `tests/_support/Config/` replaces the stand-in app's `Paths` and
  `Security` (Shield needs session CSRF).
- Feature tests extend `Tests\Support\TestCase`: an in-memory SQLite database with every namespace's migrations,
  Bonfire booted, and `FeatureTestTrait`. Use Shield's `AuthenticationTesting` with `actingAs()` for signed-in users.
- `tests/_support/Themes/KoruTest` is a minimal theme for tests that need one.

## CI Workflows

`main` is the default branch and the PR target. Workflows run on pull requests and pushes to `main` and `develop`.
PHPUnit runs on PHP 8.4 and 8.5; the other jobs use the shared `codeigniter4/.github` workflows pinned to PHP 8.4.

## Pre-commit Hook

`composer install` / `composer update` installs a pre-commit hook (`admin/pre-commit → .git/hooks/pre-commit`) that
lints staged PHP files and runs `php-cs-fixer` on them.

## PHPStan

Level 5 with strict rules (`phpstan.neon.dist`). View templates are excluded. When adding Config namespaces or
Services, register them under `parameters.codeigniter.additionalConfigNamespaces` / `additionalServices`.
