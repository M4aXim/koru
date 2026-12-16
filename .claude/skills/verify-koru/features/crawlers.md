# Crawlers

Search engines get a robots.txt, a sitemap of the topics guests can read, and a canonical address on every page. Bots
are allowed, throttled or blocked by their user agent, and Googlebot and Bingbot can be verified by reverse DNS.

## Sub-features

- `crawlers-robots` disallows search, filters, `?before=` pages and post permalinks, and links the sitemap.
- `crawlers-sitemap` lists topics with the time of their last post, without those in restricted forums.
- `crawlers-canonical` names each page's canonical address in its head, and marks filter links `nofollow`.
- `crawlers-block` answers a blocked bot with a 403, on every forum page.
- `crawlers-throttle` gives a throttled bot a small budget of its own.
- `crawlers-verify` keeps a visitor who only claims to be Googlebot at a guest's limits.

## How to get to it (user POV)

- Open `/robots.txt`, and `/forum/sitemap.xml`, which it links.
- Visit any forum page as a crawler does, with its user agent.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.
- `<base>` is the `BASE_URL` in `build/verify/<run>/run.env`. Crawlers don't use a browser, so most steps use `curl`.

- **robots.txt.** Run `curl -s <base>/robots.txt`. It has `User-agent: Bytespider` with `Disallow: /forum/`, then
  `Disallow: /forum/search`, `/forum/p/` and, for `before`, `sort` and `tab`, `/forum?*before=` and
  `/forum/*?*before=`, and `Sitemap: <base>/forum/sitemap.xml`.
- **Sitemap.** Run `curl -s <base>/forum/sitemap.xml`. It lists `sitemap-1.xml` with a `lastmod`. Then
  `curl -s <base>/forum/sitemap-1.xml | grep -c "<loc>"` prints `33`, and `sitemap-2.xml` is a 404.
- **Restricted forum.** Restrict Help to the `admin` group (see [Restrict a forum to groups](./forum-access.md)). At once,
  `curl -s <base>/forum/sitemap-1.xml | grep -c "<loc>"` prints `3`, also with the signed-in browser's cookies.
- **Canonical.** Run `curl -s "<base>/forum?tab=unanswered" | grep -E 'canonical|rel="nofollow"'`. It has
  `rel="canonical" href="<base>/forum"`, and the `Unanswered` link has `rel="nofollow"`.
- **Tabs still work.** Run `scripts/browser <run> goto /forum`, then `click --role link --name Unanswered`. `where` ends in
  `?tab=unanswered`.
- **Block.** Run `curl -s -w "%{http_code}" -A "Bytespider" <base>/forum`: `403`. The same for `/robots.txt` is `200`.
- **Throttle.** Run `scripts/spark.sh <run> cache:clear`, then
  `curl -s -o /dev/null -w "%{http_code}\n" -A "GPTBot/1.2" "<base>/forum/f/7-lounge?n=[1-60]" | sort | uniq -c`. About 30
  are `200` and the rest `429`. A `curl` without `-A` right after gets `200`.
- **Verify.** Run `scripts/site-env.sh <run> koru.verifySearchEngines true`, `koru.throttle.guest.read 2` and
  `scripts/spark.sh <run> cache:clear`. Then
  `curl -s -o /dev/null -w "%{http_code}\n" -A "Googlebot/2.1" "<base>/forum/f/7-lounge?n=[1-5]"` has two `200` and three
  `429`, as this machine isn't Google's.
- **No cookie.** In production mode (see [Forum home](./forum-home.md), "No cookie for guests"),
  `curl -s -D - -o /dev/null <base>/robots.txt` has no `Set-Cookie` line, and neither has `/forum/sitemap.xml`.
- **Restore.** Run `scripts/site-env.sh <run>` for both keys without a value, then `scripts/spark.sh <run> cache:clear`.

## Gotchas

- Launch deletes the site's `public/robots.txt`, as the installation docs say to. The web server would serve that one.
- Sitemaps are cached for an hour. After adding a topic with `sql.sh`, run `cache:clear`.
- A real Googlebot can't be shown from a local machine. PHPUnit covers it.
