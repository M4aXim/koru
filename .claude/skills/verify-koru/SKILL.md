---
name: verify-koru
description: Launch and drive Koru, the Bonfire 2 forum package, in a real throwaway Bonfire site to prove a change works. Covers the public forum pages (/forum, forums, topics, post links), the Bonfire admin's Forums manager, and the koru:recount command. Use it to verify a feature or bug fix in the running app rather than only in PHPUnit, or when /pixie:walk needs a harness.
---

# Verify Koru

Koru is a package, not an app. This skill builds a throwaway Bonfire site in
`build/verify/<run-id>/site/` (gitignored) that loads **this checkout** of Koru
through a link to the repo's `vendor/`, seeds a small fixed forum, and serves it
from a Docker container on a free port. You drive it with a headless Chromium
that stays open between commands.

All paths below are relative to this skill folder,
`.claude/skills/verify-koru/`. Every script takes the run ID first, because shell
state does not carry between Bash calls. Pick a short ID, such as `v1`.

Surfaces, in order of importance:

1. **Public forum** (web): `/forum`, `/forum/f/<id>-<slug>`, `/forum/t/<id>-<slug>[/<page>]`, `/forum/p/<post-id>`.
2. **Bonfire admin** (web): `/admin/forums` (list, new, edit), behind `/login`.
3. **CLI**: `php spark koru:recount`, through `scripts/spark.sh`.

The feature map in [`features/README.md`](features/README.md) has the recipes. Read it before driving.

## Launch

```bash
scripts/launch.sh v1
```

It takes about 5 seconds once the Docker image is built (the first build takes a few minutes). It:

1. builds the `koru-verify:php8.4` image from the repo's `Dockerfile` (no local PHP needed);
2. copies CodeIgniter's app skeleton into `build/verify/v1/site/` and links `site/vendor` to the repo's `vendor/`;
3. starts container `koru-verify-v1`, publishing a free port on `127.0.0.1`;
4. runs `php spark bf:install` and `bf:install --continue` with scripted answers (SQLite, superadmin), which migrates every namespace, Koru's included, and applies permissions;
5. seeds the fixed forum (`templates/VerifySeeder.php`, copied into the site) and rebuilds counters;
6. starts `php spark serve` and waits until `/forum` returns Koru's shell.

**Ready** is the last line: `ready: run v1 at http://localhost:<port>/forum (admin: …, admin@koru.test / verify-Koru-2026)`.
The port, URL and credentials are also in `build/verify/v1/run.env`. If launch fails, it prints the tail of
`build/verify/v1/install.log`. Run cleanup before trying again with the same ID.

Then start the browser for the run:

```bash
scripts/browser v1 start        # headless Chromium at 1280x720, kept open between calls
```

Two runs can go side by side: each has its own folder, container, database, port and browser.
Never drive a run you did not launch.

### Baseline

After launch the site has:

- superadmin `admin@koru.test` / `verify-Koru-2026`;
- `Config\Koru::$home` at its default, `feed`, so `/forum` shows the empty "No discussions yet." page;
- this forum tree (IDs are stable on a fresh run):

| ID | Title | Type | Parent | Content |
|---|---|---|---|---|
| 1 | Feedback | forum | (top level) | 1 topic: "Dark mode please" |
| 2 | Community | category | (top level) | |
| 3 | Announcements | forum | Community | "Welcome to Koru" (topic 2, pinned, 25 posts, 2 pages), "Release notes" (topic 3) |
| 4 | Help | forum | Community | 30 topics "Help topic 01"…"Help topic 30", newest first, 2 pages |
| 5 | Project site | link | Community | links to `https://example.com/` |
| 6 | Off topic | category | (top level) | |
| 7 | Lounge | forum | Off topic | no topics |

To get back to the Baseline after a journey that changed data, clean up and launch a new run. Undoing by hand misses things.

## Doctor

Run it first, and again whenever anything looks off. It only reads.

```bash
scripts/doctor.sh v1
```

It checks: the container is up and labelled for this run; the port is published by that container; `/forum`
serves Koru's shell and `koru.css` loads; the site runs this checkout (and says which commit, and whether
uncommitted changes are included); the seeded forums and admin account exist; the browser answers, if started.
Any `FAIL` line exits 1. Fix it or relaunch before trusting what you see.

## Drive

### Browser: `scripts/browser <run> <cmd> [flags]`

Find things by **role and accessible name**, the way a screen reader would. No CSS selectors, no coordinates.
Names match as a case-insensitive substring unless you add `--exact`. Every action prints what it did and the
page it left you on (`now:` URL and `title:`), plus any window or dialog that opened. A miss is an error with
exit code 1: no match, more than one match (it lists them and asks for `--exact` or `--nth N`), a covered or
disabled target, or an unknown command. A miss also lists the names of that role on the page.

