# Manage forums in the admin

Site admins manage the forum tree in the Bonfire admin under **Forums**: a sortable, searchable list showing each
forum's parent, type and position, and a form to create or edit a category, forum or link forum. A forum left
without a slug gets one made from its title. Saved changes show on the public index.

## Sub-features

- `admin-list` lists every forum with Title, Parent, Type and Position, sortable by column, with a search box.
- `admin-create` creates a category, forum or link forum, filling only the fields a user needs.
- `admin-create-slug` makes a slug from the title when Slug is left empty.
- `admin-edit` changes a forum's title, parent or position and shows it on the public index.
- `admin-validate` refuses a link forum without a link address, and a parent that would make a loop.
- `admin-access` sends a signed-out visitor to `/login`.

## How to get to it (user POV)

- Sign in at `/login`, then choose `Forums` in the admin sidebar.
- Open `/admin/forums` directly. Signed out, it redirects to `/login`.
- Choose `New` on the Forums list, or a forum's title to edit it.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.
- Signed in as the superadmin (see SKILL.md, "Signing in to the admin").

- **Signed out.** Before signing in, run `scripts/browser <run> goto /admin/forums`. Output has
  `redirect: 302 …/admin/forums` and `now:` ends in `/login`.
- **Reach the list.** After signing in you land on `/admin`, not the page you asked for. Choose the sidebar's
  Forums link: run `scripts/browser <run> click --role link --name Forums --nth 0`. `now:` ends in
  `/admin/forums`. `outline --role main` has `heading "Forums"`, `link "New"`, `searchbox "Search"` and a table
  with 7 rows, from `Feedback` to `Lounge`, and the text `Showing 7 of 7`.
- **Open the form.** Run `scripts/browser <run> click --role link --name New --exact`. `now:` ends in
  `/admin/forums/new`. The form has `combobox "Type"`, `textbox "Title"`, `textbox "Slug"`, `combobox "Parent"`,
  `spinbutton "Position"`, `textbox "Link address"`, `switch "Open for new topics"` and `textbox "Description"`.
- **Create with only what's needed.** Run `scripts/browser <run> select --name Type --option Forum`,
  `fill --role textbox --name Title --value "Show and tell"` and `select --name Parent --option Community`. Leave
  Slug and Position empty. A save bar with `Unsaved changes` and `button "Save"` appears. Run
  `scripts/browser <run> click --role button --name Save --exact`. The page becomes the forum's edit page,
  `/admin/forums/<id>`, with `textbox "Slug": show-and-tell`.
- **Check the row.** Run `scripts/sql.sh <run> "SELECT id, type, title, slug, parent_id, position, depth FROM koru_forums WHERE title = 'Show and tell'"`.
  One row: `forum`, slug `show-and-tell`, `parent_id` 2, `depth` 1.
- **Check the public index.** Run `scripts/site-env.sh <run> koru.home index` and `scripts/browser <run> goto /forum`.
  Community lists `Show and tell` with `0 topics 0 posts` and `No posts yet`.
- **Link forum needs an address.** Open `New`, choose Type `Link`, fill Title `Docs`, leave `Link address` empty
  and Save. The form stays at `/admin/forums/new`, and below `textbox "Link address"` the outline has
  `paragraph: A link forum needs an http or https address.` `sql.sh` finds no `Docs` row.
- **Edit.** From the list, run `scripts/browser <run> click --role link --name Lounge --exact`, then
  `fill --role textbox --name Title --value "Lounge bar"`, then `click --role button --name Save --exact`. The
  public index shows `Lounge bar` under Off topic.
- **Search.** On the list, run `scripts/browser <run> fill --role searchbox --name Search --value Help`, then
  `press --key Enter`. The table shows only `Help`.
- **Restore.** Run `scripts/site-env.sh <run> koru.home`. This journey changes data: clean up and relaunch before
  a recipe that needs the Baseline.

## Gotchas

- **Known failure (at commit 71b977a):** "Create with only what's needed" fails. Leaving Position empty makes
  the save fail with a 500 page titled `CodeIgniter\Database\Exceptions\DatabaseException`, and the site log
  (`build/verify/<run>/site/writable/logs/`) has `NOT NULL constraint failed: koru_forums.position`. The form
  sends an empty Position as NULL. Report it as a failure. Don't fill Position to make the journey pass. To go
  on to the later steps, fill Position (`fill --role spinbutton --name Position --value 4`); that path saves.
- **Unexplained (at commit 71b977a):** after a failed validation, the New form shows two `alert` entries
  reading `no more rows available`, one above the fields and one at the end, next to the real error. Record it
  in a finding. Its cause has not been traced.
- On the dashboard, `Forums` names two links: the sidebar's and a widget's. `--nth 0` is the sidebar.
- The `Open for new topics` switch starts **off** on the New form, so a forum created without touching it is
  saved closed (`is_open` 0). Note it when checking the row.
- The Save button only shows after a field changes, and its name is exactly `Save`. Use `--exact`.
- Sidebar link names start with an icon glyph (`" Forums"`). Use the default substring match.
- The Parent dropdown lists every forum, categories and link forums included, sorted by title.
- The admin's success message is transient. Prove a save by the edit page's values, the row and the public
  index, not by the message.
