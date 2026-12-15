# Forum home

The forum home at `/forum` shows either a feed of recent discussions or a category index, as the site owner
chooses with `Config\Koru::$home`. The index lists each category with its forums, their topic and post counts
and their latest post. Top-level forums come first under "Forums". A navigation rail links home and to each
category. On a narrow screen the rail becomes a drawer opened by a "Menu" button.

## Sub-features

- `home-feed` lists the latest topics from every forum the visitor can see, by last activity, and pages on with
  an "Older topics" link (`?before=`).
- `home-tabs` switches the feed between Recent, Unanswered (no replies, no accepted answer) and, when signed in,
  My topics. Each tab is a real address (`?tab=unanswered`, `?tab=mine`) that htmx swaps in place.
- `home-signin` shows a "Sign in" link in the side rail's Welcome card to guests only.
- `home-index` shows categories, their forums, counts and latest-post times when `koru.home` is `index`.
- `home-link-forum` shows a link forum as an external link marked "(external link)", with no counts.
- `home-empty-forum` shows "No posts yet" for a forum without topics.
- `home-rail` lists Home and each category in the navigation rail, linking to the category's section.
- `home-no-cookie` sets no cookie for guests, here and on every other forum page.
- `home-drawer` hides the rail behind a "Menu" button on narrow screens and opens it as a drawer.

## How to get to it (user POV)

- Visit `/forum` (the route prefix is `Config\Koru::$routePrefix`, default `forum`).
- Choose the `Forum` link in the forum header from any forum page.
- Choose `Home` in the navigation rail.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.

- **Feed home.** Open the home page. Run `scripts/browser <run> goto /forum`. `status: 200`. The outline has
  `heading "Forum" [level=1]`, `navigation "Topic lists"` with links `Recent` and `Unanswered`, and a list
  starting at `Help topic 30`, each row with its forum's link. `complementary "About this forum"` has
  `link "Sign in"`.
- **Older topics.** Run `scripts/browser <run> click --role link --name "Older topics"`. `now:` ends in
  `/forum?before=<id>`, and the list ends with `Dark mode please` and the pinned `Welcome to Koru`, in activity
  order.
- **Unanswered.** Run `scripts/browser <run> goto /forum`, then `click --role link --name Unanswered`. Then run
  `scripts/browser <run> where`: `now:` ends in `/forum?tab=unanswered`. `Welcome to Koru`, which has replies,
  isn't listed.
- **My topics.** Sign in (SKILL.md, "Signing in to the admin"), then `goto /forum`. `navigation "Topic lists"`
  has `link "My topics"`, and the side rail has no `Sign in` link. The seed's topics have no author, so give the
  admin one first: `scripts/sql.sh <run> "update koru_topics set user_id=1 where id=1"`. Run
  `click --role link --name "My topics"`. The list holds only `Dark mode please`.
- **Switch to the index.** Set the home page as a site owner would. Run `scripts/site-env.sh <run> koru.home index`,
  then `scripts/browser <run> goto /forum`. The outline has `heading "Forums" [level=2]` (top-level forums),
  then `heading "Community" [level=2]` and `heading "Off topic" [level=2]`, in that order.
- **Counts and order.** Read the Community section. Run `scripts/browser <run> outline --path build/verify-evidence/<run>/home-index.outline.txt`.
  Under Community, in order: `Announcements` with `2 topics 26 posts`, `Help` with `30 topics 30 posts`,
  `Project site (external link)`. Under Off topic: `Lounge` with `0 topics 0 posts` and `No posts yet`.
- **Link forum.** Run `scripts/browser <run> outline --role heading --name "Project site"`. It has
  `link "Project site"` to `https://example.com/` and the text `(external link)`. In the full outline, no
  `topics` or `posts` line follows it.
- **Rail.** Run `scripts/browser <run> outline --role navigation --name Forum`. It has `link "Home"`, a
  `heading "Categories"`, and links `Community` and `Off topic` to `/forum#koru-category-2` and
  `/forum#koru-category-6`.
- **Header link.** From a forum page, go home. Run `scripts/browser <run> goto /forum/f/3-announcements`, then
  `scripts/browser <run> click --role link --name Forum --exact`. `now:` ends in `/forum`.
- **No cookie for guests.** Needs production mode, because CodeIgniter's debug toolbar starts a session. Run
  `scripts/site-env.sh <run> CI_ENVIRONMENT production`, then restart the server, which keeps the environment it
  started with: `docker restart -t 1 koru-verify-<run>`, then `docker exec -d -w /app/build/verify/<run>/site
  koru-verify-<run> php spark serve --host 0.0.0.0 --port 8080`. Run
  `curl -s -D - -o /dev/null http://localhost:<port>/forum`: no `Set-Cookie` line. The same for `/login` has one.
- **Narrow drawer.** Run `scripts/browser <run> viewport --width 400 --height 800`, then `outline`. The banner
  has `button "Menu"` and there is no `navigation "Forum"`. Run `scripts/browser <run> click --role button --name Menu`,
  then `outline --role navigation --name Forum`. The rail now shows. Take
  `screenshot --path build/verify-evidence/<run>/home-drawer.png` as visual proof.
- **Restore.** Run `scripts/site-env.sh <run> koru.home` and `scripts/browser <run> viewport --width 1280 --height 720`.
  After the cookie check, also run `scripts/site-env.sh <run> CI_ENVIRONMENT development` and restart the server the
  same way.

## Gotchas

- A tab click is an htmx swap, not a page load. `click` prints `now:` before htmx pushes the new address, so run
  `where` afterwards to see it.
- The harness can't press the browser's Back button or Ctrl/Cmd-click a link. Log those as harness limits.

- The rail's `Categories` list appears on every forum page, but its `#koru-category-<id>` anchors exist only on the
  index home. With the feed home, a category link lands at the top of the feed.
- The public theme has no `main` landmark, so `outline --role main` misses. Outline the page or a named region.
- `--name Forum` without `--exact` also matches `Forums` and other links. Use `--exact` for the header link.
- At 1280 wide the `Menu` button is hidden and is not in the outline. That is by design, not a missing control.
- Counts come from stored counters. If they look wrong, check the run with `scripts/doctor.sh` before blaming
  the page. `koru:recount` rebuilds them.
