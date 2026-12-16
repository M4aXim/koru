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
use Closure;
use CodeIgniter\Events\Events;
use Config\Services;
use Config\Session as SessionConfig;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * PHP sends the session cookie when a session starts, which is when $_SESSION comes to exist. Tests run without real
 * sessions, so these look for $_SESSION instead of the header.
 *
 * @internal
 */
final class GuestSessionTest extends TestCase
{
    use ForumFixtures;

    /**
     * @var array<string, string> what the visitor's browser sends
     */
    private array $cookies = [];

    private Closure $startFresh;

    protected function setUp(): void
    {
        parent::setUp();

        // Keeps the cookies of the last test.
        Services::resetSingle('response');

        // The test case puts a started session in place. Start each request without one, as a web server does.
        $this->startFresh = function (): void {
            unset($_SESSION);
            service('request')->setGlobal('cookie', $this->cookies);
            Services::resetSingle('session');
            Services::resetSingle('auth');
            Services::resetSingle('security');
        };
        Events::on('pre_system', $this->startFresh);
    }

    protected function tearDown(): void
    {
        Events::removeListener('pre_system', $this->startFresh);
        service('request')->setGlobal('cookie', []);

        parent::tearDown();
    }

    public function testGuestPagesSetNoSessionCookie(): void
    {
        $forum = $this->makeForum();
        $topic = $this->makeTopic($forum);
        $post  = $this->makePost($topic, $forum, ['position' => 2]);

        $this->makeTag('News', [$topic]);

        foreach (['forum', 'forum?tab=unanswered', "forum/f/{$forum}-general", "forum/t/{$topic}-a-topic", "forum/p/{$post}", 'forum/tag/news', 'forum/sitemap.xml'] as $page) {
            $cookies = $this->get($page)->response()->getCookies();

            $this->assertFalse(isset($_SESSION), $page);
            $this->assertSame([], $cookies, $page);
        }

        // A visitor who already has a session keeps it.
        $this->cookies = [config(SessionConfig::class)->cookieName => str_repeat('a', 32)];
        $this->get('forum');
        $this->assertTrue(isset($_SESSION));
    }

    public function testAMemberReturningWithOnlyTheRememberMeCookieIsSignedIn(): void
    {
        auth()->remember()->login(fake(UserModel::class));
        $name          = setting('Auth.sessionConfig')['rememberCookieName'];
        $this->cookies = [$name => service('response')->getCookie($name)->getValue()];

        $this->get('forum')->assertSee(lang('Koru.tabMine'), 'a');

        // The sign-in is kept in a real session, which CodeIgniter stamps when it starts.
        $this->assertArrayHasKey('__ci_last_regenerate', $_SESSION);
        $this->assertArrayHasKey(setting('Auth.sessionConfig')['field'], $_SESSION);
    }

    public function testOnlyWritingToTheSessionStartsIt(): void
    {
        // Stands in for a site theme that shows flash messages, then has a form.
        $seen  = [];
        $theme = static function () use (&$seen): void {
            $seen = [session()->getFlashdata('error'), session()->getTempdata(), isset($_SESSION)];
            csrf_hash();
        };
        Events::on('post_controller_constructor', $theme);

        try {
            $this->get('forum');
        } finally {
            Events::removeListener('post_controller_constructor', $theme);
        }

        $this->assertSame([null, [], false], $seen);
        $this->assertArrayHasKey('__ci_last_regenerate', $_SESSION);
        $this->assertSame(csrf_hash(), session(csrf_token()));
    }
}
