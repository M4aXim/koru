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

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use Config\Services;
use Koru\Filters\GuestSession;
use Koru\Filters\TieredThrottle;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class ThrottleTest extends TestCase
{
    use AuthenticationTesting;
    use ForumFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        // Holds the headers of the last test.
        Services::resetSingle('response');
        Time::setTestNow('2026-12-16 12:00:00');

        config('Koru')->throttle = [
            'guest'   => ['read' => 2, 'expensive' => 1, 'write' => 1],
            'member'  => ['read' => 3, 'expensive' => 1, 'write' => 1],
            'trusted' => ['read' => 4, 'expensive' => 1, 'write' => 1],
            'staff'   => ['read' => 5, 'expensive' => 1, 'write' => 1],
        ];
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testEachRouteClassHasABudgetThatRefills(): void
    {
        $topic = $this->makeTopic($this->makeForum());
        $deep  = "forum?before={$topic}";

        // Stand in for the routes of posting and search, which Koru doesn't have yet.
        $routes = service('routes');
        $routes->post('forum/test-write', static fn (): string => 'written', ['filter' => [GuestSession::class, TieredThrottle::class]]);
        $routes->get('forum/test-search', static fn (): string => 'found', ['filter' => [GuestSession::class, TieredThrottle::class . ':expensive']]);

        $this->get('forum')->assertStatus(200);
        $this->get("forum/t/{$topic}-a-topic")->assertStatus(200);

        $refused = $this->get('forum');
        $refused->assertStatus(429);
        // Two requests a minute is one every 30 seconds.
        $refused->assertHeader('Retry-After', '30');
        $this->assertSame(lang('Koru.throttled'), $refused->response()->getBody());

        // The other classes still have their own budgets. Deep pages and the search share one.
        $this->get($deep)->assertStatus(200);
        $this->get('forum/test-search')->assertStatus(429);
        $this->post('forum/test-write')->assertStatus(200);
        $this->post('forum/test-write')->assertStatus(429);

        Time::setTestNow('2026-12-16 12:00:30');
        $this->get('forum')->assertStatus(200);
        $this->get('forum')->assertStatus(429);
    }
}
