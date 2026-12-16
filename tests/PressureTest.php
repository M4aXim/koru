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
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Services;
use Koru\ChallengeProvider;
use Tests\Support\ForumFixtures;
use Tests\Support\FreshVisitors;
use Tests\Support\TestCase;
use Tests\Support\VisitorAddresses;

/**
 * @internal
 */
final class PressureTest extends TestCase
{
    use AuthenticationTesting;
    use ForumFixtures;
    use FreshVisitors;
    use StreamFilterTrait;
    use VisitorAddresses;

    private int $topic;

    protected function setUp(): void
    {
        parent::setUp();

        Time::setTestNow('2026-12-16 12:00:00');
        $this->topic = $this->makeTopic($this->makeForum());
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testUnderPressureGuestsGetOnlyCachedPagesAndMembersGetAll(): void
    {
        $deep  = "forum?before={$this->topic}";
        $topic = "forum/t/{$this->topic}-a-topic";
        $this->visit('forum');
        $this->visit($deep);

        $this->assertStringContainsString(lang('Koru.pressureOn'), $this->pressure('on'));

        // Cached, also when a reply has made it outdated.
        $this->assertSame(200, $this->visit('forum')->getStatusCode());
        model('TopicModel')->protect(false)->update($this->topic, ['reply_count' => 5]);
        $this->assertSame(200, $this->visit('forum')->getStatusCode());

        $refused = $this->visit($topic);
        $this->assertSame(503, $refused->getStatusCode());
        $this->assertSame('300', $refused->getHeaderLine('Retry-After'));
        $this->assertSame('private, no-store', $refused->getHeaderLine('Cache-Control'));
        $this->assertStringContainsString(url_to('login'), (string) $refused->getBody());
        // htmx would put the message in place of the feed.
        $this->assertSame('none', $this->visit($topic, ['HX-Request' => 'true'])->getHeaderLine('HX-Reswap'));

        // Deep pages are off even when cached.
        $this->assertSame(503, $this->visit($deep)->getStatusCode());

        // A session is no way around it, as anyone can send its cookie.
        $this->startsFresh = false;
        $this->assertSame(503, $this->withSession(['a' => 'b'])->visit($topic)->getStatusCode());

        $member = fake(UserModel::class);
        $this->actingAs($member);
        $this->assertSame(200, $this->visit($topic)->getStatusCode());
        $this->assertSame(200, $this->visit($deep)->getStatusCode());

        // Someone banned is still signed in, but counts as a guest.
        $member->ban();
        $this->assertSame(503, $this->visit($topic)->getStatusCode());

        $this->startsFresh = true;
        $this->assertSame(503, $this->visit($topic)->getStatusCode());
        $this->assertStringContainsString(lang('Koru.pressureOff'), $this->pressure('off'));
        $this->assertSame(200, $this->visit($topic)->getStatusCode());
    }

    public function testUnderPressureGuestsGetHalfTheirLimits(): void
    {
        config('Koru')->throttle['guest']['read']  = 7;
        config('Koru')->throttle['member']['read'] = 7;
        $this->pressure('on');

        $this->assertSame(3, $this->allowed());
        $this->startsFresh = false;
        $this->actingAs(fake(UserModel::class));
        $this->assertSame(7, $this->allowed());
    }

    public function testManyThrottledVisitorsOrSlowPagesSwitchItOnUntilACoolDown(): void
    {
        config('Koru')->throttle['guest']['read'] = 1;
        config('Koru')->pressureLimits            = ['refusals' => 20, 'seconds' => 2.0, 'coolDown' => 120];

        // One visitor can't close the forum to the others, however hard they try and whatever bots they claim to be.
        config('Koru')->bots                  = array_fill_keys(range('a', 'k'), 'throttle');
        config('Koru')->botLimits['throttle'] = ['read' => 1, 'expensive' => 1, 'write' => 1];
        $this->from('2001:db8:1::1');

        foreach (range('a', 'k') as $i => $bot) {
            $this->from("2001:db8:1:{$i}::1");
            $this->visit('forum', ['User-Agent' => $bot]);
            $this->visit('forum', ['User-Agent' => $bot]);
            $this->visit('forum', ['User-Agent' => $bot]);
            $this->visit('forum');
            $this->visit('forum');
        }

        // Nor can one bot from many addresses.
        for ($i = 100; $i <= 120; $i++) {
            $this->from("203.0.113.{$i}")->visit('forum', ['User-Agent' => 'a']);
        }
        $this->assertStringContainsString(lang('Koru.pressureOff'), $this->pressure('status'));

        for ($i = 2; $i <= 11; $i++) {
            $this->from("203.0.113.{$i}");
            $this->visit('forum');
            $this->visit('forum');
            $this->visit('forum');
        }
        $this->assertStringContainsString(lang('Koru.pressureAuto', ['2026-12-16 12:02:00']), $this->pressure('status'));
        $this->assertSame('120', $this->from('203.0.113.200')->visit("forum/t/{$this->topic}-a-topic")->getHeaderLine('Retry-After'));

        Time::setTestNow('2026-12-16 12:02:00');
        $this->assertStringContainsString(lang('Koru.pressureOff'), $this->pressure('status'));

        // Members' pages show the load too. A few slow ones may be chance.
        $this->startsFresh = false;
        $this->actingAs(fake(UserModel::class));
        service('request')->setGlobal('server', ['REQUEST_TIME_FLOAT' => microtime(true) - 3] + $_SERVER);

        for ($i = 0; $i < 10; $i++) {
            $this->visit('forum');
        }
        $this->assertStringContainsString(lang('Koru.pressureOff'), $this->pressure('status'));

        for ($i = 0; $i < 10; $i++) {
            $this->visit('forum');
        }
        $this->assertStringContainsString(lang('Koru.pressureAuto', ['2026-12-16 12:04:00']), $this->pressure('status'));

        // Switched off by hand, it doesn't come back for what came before.
        $this->pressure('off');
        $this->visit('forum');
        $this->assertStringContainsString(lang('Koru.pressureOff'), $this->pressure('status'));
    }

    public function testAnAdminSwitchesIt(): void
    {
        $this->startsFresh = false;
        $page              = ADMIN_AREA . '/pressure';
        $moderator         = fake(UserModel::class);
        $moderator->addPermission('admin.access', 'koru.moderate');
        $admin = fake(UserModel::class);
        $admin->addPermission('admin.access', 'koru.manage');

        $this->actingAs($moderator)->get($page)->assertRedirect();
        $this->post($page, ['pressure' => 'on'])->assertRedirect();
        $this->assertStringContainsString(lang('Koru.pressureOff'), $this->pressure('status'));

        $this->actingAs($admin)->get($page)->assertSee(lang('Koru.pressureOff'));
        $this->post($page, ['pressure' => 'on'])->assertRedirectTo(url_to('koru-pressure'));
        $this->assertStringContainsString(lang('Koru.pressureOn'), $this->pressure('status'));
        $this->get($page)->assertSee(lang('Koru.pressureOn'));

        $this->post($page, ['pressure' => 'off']);
        $this->assertStringContainsString(lang('Koru.pressureOff'), $this->pressure('status'));
    }

    public function testASiteCanChallengeGuestsInsteadOfTurningThemAway(): void
    {
        $provider = new class () implements ChallengeProvider {
            public function challenge(IncomingRequest $request): ?ResponseInterface
            {
                return $request->getHeaderLine('X-Proof') === 'done'
                    ? null
                    : service('response')->setStatusCode(403)->setHeader('Cache-Control', 'public')->setBody('Prove it');
            }
        };
        config('Koru')->challenge = $provider::class;
        $topic                    = "forum/t/{$this->topic}-a-topic";

        $this->assertSame(200, $this->visit('forum')->getStatusCode());
        $this->pressure('on');

        $this->assertSame(200, $this->visit('forum')->getStatusCode());
        $challenged = $this->visit($topic);
        $this->assertSame([403, 'Prove it'], [$challenged->getStatusCode(), $challenged->getBody()]);
        // Nobody else must get it from a proxy.
        $this->assertSame('private, no-store', $challenged->getHeaderLine('Cache-Control'));

        $this->assertSame(200, $this->visit($topic, ['X-Proof' => 'done'])->getStatusCode());
        $this->assertSame(200, $this->visit("forum?before={$this->topic}", ['X-Proof' => 'done'])->getStatusCode());
    }

    /**
     * What `php spark koru:pressure` prints.
     */
    private function pressure(string $do): string
    {
        $this->resetStreamFilterBuffer();
        command("koru:pressure {$do}");

        return $this->getStreamFilterBuffer();
    }

    /**
     * How many of nine page views in a row aren't throttled.
     */
    private function allowed(): int
    {
        $statuses = array_map(fn (): int => $this->visit('forum')->getStatusCode(), range(1, 9));

        return count(array_diff($statuses, [429]));
    }
}
