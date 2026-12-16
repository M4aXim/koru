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
| `$bots` | see [Crawlers](#crawlers) | Which bots to allow, throttle or block, by user agent. |
| `$botLimits` | see [Crawlers](#crawlers) | How many requests a minute throttled bots and verified search engines get. |
| `$verifySearchEngines` | `false` | Whether to check Googlebot and Bingbot by reverse DNS, and raise the limits of the real ones. |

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

## Crawlers

Koru gives well-behaved crawlers a short way to every topic, and keeps them out of pages that only repeat others.

### robots.txt and the sitemap

`/robots.txt` disallows search, the feed's tabs, sorted lists, "Older topics" pages (`?before=`) and post permalinks, and
links the sitemap. Bots that `$bots` blocks are told to stay out of the whole forum.

!!! warning "Delete `public/robots.txt`"
    CodeIgniter's app starter comes with one, and the web server sends that file instead of Koru's. If your site needs
    rules of its own, keep the file and copy the lines of Koru's into it: open `/robots.txt` without the file once to get
    them. Do the same if your site lives in a subfolder, as crawlers only read the file at the root of the domain.

`/forum/sitemap.xml` is an index of sitemaps, `/forum/sitemap-1.xml` and so on. Together they list every topic that
guests can read, with the time of its last post as `lastmod`. Each covers a fixed range of 2,000 topic IDs, so a crawler
only fetches those that changed.

- Sitemaps are cached for an hour, so a new topic can take that long to show up. So can a hidden or deleted one to
  leave.
- A forum you [restrict](#restricting-forums-to-groups) in the admin leaves the sitemap at once.
- It's separate from the `/sitemap.xml` that Bonfire can serve for your site's content. If you use that too, submit
  both to the search engines.

### Canonical addresses

Every forum page has a `rel="canonical"` link. Pages of a topic or forum name themselves. A tab of the feed, or a page
after a `?before=` cursor, names the whole list. Links to them are `nofollow`.

Koru adds the link through Bonfire's `viewMeta` service, so your theme's layout must print it in its `<head>`, as
Bonfire's App theme does:

```php
<?= $viewMeta->render('link') ?>
```

### Allow, throttle or block bots

`$bots` maps a part of a user agent, in any letter case, to what happens to that bot. The first match counts.

| Action | What the bot gets |
|---|---|
| `allow` | A guest's [limits](#request-limits), like bots that aren't listed |
| `throttle` | The `throttle` limits of `$botLimits`, shared by all the addresses it comes from |
| `block` | A `403` on every forum page, and its own rule in `robots.txt` |

By default, Koru allows Googlebot, Bingbot and the bots that fetch pages for people who ask an AI assistant. It throttles
crawlers that collect text for AI models, such as GPTBot, ClaudeBot and CCBot, and blocks Bytespider. To change the list,
add to it in the constructor of your `app/Config/Koru.php`. Put a name before any shorter one it contains:

```php
public function __construct()
{
    parent::__construct();

    $this->bots = ['GPTBot' => 'block', 'ExampleBot' => 'throttle'] + $this->bots;
}
```

| `$botLimits` | `read` | `expensive` | `write` |
|---|--:|--:|--:|
| `throttle`, for each bot | 30 | 2 | 1 |
| `verified`, for each network of a verified search engine, on top of a guest's | 600 | 60 | 10 |

A bot can claim any user agent, so these rules only stop the honest ones. The limits for guests hold for the rest.
Signed-in members keep their own limits, whatever their user agent, but a blocked one is refused for them too.

### Verify search engines

Many scrapers claim to be Googlebot. With `$verifySearchEngines = true`, Koru asks DNS whether a visitor who claims to be
Googlebot or Bingbot is, and gives the real ones the `verified` limits on top of a guest's. The others, and everyone
while it's off, get only a guest's.

It asks when a network has used up its guest limits, and that request waits for the DNS server, which can take a few
seconds. The answer is cached, for a day if it's yes and five minutes if it's no. Behind a proxy it needs `$proxyIPs`, as the
limits do.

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
