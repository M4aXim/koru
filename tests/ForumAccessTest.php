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
use Bonfire\Users\User;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class ForumAccessTest extends TestCase
{
    use AuthenticationTesting;
    use ForumFixtures;

    public function testRestrictedContentShowsOnlyToItsGroups(): void
    {
        $member = fake(UserModel::class);
        $tester = $this->userIn('beta');

        $public  = $this->makeForum(['title' => 'Plugins', 'slug' => 'plugins']);
        $secret  = $this->makeForum(['type' => 'category', 'title' => 'Beta', 'slug' => 'beta']);
        $testing = $this->makeForum(['title' => 'Testing', 'slug' => 'testing', 'parent_id' => $secret]);
        $this->makeTopic($public, ['title' => 'Open topic', 'user_id' => $member->id, 'last_posted_at' => '2026-12-01 10:00:00']);
        $topic = $this->makeTopic($testing, ['title' => 'Secret topic', 'user_id' => $member->id, 'last_posted_at' => '2026-12-02 10:00:00']);
        $post  = $this->makePost($topic, $testing, ['position' => 2]);
        $this->db->table('koru_forums')->where('id', $testing)->update(['topic_count' => 1234]);

        service('forumAccess')->save($secret, ['beta' => ['view', 'start', 'reply']]);

        $pages = ["forum/f/{$testing}-testing", "forum/t/{$topic}-a-topic", "forum/p/{$post}", "forum?before={$topic}"];

        $this->assertSame([404, 404, 404, 404], array_map($this->statusOf(...), $pages));
        $this->assertSame(['Open topic'], $this->topicTitles($this->body('forum')));
        $this->assertSame(['Open topic'], $this->topicTitles($this->body('forum?tab=unanswered')));

        // Its author lost access with everyone else outside the group.
        $this->actingAs($member);
        $this->assertSame([404, 404, 404, 404], array_map($this->statusOf(...), $pages));
        $this->assertSame(['Open topic'], $this->topicTitles($this->body('forum?tab=mine')));

        config('Koru')->home = 'index';
        $index               = $this->body('forum');
        $this->assertStringContainsString('Plugins', $index);

        // Neither the index nor the rail of any other page names the forum, its category or its counts.
        foreach ([$index, $this->body("forum/f/{$public}-plugins")] as $html) {
            foreach (['Beta', 'Testing', lang('Koru.topicCount', [1234])] as $leak) {
                $this->assertStringNotContainsString($leak, $html);
            }
        }

        $this->actingAs($tester);
        $this->assertSame([200, 200, 302, 200], array_map($this->statusOf(...), $pages));
        $this->assertStringContainsString(lang('Koru.topicCount', [1234]), $this->body('forum'));
    }

    private function userIn(string $group): User
    {
        $user = fake(UserModel::class);
        $user->addGroup($group);

        return $user;
    }

    private function statusOf(string $url): int
    {
        try {
            return $this->get(...$this->split($url))->response()->getStatusCode();
        } catch (PageNotFoundException) {
            return 404;
        }
    }

    private function body(string $url): string
    {
        return (string) $this->get(...$this->split($url))->response()->getBody();
    }

    /**
     * The path and query parameters that get() takes apart.
     *
     * @return array{string, array<string, string>}
     */
    private function split(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return [(string) parse_url($url, PHP_URL_PATH), $query];
    }
}
