# Restrict a forum to groups

A site admin can restrict any forum or category to certain groups, on the **Access** tab of its edit page. For each
group, and for everyone, the admin ticks View, Start topics and Reply. The forums under it inherit the restriction.
Visitors who can't view a forum get a 404 for it and its topics, and it appears in no list, count or menu.

## Sub-features

- `access-tab` shows the restriction switch and one row of checkboxes for each group on the forum's Access tab.
- `access-restrict` hides a restricted category, its forums and their topics from everyone outside its groups.
- `access-group` shows them to a member of a ticked group.
- `access-buttons` shows `New topic` and `Reply` only to members who may use them.
- `access-off` opens the forum again when the switch is turned off.

## How to get to it (user POV)

- In the admin, choose `Forums`, then a forum's title, then the `Access` tab.
- Open `/admin/forums/<id>/access` directly.
- As a visitor, open `/forum`, a forum or a topic, with a direct link too.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.
- Signed in as the superadmin (see SKILL.md, "Signing in to the admin"). A guest's view is checked with `curl`, which
  has no session. `<base>` is the `BASE_URL` in `build/verify/<run>/run.env`.

- **Buttons before.** Run `scripts/browser <run> goto /forum/f/4-help`. The outline has `button "New topic" [disabled]`.
  `curl -s <base>/forum/f/4-help` has no `koru-button`.
- **Open the tab.** Run `scripts/browser <run> goto /admin/forums/2`, then
  `scripts/browser <run> click --role link --name Access --exact`. `now:` ends in `/admin/forums/2/access`. The outline
  has `switch "Restrict this forum to groups"`, off, and a table whose first row is `Everyone, guests included`.
- **Restrict Community to beta users.** Run
  `scripts/browser <run> check --role switch --name "Restrict this forum to groups"`, then
  `check --role checkbox --name "Beta User: View"`, then `click --role button --name Save --exact`. The page comes back
  with both still on. `scripts/sql.sh <run> "SELECT * FROM koru_forum_access"` has a `beta` row with `can_view` 1 and a
  `*` row of zeros, both for forum 2.
- **Outside the group.** The superadmin isn't in the group. Run `scripts/browser <run> goto /forum`. The feed lists only
  `Dark mode please`, and the rail has no `Community`. `goto /forum/f/4-help` and `goto /forum/t/2-welcome-to-koru` print
  `status: 404`. With `curl -s -o /dev/null -w "%{http_code}"`, a guest gets 404 for both too.
- **In the group.** On the Access tab, check `Super Admin: View` and Save. `goto /forum/f/4-help` prints `status: 200`
  and has no `New topic` button, since only View is ticked. A guest still gets 404.
- **Open it again.** On the Access tab, run
  `scripts/browser <run> check --role switch --name "Restrict this forum to groups" --off` and Save. `sql.sh` finds no
  rows in `koru_forum_access`, and a guest gets 200 for `/forum/f/4-help`.

## Gotchas

- Turning the switch off and saving forgets what was ticked.
- `New topic` and `Reply` are disabled until posting exists. That is by design.
- No group is exempt, so a superadmin gets a 404 on the public site unless their group is ticked.
- Change access only through the tab. A row written with `sql.sh` doesn't show until
  `scripts/spark.sh <run> cache:clear`, because access and guests' pages are cached.
- The 404 page is CodeIgniter's development error page, and `console` logs it as an HTTP 404.
