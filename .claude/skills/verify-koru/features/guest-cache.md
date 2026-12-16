# Guest page cache

Guests get the forum's pages from a cache until a change to the forum makes them outdated. The pages have headers that let
browsers and CDNs keep them. Members always get pages of their own.

## Sub-features

- `cache-headers` sends guests `public, max-age=0, s-maxage=60, stale-while-revalidate=300`, an `ETag` and `Last-Modified`,
  and no cookie.
- `cache-304` answers a guest who already has the page with a 304 and no body.
- `cache-fresh` shows a change made in the admin on the next request.
- `cache-private` sends members `private, no-store`.
- `cache-times` shows how long ago a post was, also on a page cached earlier.

## How to get to it (user POV)

- Open the forum home, a forum, a topic or a tag without signing in.
- Rename a forum in the admin, then open the forum as a guest.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes. The browser is signed out.
- Run `scripts/site-env.sh <run> CI_ENVIRONMENT production`, as the debug toolbar starts a session on every page.
- `<base>` is the `BASE_URL` in `build/verify/<run>/run.env`.

- **Headers.** Run `curl -s -D - -o /dev/null <base>/forum/f/4-help`. It has the `Cache-Control` above, `ETag`,
  `Last-Modified` and no `Set-Cookie`.
- **304.** Run `curl -s -D - -H 'If-None-Match: <the ETag>' <base>/forum/f/4-help`: `304` and no body. The same with
  `-H 'If-Modified-Since: <the Last-Modified>'`.
- **Fresh.** Sign in, choose `Forums`, then `Help`, and change its title to `Support` (see admin-forums.md). Then
  `curl -s <base>/forum/f/4-support` has `Support`, and the `If-None-Match` request above no longer gets a 304.
- **Private.** Still signed in, run `scripts/browser <run> goto /forum/f/4-support`. The outline has the `New topic`
  button, which a guest's page doesn't.
- **Times.** `scripts/browser <run> outline` on a topic lists times such as `2 days ago`, with no console errors.
- **Restore.** Run `scripts/site-env.sh <run> CI_ENVIRONMENT development` and change the title back.

## Gotchas

- A page built in the same second as a change, or as the first page after `cache:clear`, has no `Last-Modified`. Open
  another page first, wait a second, and use one that isn't cached yet.
- In `development`, guests' pages say `private, no-store` and set a cookie. That's the debug toolbar.
- A row changed with `sql.sh` doesn't show until `scripts/spark.sh <run> cache:clear`.
- `curl -I` sends HEAD, which the routes don't answer. Use `curl -s -D - -o /dev/null`.
