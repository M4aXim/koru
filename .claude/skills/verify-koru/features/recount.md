# Rebuild counters

`php spark koru:recount` rebuilds every forum, topic and member counter and the last-post pointers from the
posts themselves. A site owner runs it after an import, or when counts shown on the forum pages drift from the
real number of topics and posts.

## Sub-features

- `recount-forums` resets each forum's topic and post counts and its last post.
- `recount-topics` resets each topic's reply count and its first and last post.
- `recount-output` prints `Counters rebuilt.` and exits 0.

## How to get to it (user POV)

- Run `php spark koru:recount` on the server. Here: `scripts/spark.sh <run> koru:recount`.
- It is listed under `Koru` in `php spark list`.

## Driving it with scripts/spark.sh

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.
- Counters that are wrong. A user can't make them wrong from the UI yet, so set that up with `sql.sh`. That is a
  precondition, not the action under test.

- **Listed.** Run `scripts/spark.sh <run> list`. Output has `koru:recount` under `Koru`.
- **Break the counts.** Run `scripts/sql.sh <run> "UPDATE koru_forums SET topic_count = 99, post_count = 0 WHERE id = 3"`
  and `scripts/sql.sh <run> "UPDATE koru_topics SET reply_count = 0 WHERE id = 2"`.
- **See them broken.** Run `scripts/site-env.sh <run> koru.home index` and `scripts/browser <run> goto /forum`.
  `Announcements` shows `99 topics 0 posts`. Then `goto /forum/f/3-announcements`: `Welcome to Koru` shows
  `0 replies`.
- **Recount.** Run `scripts/spark.sh <run> koru:recount; echo "exit=$?"`. Output has `Counters rebuilt.` and
  `exit=0`.
- **See them fixed.** Reload both pages. `Announcements` shows `2 topics 26 posts`, and `Welcome to Koru` shows
  `24 replies`. Read the rows too: `scripts/sql.sh <run> "SELECT topic_count, post_count FROM koru_forums WHERE id = 3"`
  gives 2 and 26.
- **Restore.** Run `scripts/site-env.sh <run> koru.home`.

## Gotchas

- The command prints CodeIgniter's banner first. Assert on `Counters rebuilt.` and the exit code, not on the
  whole output.
- Page output reflects stored counters, so reload after the recount. A browser tab left open still shows the
  old numbers.
