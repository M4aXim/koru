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

use Bonfire\Consent\Config\Consent;
use Bonfire\Users\Models\UserModel;
use CodeIgniter\Database\Query;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use Config\Services;
use Tests\Support\ForumFixtures;
use Tests\Support\FreshVisitors;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class GuestCacheTest extends TestCase
{
    use AuthenticationTesting;
    use ForumFixtures;
    use FreshVisitors;

    private const string PUBLIC  = 'public, max-age=0, s-maxage=60, stale-while-revalidate=300';
    private const string PRIVATE = 'private, no-store';

    private int $forum;
    private int $topic;
    private string $topicPage;

    protected function setUp(): void
    {
        parent::setUp();

        Time::setTestNow('2026-12-16 12:00:00');
        $this->forum     = $this->makeForum();
        $this->topic     = $this->makeTopic($this->forum);
        $this->topicPage = "forum/t/{$this->topic}-a-topic";
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testGuestsGetACachedPageUntilAWriteChangesIt(): void
    {
        $lists = ['forum', "forum/f/{$this->forum}-general", 'forum?tab=unanswered'];

        foreach ([$this->topicPage, ...$lists] as $page) {
            $first = $this->visit($page);

            $this->assertSame(200, $first->getStatusCode(), $page);
            $this->assertSame(self::PUBLIC, $first->getHeaderLine('Cache-Control'), $page);
            $this->assertSame([], $first->getCookies(), $page);

            // Behind Koru's back, so only a page built again shows it.
            $this->db->table('koru_topics')->update(['title' => "Not on {$page}"]);
            $second = $this->visit($page);

            $this->assertSame($this->html($first), $this->html($second), $page);
            $this->assertSame(self::PUBLIC, $second->getHeaderLine('Cache-Control'), $page);
            $this->assertSame($first->getHeaderLine('ETag'), $second->getHeaderLine('ETag'), $page);
        }

        $other     = $this->makeTopic($this->forum, ['title' => 'Other', 'slug' => 'other']);
        $otherPage = $this->html($this->visit("forum/t/{$other}-other"));
        $this->db->table('koru_posts')->where('topic_id', $other)->update(['body_html' => 'Unseen']);

        $this->reply();

        $this->assertStringContainsString('A fresh reply', $this->html($this->visit($this->topicPage)));

        foreach ($lists as $page) {
            $this->assertStringContainsString('Other', $this->html($this->visit($page)), $page);
        }

        // A busy topic doesn't cost the others their cached page.
        $this->assertSame($otherPage, $this->html($this->visit("forum/t/{$other}-other")));

        // Changes to what every page shows.
        model('ForumModel')->update($this->forum, ['title' => 'Renamed']);
        $this->assertStringContainsString('Renamed', $this->html($this->visit($this->topicPage)));

        $tag = $this->makeTag('News');
        model('TagModel')->tagTopic($this->topic, [$tag]);
        $this->assertStringContainsString('News', $this->html($this->visit($this->topicPage)));
        model('TagModel')->update($tag, ['name' => 'Updates']);
        $this->assertStringContainsString('Updates', $this->html($this->visit($this->topicPage)));
    }

    public function testAConditionalRequestCostsOneLookup(): void
    {
        // A change later in this second would have the same date, so no page built in it has one.
        $this->visit('forum');
        $this->assertSame('', $this->visit('forum')->getHeaderLine('Last-Modified'));
        Time::setTestNow('2026-12-16 12:00:01');

        $first   = $this->visit($this->topicPage);
        $etag    = ['If-None-Match' => '"other", ' . $first->getHeaderLine('ETag')];
        $since   = ['If-Modified-Since' => $first->getHeaderLine('Last-Modified')];
        $queries = 0;
        $listen  = static function (Query $query) use (&$queries): void {
            $queries += str_contains($query->getQuery(), 'koru_') ? 1 : 0;
        };
        Events::on('DBQuery', $listen);

        try {
            foreach ([$etag, $since] as $i => $condition) {
                $response = $this->visit($this->topicPage, $condition);

                $this->assertSame(304, $response->getStatusCode());
                $this->assertSame('', (string) $response->getBody());
                $this->assertSame($first->getHeaderLine('ETag'), $response->getHeaderLine('ETag'));
                $this->assertSame($i + 1, $queries);
            }
        } finally {
            Events::removeListener('DBQuery', $listen);
        }

        // Another page's tag says nothing about this one.
        $this->assertSame(200, $this->visit('forum', $etag)->getStatusCode());

        $this->reply();
        $this->assertSame(200, $this->visit($this->topicPage, $etag)->getStatusCode());
        $this->assertSame(200, $this->visit($this->topicPage, $since)->getStatusCode());

        // Koru can't see a new theme. Clearing the cache tells it.
        $etag = ['If-None-Match' => $this->visit($this->topicPage)->getHeaderLine('ETag')];
        service('cache')->clean();
        $this->assertSame(200, $this->visit($this->topicPage, $etag)->getStatusCode());
    }

    public function testWhileOneRequestBuildsAPageTheOthersGetTheOldOneUnlessItShowsSomethingRemoved(): void
    {
        $old = $this->visit($this->topicPage);
        $this->reply();
        $this->visitWithoutFinishing($this->topicPage);

        $meanwhile = $this->visit($this->topicPage);
        $this->assertSame($this->html($old), $this->html($meanwhile));
        // With the new page's tag, a browser would never fetch the new page.
        $this->assertSame($old->getHeaderLine('ETag'), $meanwhile->getHeaderLine('ETag'));

        // Another request takes over soon.
        Time::setTestNow('2026-12-16 12:00:11');
        $this->assertStringContainsString('A fresh reply', $this->html($this->visit($this->topicPage)));

        // A page that can't be built any more, such as one that is now a 404, doesn't stay for long.
        $reply = $this->db->table('koru_posts')->where('position', 2)->get()->getRow('id');
        model('TopicModel')->protect(false)->update($this->topic, ['reply_count' => 5]);

        for ($seconds = 0; $seconds <= 300; $seconds += 10) {
            Time::setTestNow('2026-12-16 12:01:00 +' . $seconds . ' seconds');
            $this->visitWithoutFinishing($this->topicPage);
        }
        $this->visitWithoutFinishing($this->topicPage);

        $other = $this->makeTopic($this->forum, ['title' => 'Other', 'slug' => 'other']);
        $this->visit($this->topicPage);
        model('PostModel')->protect(false)->update($reply, ['topic_id' => $other, 'position' => 9]);
        $this->assertStringNotContainsString('A fresh reply', $this->html($this->visit($this->topicPage)));
        model('PostModel')->protect(false)->update($reply, ['topic_id' => $this->topic, 'position' => 2]);
        $this->assertStringContainsString('A fresh reply', $this->html($this->visit($this->topicPage)));

        model('PostModel')->protect(false)->update($reply, ['visibility' => 'deleted']);
        $this->visitWithoutFinishing($this->topicPage);
        $this->assertStringNotContainsString('A fresh reply', $this->html($this->visit($this->topicPage)));

        service('forumAccess')->save($this->forum, []);
        $this->visitWithoutFinishing($this->topicPage);
        $this->assertSame(404, $this->visit($this->topicPage)->getStatusCode());
    }

    public function testPagesMeantForOneVisitorAreNeverShared(): void
    {
        $this->visit('forum');

        // A guest with a session, which may hold a message only for them.
        $this->startsFresh = false;
        $page              = $this->withSession(['message' => 'Only for you'])->visit($this->topicPage);
        $this->assertStringContainsString('Only for you', $this->html($page));
        $this->assertSame(self::PRIVATE, $page->getHeaderLine('Cache-Control'));

        $page = $this->actingAs(fake(UserModel::class))->visit('forum');
        $this->assertStringContainsString(lang('Koru.tabMine'), $this->html($page));
        $this->assertSame(self::PRIVATE, $page->getHeaderLine('Cache-Control'));
        $this->assertSame('', $page->getHeaderLine('ETag'));

        $this->startsFresh = true;
        $this->assertStringNotContainsString(lang('Koru.tabMine'), $this->html($this->visit('forum')));
        $this->assertStringNotContainsString('Only for you', $this->html($this->visit($this->topicPage)));

        // Stands in for a theme with a form, whose token is in the page, and one that marks its scripts with a nonce.
        config('App')->CSPEnabled = true;
        Services::resetSingle('csp');

        foreach (['csrf_hash', 'csp_script_nonce'] as $secret) {
            service('cache')->clean();
            $theme = static fn () => service('viewMeta')->addRawStyle($secret());
            Events::on('post_controller_constructor', $theme);

            try {
                $this->assertSame(self::PRIVATE, $this->visit($this->topicPage)->getHeaderLine('Cache-Control'), $secret);
            } finally {
                Events::removeListener('post_controller_constructor', $theme);
            }
            $this->db->table('koru_topics')->update(['title' => "Built after {$secret}"]);
            $this->assertStringContainsString("Built after {$secret}", $this->html($this->visit($this->topicPage)));
        }

        // A place for a nonce, which CodeIgniter fills in each time, can be cached here but nowhere else.
        service('cache')->clean();
        $theme = static fn () => service('viewMeta')->addRawStyle('{csp-style-nonce}');
        Events::on('post_controller_constructor', $theme);
        $this->visit($this->topicPage);
        Events::removeListener('post_controller_constructor', $theme);
        $this->db->table('koru_topics')->update(['title' => 'Unseen']);
        $page = $this->visit($this->topicPage);
        $this->assertStringNotContainsString('Unseen', $this->html($page));
        $this->assertSame(self::PRIVATE, $page->getHeaderLine('Cache-Control'));

        // An address with a parameter the page doesn't know gets the cached page, but never makes one: a theme may
        // print it.
        service('cache')->clean();
        $this->visit("{$this->topicPage}?utm_source=news");
        $this->db->table('koru_topics')->update(['title' => 'Built again']);
        $this->assertStringContainsString('Built again', $this->html($this->visit($this->topicPage)));
        $this->db->table('koru_topics')->update(['title' => 'Unseen']);
        $this->assertStringContainsString('Built again', $this->html($this->visit("{$this->topicPage}?utm_source=news")));
    }

    public function testACachedPageStillGetsWhatOtherFiltersAddForTheVisitor(): void
    {
        config(Consent::class)->requireConsent = true;

        // The banner has a form, whose token starts a session.
        foreach (['built', 'cached'] as $visit) {
            $page = $this->visit($this->topicPage);
            $this->assertStringContainsString('consent-popup', $this->html($page), $visit);
            $this->assertSame(self::PRIVATE, $page->getHeaderLine('Cache-Control'), $visit);
            $this->assertSame('', $page->getHeaderLine('ETag'), $visit);
        }

        $answers       = ['consent' => 1] + array_fill_keys(array_keys(setting('Consent.consents')), 1);
        $this->cookies = ['bf_consent' => json_encode($answers, JSON_THROW_ON_ERROR)];
        $page          = $this->visit($this->topicPage);
        $this->assertStringNotContainsString('consent-popup', $this->html($page));
        $this->assertSame(self::PUBLIC, $page->getHeaderLine('Cache-Control'));
    }

    /**
     * A request that starts to build the page and stops halfway.
     */
    private function visitWithoutFinishing(string $path): void
    {
        $fail = static fn () => throw PageNotFoundException::forPageNotFound();
        Events::on('post_controller_constructor', $fail);

        try {
            $this->assertSame(404, $this->visit($path)->getStatusCode());
        } finally {
            Events::removeListener('post_controller_constructor', $fail);
        }
    }

    private function reply(): void
    {
        $position = $this->db->table('koru_posts')->where('topic_id', $this->topic)->countAllResults() + 1;

        model('PostModel')->protect(false)->insert([
            'topic_id'    => $this->topic, 'forum_id' => $this->forum, 'author_name' => 'Ben', 'position' => $position,
            'body_source' => 'Hi', 'body_html' => '<p>A fresh reply</p>', 'body_text' => 'Hi',
        ]);
    }

    /**
     * A page's HTML without the time it took, which the theme prints.
     */
    private function html(ResponseInterface $response): string
    {
        return (string) preg_replace('/rendered in [\d.]+/', '', (string) $response->getBody());
    }
}
