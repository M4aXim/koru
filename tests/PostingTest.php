<?php

declare(strict_types=1);

/**
 * This file is part of Koru.
 *
 * (c) Lonnie Ezell <lonnieje@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Tests;

use Bonfire\Users\Models\UserModel;
use CodeIgniter\HTTP\Method;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\TestResponse;
use Koru\Entities\Topic;
use Koru\NewPost;
use Koru\PostForm;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ForumFixtures;
use Tests\Support\NameFirst;
use Tests\Support\StageNames;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class PostingTest extends TestCase
{
    use AuthenticationTesting;
    use ForumFixtures;

    private const array HTMX = ['HX-Request' => 'true'];

    protected function setUp(): void
    {
        parent::setUp();

        Time::setTestNow('2026-12-16 12:00:00');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testMembersStartTopicsAndReplyAndTheCountersAreWhatARecountGives(): void
    {
        $forum = $this->makeForum();
        $ada   = fake(UserModel::class, ['username' => 'ada']);
        $ben   = fake(UserModel::class, ['username' => 'ben']);

        $started = $this->signInAs($ada)->submit("forum/f/{$forum}-general/new", [
            'title' => " Hello,\tworld! ",
            'body'  => "Some **bold** and <b>raw</b>\r\n\r\n```php\r\n1 < 2\r\n```",
        ]);

        $topic = (int) $this->db->table('koru_topics')->get()->getRow('id');
        $page  = "forum/t/{$topic}-hello-world";
        $started->assertRedirectTo(site_url($page));
        $this->seeInDatabase('koru_topics', ['id' => $topic, 'title' => 'Hello, world!', 'user_id' => $ada->id, 'author_name' => 'ada']);
        $this->seeInDatabase('koru_posts', [
            'topic_id'       => $topic,
            'position'       => 1,
            'body_source'    => "Some **bold** and <b>raw</b>\n\n```php\n1 < 2\n```",
            'body_format'    => 'markdown',
            'body_html'      => "<p>Some <strong>bold</strong> and &lt;b&gt;raw&lt;/b&gt;</p>\n<pre><code class=\"language-php\">1 &lt; 2\n</code></pre>",
            'body_text'      => "Some bold and <b>raw</b>\n1 < 2",
            'render_version' => 1,
        ]);

        // A deleted post keeps its position.
        $this->makePost($topic, $forum, ['position' => 2, 'user_id' => $ben->id, 'visibility' => 'deleted', 'deleted_at' => '2026-12-16 12:00:00']);
        $replied = $this->signInAs($ben)->submit($page, ['body' => 'Hi Ada'], headers: self::HTMX);
        $reply   = (int) $this->db->table('koru_posts')->where('body_source', 'Hi Ada')->get()->getRow('id');
        $replied->assertStatus(200);
        $replied->assertHeader('HX-Redirect', site_url("forum/p/{$reply}"));

        $this->signInAs($ada)->submit($page, ['body' => 'Hi Ben'])->assertRedirect();
        $this->seeInDatabase('koru_posts', ['topic_id' => $topic, 'position' => 4, 'body_source' => 'Hi Ben', 'user_id' => $ada->id]);

        $counters = $this->counters();
        $this->seeInDatabase('koru_topics', ['id' => $topic, 'reply_count' => 2, 'last_poster_id' => $ada->id]);
        $this->seeInDatabase('koru_forums', ['id' => $forum, 'topic_count' => 1, 'post_count' => 3]);
        $this->seeInDatabase('koru_user_stats', ['user_id' => $ada->id, 'topic_count' => 1, 'post_count' => 2]);
        command('koru:recount');
        $this->assertSame($counters, $this->counters());
    }

    /**
     * @param array<string, string> $fields  what differs from a good reply
     * @param array<string, mixed>  $changes what happens to the topic while the author writes
     */
    #[DataProvider('provideARefusedPostSavesNothingAndKeepsWhatWasWritten')]
    public function testARefusedPostSavesNothingAndKeepsWhatWasWritten(string $message, array $fields = [], int $seconds = 10, array $changes = []): void
    {
        $topic = $this->makeTopic($this->makeForum());
        $this->actingAs(fake(UserModel::class));

        foreach ([[], self::HTMX] as $headers) {
            $form = $this->openForm("forum/t/{$topic}-a-topic");
            Time::setTestNow(Time::now()->addSeconds($seconds));
            $this->db->table('koru_topics')->where('id', $topic)->update($changes + ['status' => 'open']);
            $result = $this->withHeaders($headers)->post($form['path'], $fields + ['body' => 'My <long> {csp-script-nonce} answer'] + $form['hidden']);

            $result->assertStatus(422);
            $result->assertSee($message);
            // CodeIgniter would fill in a `{csp-script-nonce}` that the author wrote.
            $this->assertStringContainsString(str_replace('{', '&#123;', esc($fields['body'] ?? 'My <long> {csp-script-nonce} answer')) . '</textarea>', (string) $result->response()->getBody());
            $this->seeNumRecords(1, 'koru_posts', []);
            $this->seeInDatabase('koru_topics', ['id' => $topic, 'reply_count' => 0]);

            // For the next form.
            $this->db->table('koru_topics')->where('id', $topic)->update(['status' => 'open']);
        }
    }

    /**
     * @return iterable<string, array{0: string, 1?: array<string, string>, 2?: int, 3?: array<string, string>}>
     */
    public static function provideARefusedPostSavesNothingAndKeepsWhatWasWritten(): iterable
    {
        yield 'locked while they wrote' => ['You can’t reply to this topic.', [], 10, ['status' => 'locked']];

        yield 'the trap is filled in' => ['a hidden field that only bots see', ['website' => 'https://spam.test']];

        yield 'sent too soon' => ['That was quick', [], 1];

        yield 'a made-up time' => ['That was quick', ['started' => '1.abc']];

        yield 'blank' => ['Write something first.', ['body' => " \n "]];

        yield 'nothing to see' => ['Write something first.', ['body' => "\u{200B}\u{2060}"]];

        yield 'too long' => ['at most 50,000 characters', ['body' => str_repeat('a', 50001)]];
    }

    public function testWhoMayNotPostGetsNoFormAndCantSendOne(): void
    {
        $forum  = $this->makeForum();
        $closed = $this->makeForum(['title' => 'Closed', 'slug' => 'closed', 'is_open' => 0]);
        $topic  = $this->makeTopic($forum);
        $post   = ['title' => 'Hi', 'body' => 'Hello'];

        $this->get("forum/f/{$forum}-general/new")->assertRedirectTo(url_to('login'));
        $this->assertSame(site_url("forum/f/{$forum}-general/new"), session()->getTempdata('beforeLoginUrl'));
        $this->post("forum/f/{$forum}-general/new", $post)->assertRedirectTo(url_to('login'));
        $this->withHeaders(self::HTMX)->post("forum/t/{$topic}-a-topic/reply", $post)->assertStatus(401);
        $this->withHeaders([]);

        $member = fake(UserModel::class);
        $this->actingAs($member);
        $result = $this->get("forum/f/{$closed}-closed/new");
        $result->assertStatus(403);
        $this->assertStringNotContainsString('<textarea', (string) $result->response()->getBody());

        // All else is in order.
        $post['started'] = $this->openForm("forum/f/{$forum}-general/new")['hidden']['started'];
        Time::setTestNow(Time::now()->addSeconds(10));
        $this->post("forum/f/{$closed}-closed/new", $post)->assertSee(lang('Koru.cantStart'));

        $member->ban();
        auth()->user()->status = 'banned';
        $this->post("forum/f/{$forum}-general/new", $post)->assertSee(lang('Koru.cantStart'));
        $this->post("forum/t/{$topic}-a-topic/reply", $post)->assertSee(lang('Koru.cantReply'));

        // Locked after the checks, in the moment before the reply is saved.
        $stale = model('TopicModel')->findForReading($topic);
        $this->db->table('koru_topics')->where('id', $topic)->update(['status' => 'locked']);
        $this->assertInstanceOf(Topic::class, $stale);
        $this->assertNull(service('koruPosting')->reply($stale, new NewPost($member, 'Hello', '203.0.113.7')));

        $this->seeNumRecords(1, 'koru_posts', []);
    }

    public function testASiteCanRefuseAPostWithItsOwnMessageAndLink(): void
    {
        $forum  = $this->makeForum();
        $topic  = $this->makeTopic($forum);
        $member = fake(UserModel::class, ['username' => 'newcomer']);
        $this->signInAs($member);

        foreach (["forum/f/{$forum}-general/new", "forum/t/{$topic}-a-topic"] as $page) {
            foreach ([[], self::HTMX] as $headers) {
                config('Koru')->postingRule = null;
                $form                       = $this->openForm($page);
                Time::setTestNow(Time::now()->addSeconds(10));
                config('Koru')->postingRule = NameFirst::class;

                $result = $this->withHeaders($headers)->post($form['path'], ['title' => 'Hi', 'body' => 'My answer'] + $form['hidden']);

                $result->assertStatus(422);
                $html = (string) $result->response()->getBody();
                $this->assertStringContainsString('Choose a &lt;display name&gt; first. <a href="https://example.com/profile?a=1&amp;b=2">Choose one</a>', $html);
                $this->assertStringContainsString('My answer</textarea>', $html);
            }

            // The page says so before anything is written.
            $html = (string) $this->withHeaders([])->get($page)->response()->getBody();
            $this->assertStringContainsString('Choose one</a>', $html);
            $this->assertStringNotContainsString('<textarea', $html);
        }

        $this->seeNumRecords(1, 'koru_posts', []);
    }

    /**
     * One signature in fifteen or so starts like `7e1`, which PHP took for an exponent of the time before it.
     */
    public function testAFormIsNeverTakenForOneSentTooSoonByChance(): void
    {
        for ($try = 0; $try < 150; $try++) {
            $shown = new PostForm('reply', null);
            Time::setTestNow(Time::now()->addSeconds(10));
            service('request')->setGlobal('post', ['body' => 'Hello', 'started' => $shown->started]);

            $sent = new PostForm('reply', null);
            $sent->fill(service('request'));

            $this->assertSame([], $sent->errors, $shown->started);
        }
    }

    public function testASiteNamesAuthorsAndGivesThemBadges(): void
    {
        $forum = $this->makeForum();
        $ada   = fake(UserModel::class, ['username' => 'ada']);
        $ben   = fake(UserModel::class, ['username' => 'ben']);
        $topic = $this->makeTopic($forum, ['user_id' => $ada->id, 'author_name' => 'old-ada'], posts: 0);
        $this->makePost($topic, $forum, ['position' => 1, 'user_id' => $ada->id, 'author_name' => 'old-ada']);
        $this->makePost($topic, $forum, ['position' => 2, 'user_id' => $ben->id, 'author_name' => 'ben']);
        $this->makePost($topic, $forum, ['position' => 3, 'user_id' => $ada->id, 'author_name' => 'old-ada']);
        // Written by a guest, or a member since erased.
        $last = $this->makePost($topic, $forum, ['position' => 4, 'author_name' => 'Gone <b>']);
        $this->db->table('koru_topics')->where('id', $topic)->update(['last_post_id' => $last]);
        $page = "forum/t/{$topic}-a-topic";

        // The username of today, until the site says otherwise.
        $this->assertSame(['ada', 'ben', 'ada', 'Gone &lt;b&gt;'], $this->authorsOn($page));

        // Bonfire can be set up without usernames.
        $this->db->table('users')->where('id', $ben->id)->update(['username' => null]);
        service('pageVersions')->everythingChanged();
        $this->assertSame(['ada', "Member {$ben->id}", 'ada', 'Gone &lt;b&gt;'], $this->authorsOn($page));
        $this->db->table('users')->where('id', $ben->id)->update(['username' => 'ben']);

        config('Koru')->authors = StageNames::class;
        StageNames::$asked      = [];
        service('pageVersions')->everythingChanged();

        $badges = '<span class="koru-badge">Staff &lt;3</span><span class="koru-badge">Founder</span>';
        $this->assertSame(["The &lt;i&gt; ada{$badges}", "The &lt;i&gt; ben{$badges}", "The &lt;i&gt; ada{$badges}", 'Gone &lt;b&gt;'], $this->authorsOn($page));
        $this->assertSame([[$ada->id, $ben->id]], StageNames::$asked);

        $this->get("forum/f/{$forum}-general")->assertSee('The &lt;i&gt; ada');
        $this->signInAs($ben)->submit($page, ['body' => 'Hi']);
        $this->seeInDatabase('koru_posts', ['body_source' => 'Hi', 'author_name' => 'The <i> ben']);
    }

    public function testAPostNeedsACsrfToken(): void
    {
        $forum = $this->makeForum();
        $topic = $this->makeTopic($forum);
        $this->actingAs(fake(UserModel::class));

        foreach (["forum/f/{$forum}-general/new", "forum/t/{$topic}-a-topic"] as $page) {
            $form = $this->openForm($page);
            Time::setTestNow(Time::now()->addSeconds(10));
            unset($form['hidden'][csrf_token()]);

            $this->call(Method::POST, $form['path'], ['title' => 'Hi', 'body' => 'Hello'] + $form['hidden'])->assertRedirect();
            $this->seeNumRecords(1, 'koru_posts', []);
        }
    }

    /**
     * What a topic page says each post's author is, badges included.
     *
     * @return list<string>
     */
    private function authorsOn(string $page): array
    {
        preg_match_all('#<span class="koru-post__author">(.*?)</span>\s*((?:<span class="koru-badge">[^<]*</span>\s*)*)#', (string) $this->get($page)->response()->getBody(), $authors);

        return array_map(static fn (string $name, string $badges): string => $name . preg_replace('/>\s+</', '><', trim($badges)), $authors[1], $authors[2]);
    }

    /**
     * Ends the session of whoever was signed in, then signs in someone else.
     */
    private function signInAs(User $user): self
    {
        $_SESSION = [];

        return $this->actingAs($user);
    }

    /**
     * Opens a page, takes ten seconds to fill in its form, and sends it.
     *
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    private function submit(string $page, array $fields, array $headers = []): TestResponse
    {
        $form = $this->openForm($page);
        Time::setTestNow(Time::now()->addSeconds(10));

        return $this->withHeaders($headers)->post($form['path'], $fields + $form['hidden']);
    }

    /**
     * Where the form on a page goes, and the hidden fields a browser sends with it.
     *
     * @return array{path: string, hidden: array<string, string>}
     */
    private function openForm(string $page): array
    {
        // Each request starts with the session given here, so hand on the current one.
        $html = (string) $this->withSession()->withHeaders([])->get($page)->response()->getBody();
        $this->withSession();

        $this->assertSame(1, preg_match('#<form\b[^>]* action="([^"]+)"[^>]*>(.*?)</form>#s', $html, $form), "{$page} has a form");
        preg_match_all('#<input type="hidden" name="([^"]+)" value="([^"]*)"#', $form[2], $hidden);

        return ['path' => substr(html_entity_decode($form[1]), strlen(site_url())), 'hidden' => array_combine($hidden[1], $hidden[2])];
    }

    /**
     * Everything the recount rebuilds.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function counters(): array
    {
        return [
            'topics'  => $this->db->table('koru_topics')->select('id, reply_count, first_post_id, last_post_id, last_poster_id, last_posted_at')->get()->getResultArray(),
            'forums'  => $this->db->table('koru_forums')->select('id, topic_count, post_count, last_post_id, last_posted_at')->get()->getResultArray(),
            'members' => $this->db->table('koru_user_stats')->select('user_id, topic_count, post_count, last_posted_at')->orderBy('user_id')->get()->getResultArray(),
        ];
    }
}
