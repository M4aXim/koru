# Pressure mode

When the forum is overloaded, guests get only pages that are already cached, and a short 503 page for the rest. Members
notice nothing. An admin switches it on and off, or the load does.

## Sub-features

- `pressure-admin` switches it on and off at **Pressure mode** in the admin.
- `pressure-cli` does the same with `koru:pressure on|off|status`.
- `pressure-guest` gives guests cached pages with a 200, and a 503 with `Retry-After` for others.
- `pressure-member` gives members every page.
- `pressure-auto` switches it on when many visitors are throttled or pages are slow, and off after a cool-down.

## How to get to it (user POV)

- In the admin, choose `Pressure mode` in the sidebar under Tools.
- Run `php spark koru:pressure` on the server.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.
- The site is in production mode, as the debug toolbar keeps pages out of the cache. Set it and restart the server as in
  [Forum home](./forum-home.md), "No cookie for guests".
- `<base>` is the `BASE_URL` in `build/verify/<run>/run.env`.

- **Fill the cache.** Run `curl -s -o /dev/null <base>/forum/f/4-help`.
- **Switch on in the admin.** Sign in (SKILL.md, "Signing in to the admin"), `goto /admin/tags`,
  `click --role button --name Tools`, `click --role link --name "Pressure mode"` and
  `click --role button --name "Switch on"`. The page says `Pressure mode is on until you switch it off.`
- **Guest.** `curl -s -D - -o /dev/null <base>/forum/f/4-help` has `200`. `curl -s -D - <base>/forum/f/7-lounge` has `503`,
  `Retry-After: 300` and `The forum is very busy right now.` So does `<base>/forum?before=20`.
- **Member.** Still signed in, `scripts/browser <run> goto /forum/f/7-lounge` prints `status: 200`.
- **Switch off on the command line.** `scripts/spark.sh <run> koru:pressure off` prints `Pressure mode is off.`, and the
  guest's request for `/forum/f/7-lounge` has `200`. `koru:pressure on` and `koru:pressure status` print that it's on.
- **By itself.** With it off, run `scripts/site-env.sh <run> koru.pressureLimits.seconds 0.001`, then
  `curl -s -o /dev/null "<base>/forum/f/7-lounge?n=[1-25]"`. `koru:pressure status` prints
  `The load switched pressure mode on.` and when it ends.
- **Restore.** Run `scripts/site-env.sh <run> koru.pressureLimits.seconds`, `scripts/spark.sh <run> koru:pressure off` and
  `scripts/site-env.sh <run> CI_ENVIRONMENT development`, and restart the server.

## Gotchas

- On the dashboard, `Pressure mode` also matches a line of the log widget. Start from another admin page.
- `cache:clear` empties the page cache, so every guest page is a 503 until pressure mode is off. It also ends pressure
  mode that the load switched on, but not what an admin chose.
- In `development`, no page is ever cached, so every guest page is a 503.
