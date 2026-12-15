# Read a topic

A topic page shows the topic's posts in order, a page at a time (`Config\Koru::$postsPerPage`, default 20). Each
post shows its author, its body and a time that links to the post's permalink. A `Breadcrumbs` navigation leads
back to the forum. A permalink, `/forum/p/<post-id>`, sends the reader to the page that holds the post, at the
post. Like forums, a topic's address carries its ID and slug, and any other spelling redirects to the right one.

## Sub-features

- `topic-posts` lists a page of posts with author, body and time.
- `topic-pages` links numbered pages in a `Pages` navigation and serves `/forum/t/<id>-<slug>/<page>`.
- `topic-crumbs` links back to the topic's forum.
- `topic-permalink` redirects `/forum/p/<id>` (302) to the right page, with `#p<id>` on the address.
- `topic-redirect` answers a wrong slug with a 301 to the canonical address, keeping the page.
- `topic-missing` answers an unknown topic, or a page past the end, with 404.

## How to get to it (user POV)

- Choose a topic's link on a forum page.
- Choose a post's time link, which is its permalink.
- Open an address such as `/forum/t/2-welcome-to-koru` or `/forum/p/23` directly.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.
- `Welcome to Koru` is topic 2 in `Announcements`, with 25 posts. Their bodies read
  `Welcome to Koru, post 1.` to `Welcome to Koru, post 25.`, by `Ada` (odd) and `Grace` (even).

- **Open from the forum.** Run `scripts/browser <run> goto /forum/f/3-announcements` and
  `scripts/browser <run> click --role link --name "Welcome to Koru"`. `now:` ends in `/forum/t/2-welcome-to-koru`
  and the outline has `heading "Welcome to Koru" [level=1]`.
- **First page.** Run `scripts/browser <run> outline --path build/verify-evidence/<run>/topic-read-page1.outline.txt`.
  It has 20 `article` entries, from `Welcome to Koru, post 1.` to `post 20.`, and `navigation "Pages"` with the
  text `1` and `link "2"`.
- **Second page.** Run `scripts/browser <run> click --role link --name 2 --exact`. `now:` ends in
  `/forum/t/2-welcome-to-koru/2`, with posts 21 to 25.
- **Breadcrumbs.** Run `scripts/browser <run> click --role link --name Announcements --exact`. `now:` ends in
  `/forum/f/3-announcements`.
- **Permalink.** Find post 23's ID with `scripts/sql.sh <run> "SELECT id FROM koru_posts WHERE topic_id = 2 AND position = 23"`
  (a read, to know which address to open). Run `scripts/browser <run> goto /forum/p/<id>`. Output has
  `redirect: 302 …/forum/p/<id>` and `now:` ends in `/forum/t/2-welcome-to-koru/2#p<id>`.
- **Time link.** On page 2, run `scripts/browser <run> click --role link --name "ago" --nth 2`. `now:` ends in
  `#p<id>` for the third post on the page.
- **Slug redirect.** Run `scripts/browser <run> goto /forum/t/2-old-title/2`. Output has
  `redirect: 301 …/forum/t/2-old-title/2` and `now:` ends in `/forum/t/2-welcome-to-koru/2`.
- **Missing.** Run `scripts/browser <run> goto /forum/t/2-welcome-to-koru/3` and `goto /forum/t/999-nope`. Both
  give `status: 404`.

## Gotchas

- Post IDs depend on seeding order. On a fresh run, post 23 of topic 2 has ID 24 (topic 1's single post is ID 1).
  Look the ID up rather than trusting that.
- Time link names are relative ("1 month ago"). Match on a fragment such as `ago`, with `--nth`.
- A permalink redirect is 302 on purpose (changing `postsPerPage` moves posts). Slug redirects are 301.
- Page 1 has no number in its address. `/forum/t/2-welcome-to-koru/1` redirects to the address without it.
