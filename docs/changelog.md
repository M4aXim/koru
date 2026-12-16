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
- Forum pages at `/forum/f/{id}-{slug}` list topics, pinned first, then by latest activity. Topic pages at
  `/forum/t/{id}-{slug}/{page}` show posts page by page, and `/forum/p/{id}` links to a single post. A wrong slug
  redirects to the right address. Forums on the category index link to their pages.
- New tables for topics, posts and member stats, `php spark koru:recount` to rebuild every counter, and a seeder with
  about 50,000 fake posts.
- A forum can be restricted to groups for viewing, starting topics and replying, on the **Access** tab of its edit page
  in the admin. To everyone else a forum they can't view, its topics and the forums under it don't exist. See
  [Restricting forums to groups](configuration.md#restricting-forums-to-groups).
- Members start topics and reply, in Markdown. The form works with and without JavaScript, keeps what was written when
  something is wrong, and has checks against bots. New posts show for guests at once. See
  [Posting](configuration.md#posting).
- `$authors` names a class of your own that tells what name and badges to show for members, and `$postingRule` one that can
  refuse a post with a message and a link.
- htmx loads on every forum page, from the `layout` view. A theme with its own `koru/home.php` must drop
  its script tag, and one with its own `koru/layout.php` must add it.
- Tags, managed at **Tags** in the admin with a name, slug and colour. Topics carry up to five, shown on their rows and
  pages, and `/forum/tag/{slug}` lists a tag's topics. It needs the new `koru.tags.list`, `koru.tags.create`,
  `koru.tags.edit` and `koru.tags.delete` permissions: run `php spark bonfire:permissions` after updating. Members can't
  tag topics yet.
- The rows of a topic list and a topic's tags are views of their own, which a theme can override as `koru/topics.php`
  and `koru/tags.php`.
- Forum pages no longer start a session or set a cookie for guests. See
  [Guests and cookies](configuration.md#guests-and-cookies) for what in a site can still start one.
- Requests to the forum are limited per minute, by tier (guest, member, trusted, staff) and by kind (read, expensive,
  write). Over the limit, visitors get a `429`, and htmx requests show a "Slow down" message. The **Throttled visitors**
  dashboard widget shows who it happens to. Run `php spark migrate --all` after updating, and if your site is behind a
  proxy, set `$proxyIPs` first. See [Request limits](configuration.md#request-limits).
- `/robots.txt` keeps crawlers out of search, filters, cursor pages and post permalinks, and `/forum/sitemap.xml` lists
  the topics guests can read. Delete your app's `public/robots.txt` to use Koru's. Every forum page has a
  `rel="canonical"` link. See [Crawlers](configuration.md#crawlers).
- `$bots` allows, throttles or blocks bots by user agent, with a list of AI crawlers to start from. Googlebot and Bingbot
  can be verified by reverse DNS, for higher limits.
- Guests get forum pages from a cache, until a change to the forum makes them outdated. Pages have the headers a CDN needs
  to cache them, and answer `304` to browsers that have them already. Run `php spark migrate --all` after updating, and
  `php spark cache:clear` after each deploy. See [Guest page cache](configuration.md#guest-page-cache), also before you
  put a CDN in front.
- Pressure mode gives guests only cached pages, and members all, when the forum is overloaded. Switch it on at **Pressure
  mode** in the admin or with `php spark koru:pressure on`. By default, many throttled requests or slow pages switch it on
  too. See [Pressure mode](configuration.md#pressure-mode).
- A `Koru\ChallengeProvider` of your own can challenge guests under pressure, instead of turning them away.
- Requires PHP 8.4+.
