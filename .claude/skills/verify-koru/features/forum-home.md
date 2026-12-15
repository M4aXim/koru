# Forum home

The forum home at `/forum` shows either a feed of recent discussions or a category index, as the site owner
chooses with `Config\Koru::$home`. The index lists each category with its forums, their topic and post counts
and their latest post. Top-level forums come first under "Forums". A navigation rail links home and to each
category. On a narrow screen the rail becomes a drawer opened by a "Menu" button.

## Sub-features

- `home-feed` shows the feed home, which is a "No discussions yet." placeholder until the feed is built.
- `home-index` shows categories, their forums, counts and latest-post times when `koru.home` is `index`.
- `home-link-forum` shows a link forum as an external link marked "(external link)", with no counts.
- `home-empty-forum` shows "No posts yet" for a forum without topics.
- `home-rail` lists Home and each category in the navigation rail, linking to the category's section.
- `home-drawer` hides the rail behind a "Menu" button on narrow screens and opens it as a drawer.

## How to get to it (user POV)

- Visit `/forum` (the route prefix is `Config\Koru::$routePrefix`, default `forum`).
- Choose the `Forum` link in the forum header from any forum page.
- Choose `Home` in the navigation rail.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.

- **Feed home.** Open the home page. Run `scripts/browser <run> goto /forum`. `status: 200`. The outline has
  `heading "Forum" [level=1]` and the text `No discussions yet.`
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
- **Narrow drawer.** Run `scripts/browser <run> viewport --width 400 --height 800`, then `outline`. The banner
  has `button "Menu"` and there is no `navigation "Forum"`. Run `scripts/browser <run> click --role button --name Menu`,
  then `outline --role navigation --name Forum`. The rail now shows. Take
  `screenshot --path build/verify-evidence/<run>/home-drawer.png` as visual proof.
- **Restore.** Run `scripts/site-env.sh <run> koru.home` and `scripts/browser <run> viewport --width 1280 --height 720`.

## Gotchas

- The rail's `Categories` list appears on every forum page, but its `#koru-category-<id>` anchors exist only on the
  index home. With the feed home, a category link lands at the top of the feed.
- The public theme has no `main` landmark, so `outline --role main` misses. Outline the page or a named region.
- `--name Forum` without `--exact` also matches `Forums` and other links. Use `--exact` for the header link.
- At 1280 wide the `Menu` button is hidden and is not in the outline. That is by design, not a missing control.
- Counts come from stored counters. If they look wrong, check the run with `scripts/doctor.sh` before blaming
  the page. `koru:recount` rebuilds them.
