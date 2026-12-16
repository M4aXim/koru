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
| `$pressure` | `false` | Whether [pressure mode](#pressure-mode) is on, until an admin switches it on or off. |
| `$pressureLimits` | see [Pressure mode](#pressure-mode) | The load that switches pressure mode on by itself. |
| `$challenge` | `null` | A class that challenges guests under pressure. See [Challenge guests instead](#challenge-guests-instead). |
| `$authors` | `Koru\Usernames` | The class that tells what name and badges to show for members. See [Names and badges](#names-and-badges). |
| `$postingRule` | `null` | A class that can refuse a new topic or reply. See [Refuse a post](#refuse-a-post). |
| `$renderers` | Markdown | The class that renders posts of each format. See [Other formats](#other-formats). |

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
- A change through the admin applies at once, except in a CDN, which can show guests the old page
  [for a few minutes](#put-a-cdn-in-front). After editing `koru_forum_access` or a forum's parent by hand, run
  `php spark cache:clear`.

## Guests and cookies

Forum pages set no cookie for guests, so that Koru, and a CDN or proxy, [can cache them](#guest-page-cache).
CodeIgniter normally starts a session, and sends its cookie, as soon as anything reads it. Shield's `auth()->loggedIn()`
does on every page, and so do Bonfire's alerts. On Koru's public routes the `Koru\Filters\GuestSession` filter gives a
visitor who sends no session cookie a session that starts only when something writes to it. You can keep using `auth()`
and `session()` in your theme, and members are recognised as usual, also when they come back with only the "remember me"
cookie.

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

## Guest page cache

Guests get the forum home, forums, topics and tag pages from CodeIgniter's cache. Members always get a page built for
them. There is nothing to switch on, but the `dummy` cache handler switches it off.

A new topic, reply, edit or change in the admin makes the pages it shows on outdated, and the next guest gets a new one.
While one request builds it, the others get the old page. They never get an old topic page after one of its posts was
edited or hidden, or any old page after a forum was restricted. An old list can still show the title of a topic that was
just hidden or moved to a restricted forum, until it's built again. In [pressure mode](#pressure-mode), that's when it
ends, or after a day. Run `php spark cache:clear` if a title has to go at once, but under pressure that leaves guests
without any page.

Pages are also built again after an hour, for whatever else your theme puts on them. But a browser, crawler or CDN that
has the page keeps its copy until the forum changes. Run `php spark cache:clear` to show such a change to everyone at once:

- after deploying a theme, a new version of Koru or a changed `app/Config/Koru.php`;
- after editing Koru's tables by hand. Code that changes them without Koru's models can call
  `service('pageVersions')->everythingChanged()` instead.

These pages aren't cached:

- **One that starts a session or sets a cookie**, such as with `csrf_field()`. See
  [Guests and cookies](#guests-and-cookies).
- **One with a nonce** of a content security policy that your theme gets from `csp_script_nonce()` or `csp_style_nonce()`,
  as it works only once. Use CodeIgniter's `{csp-script-nonce}` and `{csp-style-nonce}` instead: Koru then caches the
  page, but still tells browsers and CDNs not to.
- **One with parameters Koru doesn't know**, such as `?utm_source=`. It shows the cached page, if there is one.

### Headers

| Page | `Cache-Control` |
|---|---|
| A guest's | `public, max-age=0, s-maxage=60, stale-while-revalidate=300` |
| Anyone's with a session | `private, no-store` |

Guests' pages also have an `ETag` and, unless built in the same second as the last change, `Last-Modified`. A browser or
crawler that sends them back gets a `304` without a body, for the price of one small query. `max-age=0` has browsers ask
each time, so that someone who signs in doesn't see the page they had as a guest.

### Put a CDN in front

A CDN or proxy that follows `Cache-Control` and `Vary` can keep guests' pages for a minute, and show them for five more
while it fetches new ones. So an edited, hidden or newly restricted topic can stay visible there for about six minutes,
unless you purge the page.

!!! warning "Keep members out of the CDN's cache"
    Koru sends `Vary: Cookie`, which keeps apart the pages of visitors with different cookies. Some CDNs, such as
    Cloudflare, ignore it unless told otherwise, and would show members the guests' pages. Have yours bypass its cache for
    requests with your session cookie (`$cookieName` in `app/Config/Session.php`, `ci_session` by default) or Shield's
    `remember` cookie. Add the prefix, if `app/Config/Cookie.php` sets one.

Cookies that a script sets in the browser, such as for analytics, also give each visitor their own copy under
`Vary: Cookie`, and make the CDN's cache useless. Have the CDN ignore them if it can.

On Cloudflare, HTML isn't cached by default. Add two cache rules for your forum, in this order, as the last one that
matches wins:

1. **Eligible for cache**, with the edge TTL from the origin's `Cache-Control` header, when
   `starts_with(http.request.uri.path, "/forum")`.
2. **Bypass cache**, when `http.cookie contains "ci_session" or http.cookie contains "remember"`.

## Pressure mode

Pressure mode keeps the forum up for members when scrapers or a crowd overload it. While it's on:

- Guests get only [cached pages](#guest-page-cache), also outdated ones. For any other page they get a `503` with a
  `Retry-After` header and a line of text that links the sign-in page.
- Guests and crawlers get no search, "Older topics" pages (`?before=`), post permalinks or sitemaps.
- The [request limits](#request-limits) of guests and bots are halved.
- Signed-in members notice nothing.

Switch it on and off at **Pressure mode** in the admin, which needs the `koru.manage` permission, or from the command
line:

```console
php spark koru:pressure on
php spark koru:pressure off
php spark koru:pressure status
```

Sign-in pages aren't part of Koru, so they stay open, but keep whatever limits your site gives them.

!!! warning "It needs a working cache"
    With the `dummy` cache handler there are no cached pages, so guests get a `503` for everything. With the `file`
    handler, each web server has its own pages.

### Let the load switch it on

Koru switches pressure mode on by itself when a limit of `$pressureLimits` is reached within a minute, and off once the
load has been lower for a while:

| Key | Default | What it does |
|---|--:|---|
| `refusals` | 600 | How many requests a minute are refused for going over the request limits. One IPv4 address or IPv6 /48 network, one member and one bot of `$bots` each count for at most a tenth of it, so none can switch it on alone. |
| `seconds` | 2.0 | How long a page takes to build, on average. It only counts in a minute with 20 pages or more. |
| `coolDown` | 300 | How many seconds without either of these end it. |

Set `refusals` or `seconds` to `null` to ignore it, or both to switch pressure mode on only by hand. Copy the whole array
to your `app/Config/Koru.php`.

Each time, Koru logs an `error` such as
`Koru switched pressure mode on: 612 throttled requests and 80 pages in 31.0 s this minute.` Switching it off in the admin
ends it at once. If the load is still there, it comes back on within a minute or so.

The counts live in the cache, so they are per web server with the `file` handler, and estimates with any.

### Challenge guests instead

Instead of a `503`, you can give guests a challenge, such as a captcha or a proof of work. Write a class that implements
`Koru\ChallengeProvider`, and name it in `$challenge`:

```php
<?php

namespace App\Forum;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Koru\ChallengeProvider;

class Captcha implements ChallengeProvider
{
    public function challenge(IncomingRequest $request): ?ResponseInterface
    {
        if ($this->hasPassed($request)) {
            return null; // Build the page for them.
        }

        return service('response')->setStatusCode(403)->setBody(view('captcha'));
    }

    // ...
}
```

Koru asks it only under pressure, and only for what would otherwise be a `503`: guests still get cached pages without a
challenge. Make it cheap, as scrapers get it too, and keep the answer in a signed cookie rather than a session. The page
your form posts to must be a route of your own.

### Anubis

[Anubis](https://anubis.techaro.lol) is a proxy that has browsers do a small proof of work before they reach your site. It
runs between your web server and PHP's, so it needs no `ChallengeProvider`. Point its `TARGET` at the address that serves
your app, and your public web server at Anubis. Then:

- Add the address Anubis connects from to `$proxyIPs` in `app/Config/App.php`, with the header `X-Forwarded-For`, or all
  guests share one [request limit](#request-limits).
- Let crawlers reach `/robots.txt` and the forum's sitemap with `ALLOW` rules in its policy file:

    ```yaml
    bots:
      - name: robots-txt
        path_regex: ^/robots.txt$
        action: ALLOW
      - name: koru-sitemap
        path_regex: ^/forum/sitemap(-\d+)?\.xml$
        action: ALLOW
      - name: generic-browser
        user_agent_regex: Mozilla
        action: CHALLENGE
    ```

- It challenges all the time, members included, whether Koru is under pressure or not. Its default policy file has rules
  for search engines, which are worth keeping.

### Cloudflare

Cloudflare can challenge visitors before they reach your server. Set `$proxyIPs` to
[its addresses](https://www.cloudflare.com/ips/), with the header `CF-Connecting-IP`. Then add a WAF custom rule with the
action **Managed Challenge**, and switch it on when you need it:

```text
starts_with(http.request.uri.path, "/forum")
and not http.cookie contains "ci_session"
and not http.cookie contains "remember"
and not cf.client.bot
```

It leaves out members and the bots that Cloudflare knows, such as search engines. Anyone can send a cookie with that
name, so a scraper can get past the rule, but then Koru's pressure mode still holds. Cloudflare's **Under Attack mode**
does the same for the whole site, members included.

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

## Posting

Signed-in members start a topic from the **New topic** button of a forum, and reply from the form under a topic. What each
member may do where follows from [the forum's groups](#restricting-forums-to-groups). Banned members can't post.

Posts are Markdown: CommonMark with tables, task lists and bare addresses as links. They are rendered once, when saved.
HTML in a post shows as text, links can't run scripts, and every link has `rel="nofollow ugc"`. An image shows as a link to
it, because browsers load images by themselves, and one could point at an address that signs the reader out. A title has at most 255
characters, a post 50,000.

The form works without JavaScript. Against bots, it has a hidden field that must stay empty, it can't be sent within
three seconds of opening it, and sending it counts towards the `write` [limit](#request-limits). Its routes always check
CodeIgniter's CSRF token, whether or not your site has the `csrf` filter on.

### Names and badges

Posts and topic lists show an author's username, or `Member 12` for someone who has none. To show something else, or badges next to the name on posts, write a class
that implements `Koru\AuthorProvider` and name it in `$authors`:

```php
<?php

namespace App\Forum;

use Koru\Author;
use Koru\AuthorProvider;

class DisplayNames implements AuthorProvider
{
    public function authors(array $userIds): array
    {
        $authors  = [];
        $profiles = model('ProfileModel')->whereIn('user_id', $userIds)->findAll();

        foreach ($profiles as $profile) {
            $authors[$profile->user_id] = new Author($profile->display_name, $profile->is_staff ? ['Staff'] : []);
        }

        return $authors;
    }
}
```

- Koru asks once for all the authors on a page, so look them up together.
- Koru escapes names and badges. Return plain text, not HTML.
- Someone you leave out is shown by the name saved when they posted. That is the name your class gave at the time, or
  their username.
- Guests' pages [are cached](#guest-page-cache) for up to an hour. Call `service('pageVersions')->everythingChanged()` when
  a name or badge changes, to show it at once.

### Refuse a post

To have members do something before they post, such as choose a display name, write a class that implements
`Koru\PostingRule` and name it in `$postingRule`:

```php
<?php

namespace App\Forum;

use CodeIgniter\Shield\Entities\User;
use Koru\Entities\Forum;
use Koru\Entities\Topic;
use Koru\PostingRefusal;
use Koru\PostingRule;

class NeedsDisplayName implements PostingRule
{
    public function refuse(User $author, Forum $forum, ?Topic $topic): ?PostingRefusal
    {
        if (model('ProfileModel')->hasDisplayName($author->id)) {
            return null; // They may post.
        }

        return new PostingRefusal('Choose a display name before you post.', url_to('profile'), 'Choose one');
    }
}
```

`$topic` is the topic they reply to, or null when they start one. Members see the message and link in place of the form.
Koru asks again when a form is sent, and then saves nothing but keeps what they wrote in the form. It asks on every topic
page a member opens, so keep it quick. It can only refuse: a member whom the forum's groups keep out stays out.

### Other formats

`$renderers` names the class that renders each format of post, by the `body_format` of its row. Members write `markdown`. To
change how that's rendered, name your own class that implements `Koru\Rendering\Renderer`. Its HTML is printed as it is, so
it must be safe. It must also write `{` as `&#123;`, because CodeIgniter fills in its CSP placeholders, such as
`{csp-script-nonce}`, anywhere on a page. Posts saved before keep their HTML, and `render_version` tells which version of the class made it.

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

The shell also loads htmx and `koru.js`, so keep both in yours. The form to post with is the `post_form` view. Yours must keep
its hidden fields, the one out of sight included, and its `hx-` attributes.

## Styling

Koru links `koru.css`, served from the package. Its rules sit in `koru.*` cascade layers, so your theme's own styles
always win. Each `--koru-*` custom property reads a matching `--site-*` property first, so a theme can restyle the forum
by setting, for example, `--site-accent`, `--site-bg`, `--site-text` and `--site-font` on `:root`.
