# Tags

Admins manage tags under **Tags** in the Bonfire admin, each with a name, a slug and an optional colour. A topic carries
up to five, shown as links on its row in every topic list and under its title. A tag's page at `/forum/tag/<slug>` lists
the topics with it, from every forum the visitor can see, by last activity.

## Sub-features

- `tags-admin` lists, creates, edits and deletes tags. An empty slug is made from the name.
- `tags-validate` refuses a slug that isn't 1 to 30 lowercase letters, digits and hyphens, a slug that is taken, and a
  colour that isn't a hex code.
- `tags-show` shows a topic's tags on the feed, the forum page, the tag page and the topic page.
- `tags-page` lists a tag's topics and pages on with an "Older topics" link (`?before=`).
- `tags-empty` shows "No topics with this tag yet." for an unused tag. An unknown slug is a 404.

## How to get to it (user POV)

- Sign in at `/login`, then choose `Tags` in the admin sidebar.
- Choose a tag on a topic's row or page.
- Open `/forum/tag/<slug>` directly.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.
- Signed in as the superadmin (see SKILL.md, "Signing in to the admin").

- **Create.** Run `scripts/browser <run> goto /admin/tags/new`, then
  `fill --role textbox --name Name --value "Getting started"`, `fill --role textbox --name Colour --value "#2fa568"`
  and `click --role button --name Save --exact`. `now:` ends in `/admin/tags/1` and the outline has
  `textbox "Slug": getting-started`.
- **Refuse.** On `/admin/tags/new`, fill Name `Other` and Slug `Getting Started`, and Save. The outline has
  `A slug is 1 to 30 lowercase letters, digits and hyphens.` With Slug `getting-started` it has
  `Another tag has the slug “getting-started”.`
- **Empty page.** Run `scripts/browser <run> goto /forum/tag/getting-started`. `status: 200`,
  `heading "Getting started" [level=1]` and `No topics with this tag yet.`
- **Tag the topics.** Nothing in the UI tags a topic yet, so set the precondition:
  `scripts/sql.sh <run> "INSERT INTO koru_topic_tags (topic_id, tag_id) SELECT id, 1 FROM koru_topics"`.
- **Follow a tag.** Run `goto /forum`, then `click --role link --name "Getting started" --nth 0`. `now:` ends in
  `/forum/tag/getting-started`. The list starts at `Help topic 30`, and each row has a `list "Tags"`.
- **Page on.** Run `click --role link --name "Older topics"`. `now:` ends in `?before=<id>`, and the list ends with
  `Welcome to Koru`.
- **Topic page.** Run `goto /forum/t/2-welcome-to-koru`. A `list "Tags"` with `link "Getting started"` follows the title.
- **Unknown tag.** Run `goto /forum/tag/nope`. `status: 404`.
- **Delete.** On `/admin/tags`, run `click --role button --name Actions --nth 0`, then
  `click --role button --name Delete --nth 0`, then, in the dialog, `click --role button --name Delete`. The list is
  empty, `SELECT COUNT(*) FROM koru_topic_tags` is 0, and `/forum` shows no tags.

## Gotchas

- This journey changes data: clean up and relaunch before a recipe that needs the Baseline.
- The tag's colour is a dot before its name, drawn in CSS, so it is not in the outline. Take a screenshot to prove it.