| Command | What it does |
|---|---|
| `goto /forum/f/4-help` | Opens a path (or full URL). Prints each redirect hop with its status, then the final status and URL. |
| `outline [--role R --name N] [--path FILE]` | Role/name tree of the page, or of one element (`--role navigation --name Pages`). Hidden content (closed popover, `aria-hidden`) is left out. Names are not shortened. Save it with `--path`. |
| `click --role link --name "Help"` | Clicks and waits for the page to load. `--text "…"` targets plain text instead. `--accept-dialog` accepts a confirm/alert. By default dialogs are dismissed, and the output says so. |
| `fill --role textbox --name Title --value "…"` | Replaces a field's value and prints the value it now holds. Works for `spinbutton` too. |
| `clear --role textbox --name Slug` | Empties a field. |
| `type --text "…"` | Types into whatever has focus, key by key, and says which element that was. |
| `press --key Tab` | Presses a key (`Tab`, `Enter`, `Escape`, `Backspace`, `Control+a`) and prints what has focus afterwards. Tab moves focus, so the field you left blurs. |
| `select --name Type --option Forum` | Chooses an option in a `<select>` (role `combobox`) by its visible label. A missing option is an error. |
| `check --role switch --name "Open for new topics" [--off]` | Turns a checkbox or switch on (or off) and prints the state it ends in. |
| `select-text --text "post 3"` | Selects the first visible stretch of text, as a mouse drag would. |
| `read --role navigation --name Breadcrumbs` | Prints the visible text of one element. |
| `screenshot --path FILE [--full]` | Saves a PNG at 1280x720 (or the full page). |
| `viewport --width 400 --height 800` | Resizes the page, for the narrow layout. |
| `windows` / `window --index N` | Lists open tabs and switches between them. |
| `console` | Console errors and warnings and every HTTP response ≥ 400 since the last call, then clears them. |
| `where` | The current URL and title. |
| `stop` | Closes the browser. |

Signing in to the admin:

```bash
scripts/browser v1 goto /login
scripts/browser v1 fill --role textbox --name "Email Address" --value admin@koru.test
scripts/browser v1 fill --role textbox --name Password --value verify-Koru-2026
scripts/browser v1 click --role button --name Login      # lands on /admin
scripts/browser v1 click --role link --name Forums --nth 0   # the sidebar's Forums link
```

What the harness can't do: right-click menus, drag and drop, file pickers, OS tooltips, hover-only states. Log
those as harness limits, not as problems with Koru. There is no native menu bar or second window to report:
this is a web app.

### Other helpers

| Script | Use |
|---|---|
| `scripts/sql.sh <run> "SQL"` | One statement against the run's SQLite database, rows printed as JSON. Use it to **check side effects** (the row a form wrote) and to set up a precondition a user can't reach yet. Never use it as the action you are proving. |
| `scripts/spark.sh <run> <command> [args]` | `php spark …` in the site, as a site owner runs it on their server. Prints the output and returns its exit code. |
| `scripts/site-env.sh <run> <key> [value]` | Sets or removes one `.env` setting, as a site owner configures Koru, such as `koru.home index`. Takes effect on the next request. |
| `curl -s http://localhost:<port>/…` | Raw HTML and status codes, when you need headers or markup rather than the accessible view. |

## Evidence

Save proof under `build/verify-evidence/<run>/` (gitignored). Launch creates it, and cleanup never touches it.
Name files `<feature-id>-<step>.<ext>`, such as `forum-browse-page2.outline.txt`.

Proof standards:

- **Drive the real user path.** Click links and buttons, fill forms, run the spark command. Don't call
  controllers, models or test-only routes, and don't write the result you are trying to prove with `sql.sh`.
- **Capture the action and the result.** Keep the harness output of each step (it names what was clicked and
  where you landed) as well as the final state. `scripts/browser v1 click … | tee -a build/verify-evidence/v1/<feature>.log`
  works well.
- **Check side effects as well as the screen.** After an admin save, read the row back with `sql.sh`. After
  `koru:recount`, read the counters. After a redirect, keep the `redirect:` lines from `goto`.
- **Prefer text proof.** Outlines (`outline --path`), `goto` output, SQL rows and command output are cheap to
  read. Save screenshots by path and don't open them unless the claim is visual (layout, the narrow drawer,
  styling). They are 1280x720 at most.
- **Check the console** with `console` at the end of a journey. Expected noise is listed in the Gotchas below.
- **No mocks.** The only stand-ins are the throwaway site and its SQLite database, which is a driver Koru
  supports.

## Cleanup

```bash
scripts/cleanup.sh v1
```

It kills the browser daemon by the PID it recorded, removes only the container with this run's name and label,
and deletes `build/verify/v1/`. It never kills by process name, and it never removes
`build/verify-evidence/v1/`, which it reports as kept. Run it after every run, failed ones included.

## Gotchas

- **First browser start** runs `npm install` in `harness/` (Playwright 1.57.0) and makes sure its Chromium is
  downloaded. Later starts are fast.
- **The site runs your working tree**, uncommitted changes included, because it links to the repo's `vendor/`
  and Docker mounts the repo. PHP reads the files on each request, so edits to `src/` show up without a relaunch.
  New migrations do not: relaunch for those.
- **`vendor/` must exist.** Launch runs `composer install` in Docker if it doesn't.
- **The public theme has no `main` landmark.** Outline the whole page, or scope to `navigation "Pages"`,
  `navigation "Breadcrumbs"` or `complementary "About this forum"`.
- **Admin sidebar names start with an icon glyph**, such as `" Forums"`. Use the default substring match, not
  `--exact`, for those.
- **The admin form's Save button** is in a save bar that appears only after a field changes. Its accessible
  name is exactly `Save`, so use `--exact`.
- **Expected console noise:** `http 404: …/assets/app/css/app~~asset-is-missing.css`. The Bonfire App theme
  links a stylesheet a fresh install doesn't have. It isn't Koru's. Any 404 under `/assets/koru/` is.
- **CodeIgniter's Debug Toolbar** is on, because Bonfire installs in `development`. It is hidden from the outline
  but adds many forms to the DOM. It is one reason the harness never uses CSS selectors.
- **Times are relative** ("2 days ago"), so assert on titles, counts and order, not on time text.
