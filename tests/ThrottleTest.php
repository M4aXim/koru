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
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use Config\Services;
use Koru\Filters\GuestSession;
use Koru\Filters\TieredThrottle;
use Koru\HostLookup;
use Koru\Policies\BotPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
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
        service('request')->setGlobal('server', array_diff_key($_SERVER, ['REMOTE_ADDR' => '']));

        parent::tearDown();
    }

    public function testEachRouteClassHasABudgetThatRefills(): void
    {
        $topic = $this->makeTopic($this->makeForum());
        $deep  = "forum?before={$topic}";

        // Stand in for the routes of posting and search, which Koru doesn't have yet.
        $routes  = service('routes');
        $filters = ['filter' => [GuestSession::class, TieredThrottle::class]];
        $routes->post('forum/test-write', static fn (): string => 'written', $filters);
        $routes->get('forum/test-search', static fn (): string => 'found', $filters + ['throttle' => 'expensive']);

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

    /**
     * @param int $status what the second address gets once the first has spent its budget
     */
    #[DataProvider('provideGuestsShareABudgetByNetwork')]
    public function testGuestsShareABudgetByNetwork(string $first, string $second, int $status): void
    {
        $this->from($first)->get('forum');
        $this->get('forum');
        $this->get('forum')->assertStatus(429);

        $this->from($second)->get('forum')->assertStatus($status);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function provideGuestsShareABudgetByNetwork(): iterable
    {
        yield 'neighbours on IPv4' => ['203.0.113.7', '203.0.113.8', 200];

        yield 'one IPv6 /64' => ['2001:db8:1:2::1', '2001:db8:1:2:ffff::9', 429];

        yield 'two IPv6 /64s' => ['2001:db8:1:2::1', '2001:db8:1:3::1', 200];

        // How a server listening on IPv6 sees IPv4 visitors. They all have one /64.
        yield 'neighbours on IPv4, mapped to IPv6' => ['::ffff:203.0.113.7', '::ffff:203.0.113.8', 200];
    }

    public function testMembersHaveABudgetEachThatGrowsWithTheirStanding(): void
    {
        $ada     = fake(UserModel::class);
        $ben     = fake(UserModel::class);
        $trusted = fake(UserModel::class);
        $staff   = fake(UserModel::class);
        $exempt  = fake(UserModel::class);

        $this->db->table('koru_user_stats')->insertBatch([
            ['user_id' => $ben->id, 'trust_level' => config('Koru')->trustedLevel - 1],
            ['user_id' => $trusted->id, 'trust_level' => config('Koru')->trustedLevel],
        ]);
        $staff->addPermission('koru.moderate');
        $exempt->addPermission('koru.moderate', 'koru.bypass-throttle');

        // All from one address.
        $this->assertSame(2, $this->allowed());
        $this->assertSame(3, $this->actingAs($ada)->allowed());
        $this->assertSame(3, $this->actingAs($ben)->allowed());
        $this->assertSame(4, $this->actingAs($trusted)->allowed());
        $this->assertSame(5, $this->actingAs($staff)->allowed());
        $this->assertSame(6, $this->actingAs($exempt)->allowed());

        // Another address doesn't get a member more.
        $this->assertSame(0, $this->from('203.0.113.9')->actingAs($ada)->allowed());

        // Someone banned is still signed in on the public pages, but counts as a guest.
        $exempt->ban();
        $this->assertSame(2, $this->actingAs($exempt)->allowed());
    }

    public function testBotsAreAllowedThrottledOrBlockedByTheirUserAgent(): void
    {
        config('Koru')->bots                  = ['NiceBot' => 'allow', 'SlowBot' => 'throttle', 'BadBot' => 'block', 'Bot' => 'block'];
        config('Koru')->botLimits['throttle'] = ['read' => 1, 'expensive' => 1, 'write' => 1];

        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; badbot/2.0)']);
        $this->get('forum')->assertStatus(403);
        $this->get('forum/sitemap.xml')->assertStatus(403);
        // It has to read that it's blocked.
        $this->get('robots.txt')->assertStatus(200);

        // A bot's requests share one budget, whatever addresses they come from.
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; SlowBot/1.0)']);
        $this->assertSame(1, $this->from('203.0.113.1')->allowed());
        $this->assertLogged('warning', 'Koru throttled bot:SlowBot (read)');
        $this->assertSame(0, $this->from('203.0.113.2')->allowed());
        // A member keeps their own budget.
        $this->assertSame(3, $this->actingAs(fake(UserModel::class))->allowed());
        auth()->logout();

        // An allowed bot is a guest like any other.
        $this->withHeaders(['User-Agent' => 'NiceBot']);
        $this->assertSame(2, $this->allowed());
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 Firefox/150.0']);
        $this->assertSame(0, $this->allowed());
    }

    /**
     * @param int $allowed how many requests it gets with verification on; a guest gets 2, a verified search engine 4
     */
    #[DataProvider('provideASearchEngineGetsRelaxedLimitsOnlyWhenDnsConfirmsIt')]
    public function testASearchEngineGetsRelaxedLimitsOnlyWhenDnsConfirmsIt(string $agent, string $address, int $allowed): void
    {
        $dns = new class () extends HostLookup {
            public int $lookups = 0;

            public function nameOf(string $address): ?string
            {
                $this->lookups++;

                return [
                    '66.249.66.1'          => 'crawl-66-249-66-1.googlebot.com',
                    '2001:4860:4801:10::1' => 'crawl-v6.googlebot.com',
                    '157.55.39.1'          => 'msnbot-157-55-39-1.search.msn.com',
                    '203.0.113.1'          => 'crawl-66-249-66-1.googlebot.com',
                    '203.0.113.2'          => 'crawl.googlebot.com.example.net',
                    '203.0.113.3'          => 'fakegooglebot.com',
                ][$address] ?? null;
            }

            public function addressesOf(string $host): array
            {
                return [
                    // DNS doesn't shorten it the way web servers do.
                    'crawl-v6.googlebot.com'            => ['2001:4860:4801:10:0:0:0:1'],
                    'crawl-66-249-66-1.googlebot.com'   => ['66.249.66.1'],
                    'msnbot-157-55-39-1.search.msn.com' => ['157.55.39.1'],
                    'crawl.googlebot.com.example.net'   => ['203.0.113.2'],
                    'fakegooglebot.com'                 => ['203.0.113.3'],
                ][$host] ?? [];
            }
        };
        Services::injectMock('botPolicy', new BotPolicy(service('cache'), $dns));
        config('Koru')->botLimits['verified'] = ['read' => 2, 'expensive' => 1, 'write' => 1];
        $this->withHeaders(['User-Agent' => $agent])->from($address);

        $this->assertSame(2, $this->allowed());
        $this->assertSame(0, $dns->lookups);

        config('Koru')->verifySearchEngines = true;
        Time::setTestNow('2026-12-16 12:01:00');
        // A scraper with many addresses can't have each looked up with one request.
        $this->get('forum')->assertStatus(200);
        $this->assertSame(0, $dns->lookups);
        $this->assertSame($allowed - 1, $this->allowed());
        // DNS can be slow, so its answer is kept.
        $this->assertLessThanOrEqual(1, $dns->lookups);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function provideASearchEngineGetsRelaxedLimitsOnlyWhenDnsConfirmsIt(): iterable
    {
        $google = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

        yield 'Googlebot' => [$google, '66.249.66.1', 4];

        yield 'Googlebot on IPv6' => [$google, '2001:4860:4801:10::1', 4];

        yield 'Bingbot, mapped to IPv6' => ['Mozilla/5.0 (compatible; bingbot/2.0)', '::ffff:157.55.39.1', 4];

        yield 'an address without a name' => [$google, '203.0.113.9', 2];

        yield 'a name that belongs to another address' => [$google, '203.0.113.1', 2];

        yield 'a name that only contains the domain' => [$google, '203.0.113.2', 2];

        yield 'a domain that only ends alike' => [$google, '203.0.113.3', 2];

        yield 'a browser at Google' => ['Mozilla/5.0 Firefox/150.0', '66.249.66.1', 2];
    }

    public function testAnHtmxRequestOverTheLimitShowsAToast(): void
    {
        $this->allowed();

        $refused = $this->withHeaders(['HX-Request' => 'true'])->get('forum')->response();

        $this->assertSame(429, $refused->getStatusCode());
        $this->assertSame(
            ['koru:toast' => ['message' => 'Slow down — try again in 30 s.']],
            json_decode($refused->getHeaderLine('HX-Trigger'), true),
        );
        // htmx 4 puts the body of an error in the page, where it would replace what the visitor wrote.
        $this->assertSame('none', $refused->getHeaderLine('HX-Reswap'));
        // The feed's tabs would still change the address.
        $this->assertSame('false', $refused->getHeaderLine('HX-Push-Url'));
    }

    public function testTheDashboardListsWhoWasThrottledMostInTheLastDay(): void
    {
        $ada   = fake(UserModel::class, ['first_name' => 'Ada', 'last_name' => 'Lovelace']);
        $admin = fake(UserModel::class);
        $admin->addGroup('admin');
        $admin->addPermission('admin.access', 'koru.manage');
        setting()->set('Dashboard.layout', [
            'version'  => 1,
            'sections' => [['title' => '', 'widgets' => [['id' => 'koru:throttled']]]],
        ], "user:{$admin->id}");

        Time::setTestNow('2026-12-15 11:59:00');
        $this->from('198.51.100.1')->allowed();

        Time::setTestNow('2026-12-16 12:00:00');
        $this->from('2001:db8:1:2::1')->allowed();
        $this->assertLogged('warning', 'Koru throttled guest:2001:db8:1:2::/64 (read)');
        $this->actingAs($ada)->allowed();
        $this->assertLogged('warning', "Koru throttled user:{$ada->id} (read)");
        $written = $this->db->table('koru_throttled')->countAllResults();

        // A flood adds few rows.
        auth()->logout();
        $this->from('203.0.113.7');

        for ($i = 0; $i < 102; $i++) {
            $this->get('forum');
        }
        $this->assertLessThan(25, $this->db->table('koru_throttled')->countAllResults() - $written);

        $html = (string) $this->actingAs($admin)->get(ADMIN_AREA)->response()->getBody();
        preg_match_all('#<span class="bf-rows-text">([^<]+)</span>.*?>(\d+)</span>\s*</li>#s', $html, $rows);

        // A member's ID tells them from a guest, as a username can look like an address.
        $this->assertSame(['203.0.113.7', '2001:db8:1:2::/64', "user:{$ada->id} Ada Lovelace"], $rows[1]);
        $this->assertSame(['4', '3'], array_slice($rows[2], 1));
        // The count can lag a fifth behind the 100 refusals.
        $this->assertGreaterThanOrEqual(80, (int) $rows[2][0]);
        $this->assertLessThanOrEqual(100, (int) $rows[2][0]);
    }

    /**
     * How many of six page views in a row get through.
     */
    private function allowed(): int
    {
        $statuses = array_map(fn (): int => $this->get('forum')->response()->getStatusCode(), range(1, 6));

        return count(array_keys($statuses, 200, true));
    }

    private function from(string $address): self
    {
        service('request')->setGlobal('server', ['REMOTE_ADDR' => $address] + $_SERVER);

        return $this;
    }
}
