# Koru verification map

This folder is the maintained source for verifying what a Koru user can see and do. Read this index before
driving the app, then use the matching feature file as the recipe. Script paths are relative to
`.claude/skills/verify-koru/`, and `<run>` is your run ID.

## Baseline preconditions

- A fresh run from `scripts/launch.sh <run>`, which serves Koru at the `BASE_URL` in `build/verify/<run>/run.env`.
- `scripts/doctor.sh <run>` passes every check.
- `scripts/browser <run> start` has been run.
- The seeded forum tree is as listed in SKILL.md, "Baseline": Feedback, Community (Announcements, Help,
  Project site), Off topic (Lounge). Forum and topic IDs are stable on a fresh run.
- `koru.home` is unset, so the home page is the `feed` view.
- Never drive a run that this session did not launch.

## Driving conventions

- Start every recipe from the Baseline unless its preconditions say otherwise.
- Find things by role and accessible name through `scripts/browser`. No CSS selectors, no coordinates.
- Treat every command as literal. Keep quoted names and flags unchanged.
- Set site configuration only with `scripts/site-env.sh`, the way a site owner edits `.env`. Unset it when the
  recipe is done.
- Use `scripts/sql.sh` to read side effects, or to set a precondition a user can't reach yet. Never use it as
  the action under test.
- A journey that changes data leaves the run off-Baseline. Clean up and relaunch before a recipe that needs the
  Baseline.

## Proof and skip reporting

- Capture the user action and the resulting state, not only the final screen.
- UI proof is an outline saved with `outline --path`, plus the harness output of each step. Add a screenshot
  only when the claim is visual.
- CLI proof is the command, its output and its exit code.
- Proof of a change is a second, read-only view of the stored value: `sql.sh`, or the public page that shows it.
- Save everything under `build/verify-evidence/<run>/`, named `<feature-id>-<step>.<ext>`.
- Report an unreachable path with the command you tried and the precondition that wasn't met.
- Don't report an entry point as verified through a different one. The map lists every entry point. Proving one
  is a partial proof.

## Feature entry contract

Each feature file starts with an H1 title and one paragraph describing the user-visible behavior. It then uses
exactly four H2 sections, in this order:

1. `Sub-features` lists short IDs, with one line for each behavior.
2. `How to get to it (user POV)` lists every user entry point.
3. `Driving it with <harness>` names the feature's main harness (`scripts/browser`, or `scripts/spark.sh` for a
   command), starts with `Preconditions:` and uses labeled bullets that pair each user action with an exact
   command and an observable result.
4. `Gotchas` lists traps that can waste or invalidate a verification run.

Keep implementation details out of the map. Name only user paths, stable handles, required state, commands and
observable proof.

## Features

- [Forum home](./forum-home.md) covers the feed and category-index home pages, the navigation rail and the
  narrow-screen menu.
- [Browse a forum](./forum-browse.md) covers a forum's topic list, pinned topics, numbered pages, the "Older
  topics" cursor and slug redirects.
- [Read a topic](./topic-read.md) covers topic pages, breadcrumbs, post pages and post permalinks.
- [Start topics and reply](./posting.md) covers the forms to post with, Markdown, what happens to a post that is refused or
  fails, and counters.
- [Manage forums in the admin](./admin-forums.md) covers the Bonfire admin's Forums list, create, edit and
  validation.
- [Restrict a forum to groups](./forum-access.md) covers the admin's Access tab, and what people outside and inside the
  groups see.
- [Tags](./tags.md) covers the admin's Tags screens, tags on topic rows and topic pages, and each tag's page.
- [Request limits](./request-limits.md) covers the 429 page, the "Slow down" toast and the dashboard widget that lists who
  is throttled.
- [Crawlers](./crawlers.md) covers robots.txt, the sitemap, canonical addresses, and allowing, throttling, blocking and
  verifying bots.
- [Guest page cache](./guest-cache.md) covers the cache headers, 304s, and changes that reach guests at once.
- [Pressure mode](./pressure-mode.md) covers the admin page, the `koru:pressure` command, and what guests and members get
  while it's on.
- [Rebuild counters](./recount.md) covers the `koru:recount` command.
