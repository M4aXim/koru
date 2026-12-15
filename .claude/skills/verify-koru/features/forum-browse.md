# Browse a forum

A forum page lists its topics, pinned ones first, then by latest activity. Each topic shows its title, author,
reply count and last activity. Long lists page by number up to a depth limit (`Config\Koru::$maxTopicListPage`,
default 10). Past that, an "Older topics" link pages on with a cursor. The address carries the forum's ID and
slug, and any other spelling redirects permanently to the right one.

## Sub-features

- `browse-list` lists a forum's topics with author, reply count and last activity.
- `browse-pinned` shows pinned topics first, with a "Pinned" badge.
- `browse-pages` links numbered pages in a `Pages` navigation, marks the current page, and serves `?page=N`.
- `browse-older` shows "Older topics" on the last numbered page when there is more, and pages on with `?before=`.
- `browse-redirect` answers a wrong or old slug with a 301 to the canonical address, keeping the query string.
- `browse-missing` answers an unknown forum, a category's ID, or a page past the end with 404.
- `browse-empty` shows an empty state for a forum with no topics.

## How to get to it (user POV)

- Choose a forum's link on the category index (`koru.home` set to `index`).
- Choose a sub-forum link under a forum on the index.
- Choose the forum's link in a topic page's `Breadcrumbs` navigation.
- Open an address such as `/forum/f/4-help` directly, or an old link with a different slug.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.
- `Help` (ID 4) has 30 topics, `Help topic 30` the newest. `Announcements` (ID 3) has the pinned
  `Welcome to Koru` and the more recent `Release notes`. `Lounge` (ID 7) has none.

- **From the index.** Run `scripts/site-env.sh <run> koru.home index`, `scripts/browser <run> goto /forum` and
  `scripts/browser <run> click --role link --name Help --exact`. `now:` ends in `/forum/f/4-help` and the outline
  has `heading "Help" [level=1]`.
- **List and first page.** Run `scripts/browser <run> outline --path build/verify-evidence/<run>/forum-browse-page1.outline.txt`.
  The topic list holds 25 links, `Help topic 30` first and `Help topic 06` last, each followed by `Ada` and
  `0 replies`. `navigation "Pages"` has the text `1` (current) and `link "2"`.
- **Next page.** Run `scripts/browser <run> click --role link --name 2 --exact`. `now:` ends in `?page=2`. The list
  holds `Help topic 05` to `Help topic 01`, and `Pages` has `link "1"` and the text `2`.
- **Pinned first.** Run `scripts/browser <run> goto /forum/f/3-announcements`, then `outline`. The first list item
  has the text `Pinned` and `link "Welcome to Koru"`, above the newer `Release notes`.
- **Slug redirect.** Run `scripts/browser <run> goto "/forum/f/4-old-name?page=2"`. Output starts with
  `redirect: 301 …/forum/f/4-old-name?page=2` and `now:` is `…/forum/f/4-help?page=2`.
- **Older topics.** Make pages short as a site owner would: `scripts/site-env.sh <run> koru.topicsPerPage 2`.
  Run `scripts/browser <run> goto "/forum/f/4-help?page=10"`, then `outline --role navigation --name Pages`. It has
  `link "1"`, the text `…`, `link "8"`, `link "9"`, the text `10` and `link "Older topics"`. Run
  `scripts/browser <run> click --role link --name "Older topics"`. `now:` has `?before=` and the list starts at
  `Help topic 10`.
- **Past the limit.** Run `scripts/browser <run> goto "/forum/f/4-help?page=11"`. `status: 404`.
- **Missing.** Run `scripts/browser <run> goto /forum/f/999-nope` and `goto /forum/f/2-community` (a category).
  Both give `status: 404`.
- **Empty forum.** Run `scripts/browser <run> goto /forum/f/7-lounge`. `heading "Lounge"`, then
  `paragraph: No topics in this forum yet.`, with no `Pages` navigation.
- **Restore.** Run `scripts/site-env.sh <run> koru.topicsPerPage` and `scripts/site-env.sh <run> koru.home`.

## Gotchas

- `--name 2` without `--exact` also matches `Help topic 02` and others. Always use `--exact` for page numbers.
- The current page is plain text, not a link. Clicking it is a miss, and that is correct.
- The seed has 30 topics, too few to reach the "Older topics" cursor at the default 25 a page. Set
  `koru.topicsPerPage 2` as above. Without it the journey fails at that step, and that failure is about the
  seed, not Koru.
- Topic order comes from last activity. A journey that adds a post to a topic moves it to the top.
