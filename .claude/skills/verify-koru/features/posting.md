# Start topics and reply

Signed-in members start a topic from a forum's `New topic` link and reply from the form at the end of a topic page. Posts are
Markdown. A post with something wrong comes back in the form, with the reason. The form works over htmx, and without
JavaScript as a normal form.

## Sub-features

- `posting-topic` starts a topic at `/forum/f/<id>-<slug>/new` and lands on it.
- `posting-reply` adds a reply and lands on it, on whatever page it falls.
- `posting-markdown` shows Markdown as formatting and HTML as text.
- `posting-errors` keeps what was written, and says what is wrong, in the form.
- `posting-failed` keeps the form and shows a message at the bottom when the post gets no proper answer.
- `posting-locked` refuses a reply to a topic locked while the member wrote it.
- `posting-guests` sends guests to the sign-in page, and shows them new posts at once.

## How to get to it (user POV)

- Choose `New topic` on a forum page.
- Write in `Your reply` at the end of any page of a topic, and choose `Reply`.
- Open `/forum/f/4-help/new` directly.

## Driving it with scripts/browser

Preconditions:

- The run is at the Baseline and `scripts/doctor.sh <run>` passes.
- Signed in as the superadmin (see SKILL.md, "Signing in to the admin"), whose username is `admin`. `<base>` is the
  `BASE_URL` in `build/verify/<run>/run.env`.

- **Start a topic.** Run `scripts/browser <run> goto /forum/f/7-lounge`, `click --role link --name "New topic"`,
  `fill --role textbox --name Title --value "Hello, world!"`,
  `fill --role textbox --name Post --value "Some **bold** text and <b>raw</b> HTML"`, wait three seconds, and
  `click --role button --name "Start topic"`. `now:` ends in `/forum/t/34-hello-world`. The outline has `strong: bold` and the text
  `<b>raw</b>`, by `admin`.
- **Reply.** `fill --role textbox --name "Your reply" --value "First reply"`, wait, and
  `click --role button --name Reply --exact`. `now:` ends in `/forum/t/34-hello-world#p<id>`, and the outline has two articles.
- **Reply from another page.** Open `/forum/t/2-welcome-to-koru` (page 1 of 2) and reply. `now:` ends in
  `/forum/t/2-welcome-to-koru/2#p<id>`, and the post is the 26th.
- **Counters.** Run `scripts/sql.sh <run> "SELECT id, reply_count, last_post_id, last_posted_at FROM koru_topics WHERE id IN (2, 34)"`
  and the same for `topic_count, post_count, last_post_id` in `koru_forums`. Then run `scripts/spark.sh <run> koru:recount`.
  The rows are the same.
- **Something wrong.** On a topic, fill `Your reply` and choose `Reply` at once. The outline has an `alert` that starts with
  `That was quick`, and the textbox still has the text. Choose `Reply` again, three seconds after opening the page: it's posted.
- **Locked meanwhile.** Open a topic and fill the reply. Run
  `scripts/sql.sh <run> "UPDATE koru_topics SET status = 'locked' WHERE id = 34"`, then choose `Reply`. The alert says
  `You can’t reply to this topic.`, the text is still there, and no post was added.
- **Signed out meanwhile.** Open a topic, fill the reply, and delete the session with
  `rm build/verify/<run>/site/writable/session/*`. Choose `Reply`. A `status` at the bottom of the page says
  `You’re signed out`, and the text is still there.
- **Without JavaScript.** With `curl` and a cookie jar, sign in, fetch a topic page, and post its form's hidden fields and an empty
  `body` to the form's `action`. The answer is a `422` whole page with the form. With a `body`, it's a `303` to `/forum/p/<id>`.
- **Guests.** `curl -s <base>/forum/f/7-lounge` lists `Hello, world!` right after it's posted.
  `curl -s -o /dev/null -w "%{http_code} %{redirect_url}" <base>/forum/f/7-lounge/new` prints `302 <base>/login`.

## Gotchas

- A form sent within three seconds of opening its page is refused. Between two commands of the harness, less than that can pass.
- Fields have the browser's own `required` check, so an empty reply never leaves the page. Use `curl` for the server's answer.
- On a fresh run, the first new topic has ID 34.
- The hidden `Leave this field empty` field isn't in the outline. That is by design.
