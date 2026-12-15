# Request limits

Each visitor gets a number of requests a minute on the public forum, by tier and by kind of request. Over the limit they
get a short 429 page, or a "Slow down" toast when htmx made the request. Admins see who it happens to in the
**Throttled visitors** dashboard widget.

## Sub-features

- `limits-page` answers a guest over the limit with a 429, a `Retry-After` header and one line of text.
- `limits-kinds` gives `?before=` pages a budget of their own.
- `limits-toast` shows "Slow down — try again in N s." for 6 seconds, and leaves the page and its address alone.
- `limits-bypass` never limits a superadmin.
- `limits-widget` lists the most throttled addresses and members of the last 24 hours on the dashboard.

## How to get to it (user POV)

- Open or reload forum pages quickly, or choose the tabs of the feed.
- In the admin, choose `Customize` on the dashboard, then `Add widget`, then `Throttled visitors`.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes. The browser is signed out.
- `<base>` is the `BASE_URL` in `build/verify/<run>/run.env`.

- **Default limit.** Run `curl -s -o /dev/null -w "%{http_code}\n" "<base>/forum/f/7-lounge?n=[1-400]" | sort | uniq -c`.
  It has both `200` and `429` lines. Then `curl -s -D - <base>/forum/f/7-lounge` has `429`, `Retry-After` and
  `Too many requests. Slow down and try again in a moment.`
- **Its own budget.** Run `curl -s -o /dev/null -w "%{http_code}" "<base>/forum?before=20"` right after: `200`.
- **Toast.** Run `scripts/site-env.sh <run> koru.throttle.guest.read 2` and `scripts/spark.sh <run> cache:clear`. Then
  `scripts/browser <run> goto /forum`, `click --role link --name Unanswered` and `click --role link --name Recent`.
  `read --role status` has `Slow down — try again in`, and `where` still ends in `?tab=unanswered`.
- **Bypass.** Sign in (SKILL.md, "Signing in to the admin"). Run `scripts/site-env.sh <run> koru.throttle.staff.read 1`,
  then `scripts/browser <run> goto /forum` three times. Each prints `status: 200`.
- **Widget.** Run `scripts/browser <run> viewport --width 1900 --height 900`, `goto /admin`,
  `click --role button --name Customize`, `click --role button --name "Add widget" --nth 0`,
  `click --role button --name "Add Throttled visitors"`, `click --role button --name "Save layout"` and `goto /admin`.
  Under `heading "Throttled visitors"`, the outline has a `listitem` with an address, `Pages` and a count.
- **Restore.** Run `scripts/site-env.sh <run> koru.throttle.guest.read`, the same for `koru.throttle.staff.read`, and
  `viewport --width 1280 --height 720`.

## Gotchas

- A budget refills while you use it, 2 requests a second for guests. A slow loop of 130 requests never reaches the limit.
- The browser and `curl` share one guest budget, as both come from one address. `cache:clear` refills it.
- Budgets are spent by other recipes too. If one gets an unexpected 429, run `cache:clear`.
- At 1280 wide, Bonfire's widget library covers the save button, so `click` times out. Use the wider viewport.
- The site's log starts with lines from PHPUnit runs, copied with the app skeleton. Compare times before counting.
