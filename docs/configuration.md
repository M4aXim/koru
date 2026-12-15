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
| `$topicsPerPage` | `25` | How many topics a page of the feed, a forum or a tag lists. |
| `$postsPerPage` | `20` | How many posts a topic page shows. Changing it moves posts to other pages, so old links to page 3 land somewhere else. Post permalinks (`/forum/p/{id}`) still find the right page. |
| `$maxTopicListPage` | `10` | How deep `?page=N` goes in a forum's topic list. Past it, an "Older topics" link pages on with a `?before=` cursor, which costs the same however deep it goes. A higher page number gets a 404. |
| `$throttle` | see [Request limits](#request-limits) | How many requests a minute guests, members, trusted members and staff get. |
| `$trustedLevel` | `2` | The trust level a member needs for the `trusted` limits. Nothing raises trust levels yet. |

## Restricting forums to groups

Forums are open by default: guests read, and members start topics and reply. To restrict one, edit it at **Forums** in
the admin, open its **Access** tab, turn on **Restrict this forum to groups** and tick what each group may do.

- Only the ticked groups get in. A group with nothing ticked, or one you add to the site later, has no access.
- **Everyone, guests included** covers all visitors. For an announcements forum, tick only View for everyone and all
  three for your staff's group. Guests never start topics or reply, whatever is ticked.
- The forums under it inherit the restriction until they get one of their own, which replaces it. Viewing a forum also
  takes View on every forum above it.
- No group is exempt, not even superadmins. Tick their group if they should see the forum on the public site. They can
  always change the forum in the admin.
- Starting topics and replying only work for a group that can also view.
- A change through the admin applies at once. After editing `koru_forum_access` or a forum's parent by hand, it can take
  five minutes, or run `php spark cache:clear`.

## Guests and cookies

Forum pages set no cookie for guests, which a CDN or proxy needs before it can cache them. Koru doesn't send cache
headers yet, so they still say `no-store`. CodeIgniter normally starts a session, and sends its cookie, as soon as
anything reads it. Shield's `auth()->loggedIn()` does on every page, and so do Bonfire's
alerts. On Koru's public routes the `Koru\Filters\GuestSession` filter gives a visitor who sends no session cookie a
session that starts only when something writes to it. You can keep using `auth()` and `session()` in your theme, and
members are recognised as usual, also when they come back with only the "remember me" cookie.

These still start a session on a guest's page, and with it the cookie:

- **A form with `csrf_field()`** in your theme, such as a sign-in form in the header. Link to the sign-in page instead.
- **Bonfire's consent banner**, whose form has one too, until the visitor has answered it.
- **Anything that reads the session before Koru's filter runs**: a filter in `$globals` of `app/Config/Filters.php`, or
  a module's `initFront()`. The global `csrf` filter is one. To run it only on requests that change something, move it
  to `$methods`, and list all four, or forms that spoof a method lose their protection:
  `['POST' => ['csrf'], 'PUT' => ['csrf'], 'PATCH' => ['csrf'], 'DELETE' => ['csrf']]`.
- **CodeIgniter's debug toolbar.** Look at the headers with `CI_ENVIRONMENT = production`.

Without a session, `redirect()->back()` sends a guest to the page in the `Referer` header, or to the site's home page
if the browser sends none.

To check your site, ask for a page without cookies. There should be no `Set-Cookie` line:

```console
curl -s -D - -o /dev/null https://example.com/forum
```

## Request limits

Every request to the public forum counts towards a limit per minute. The `Koru\Filters\TieredThrottle` filter on Koru's
public routes applies `$throttle`, which has these defaults:

| Tier | Who | `read` | `expensive` | `write` |
|---|---|--:|--:|--:|
| `guest` | Visitors who aren't signed in | 120 | 20 | 10 |
| `member` | Signed-in members | 240 | 40 | 20 |
| `trusted` | Members whose trust level is `$trustedLevel` or higher | 360 | 60 | 40 |
| `staff` | Anyone with `koru.moderate` | 600 | 120 | 120 |

- `expensive` is the "Older topics" pages (`?before=`), and search once it arrives. `write` is any request that changes
  something, and `read` is the rest. Each has its own budget, which refills steadily over the minute.
- Guests share a budget per IPv4 address or IPv6 /64 network. A member has one budget, whatever address they use.
  A banned member counts as a guest.
- Users with the `koru.bypass-throttle` permission have no limits.

To change the limits, copy the whole array to your `app/Config/Koru.php`, with every tier and class. A limit must be at
least 1.

!!! warning "Behind a proxy, load balancer or CDN"
    Set `$proxyIPs` in `app/Config/App.php`. Without it, CodeIgniter sees the proxy's address for every visitor, and all
    your guests share one budget.

The budgets live in CodeIgniter's cache, so the `dummy` handler turns the limits off. The file cache will do for a small
site. Use Redis or Memcached on a busy one, or when you have more than one web server:

- Requests that arrive at the same moment can get past a limit, as CodeIgniter's throttler doesn't lock the budget. With
  the file cache, a visitor with many parallel connections can get several times their limit.
- The file cache keeps a few small files for every visitor, also after they expire. `php spark cache:clear` removes them,
  with everything else in the cache.

Over the limit, a visitor gets a `429` with a `Retry-After` header and one line of text. If htmx made the request, the
page stays as it is and shows "Slow down — try again in N s." for a few seconds. `koru.js` does that, in the element with
the class `koru-toast`, so keep both if your theme replaces Koru's `layout` view.

### See who is throttled

Add the **Throttled visitors** widget to your admin dashboard. It lists the addresses and members who went over the
limits most in the last 24 hours, and needs the `koru.manage` permission. To keep a flood cheap, refusals are counted in
the cache and written to `koru_throttled` in batches, so take the counts as estimates. Rows older than 24 hours are
deleted as other visitors are throttled.

Each refusal is also logged as a `warning`, such as `Koru throttled guest:203.0.113.7 (read)`. In production,
CodeIgniter only logs errors and worse: raise `$threshold` in `app/Config/Logger.php` to 5 to see these.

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
