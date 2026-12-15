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

use CodeIgniter\Exceptions\PageNotFoundException;
use InvalidArgumentException;
use Koru\Models\TagModel;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class TagTest extends TestCase
{
    use ForumFixtures;

    public function testTagPageListsTheVisibleTopicsWithTheTagThenPagesOnByCursor(): void
    {
        config('Koru')->topicsPerPage = 2;

        $plugins = $this->makeForum(['title' => 'Plugins', 'slug' => 'plugins']);
        $help    = $this->makeForum(['title' => 'Help', 'slug' => 'help']);
        $staff   = $this->makeForum(['title' => 'Staff', 'slug' => 'staff']);
        service('forumAccess')->save($staff, []);

        $this->makeTag('PHP', [
            $this->makeTopic($plugins, ['title' => 'Oldest', 'is_pinned' => 1, 'last_posted_at' => '2026-12-01 10:00:00']),
            // Same last activity: the higher ID is newer.
            $this->makeTopic($help, ['title' => 'Tied first', 'last_posted_at' => '2026-12-02 10:00:00']),
            $this->makeTopic($plugins, ['title' => 'Tied second', 'last_posted_at' => '2026-12-02 10:00:00']),
            $this->makeTopic($help, ['title' => 'Pending', 'visibility' => 'pending', 'last_posted_at' => '2026-12-04 10:00:00']),
            $this->makeTopic($staff, ['title' => 'Staff only', 'last_posted_at' => '2026-12-05 10:00:00']),
        ]);
        $this->makeTag('Other', [$this->makeTopic($help, ['title' => 'Not tagged PHP', 'last_posted_at' => '2026-12-03 10:00:00'])]);

        $result = $this->get('forum/tag/php');
        $html   = $result->response()->getBody();

        $result->assertOK();
        $result->assertSee('PHP', 'h1');
        $this->assertSame(['Tied second', 'Tied first'], $this->topicTitles($html));

        $older = $this->get('forum/tag/php', $this->olderLink($html))->response()->getBody();
        $this->assertSame(['Oldest'], $this->topicTitles($older));

        $this->expectException(PageNotFoundException::class);
        $this->get('forum/tag/unknown');
    }

    public function testATopicShowsItsTagsWhereverItIsListedAndTakesAtMostFive(): void
    {
        $forum = $this->makeForum();
        $topic = $this->makeTopic($forum);
        $tags  = array_map($this->makeTag(...), ['Six', 'Five', 'Four', 'Three', 'Two', 'One']);

        // Naming a tag twice counts once, and an unknown one is left out.
        model(TagModel::class)->tagTopic($topic, [...array_slice($tags, 0, 4), $tags[0], 999]);
        model(TagModel::class)->tagTopic($topic, array_slice($tags, 1));

        try {
            model(TagModel::class)->tagTopic($topic, $tags);
            $this->fail('The topic took six tags.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(lang('Koru.tooManyTags', [5]), $e->getMessage());
        }

        foreach (['forum', "forum/f/{$forum}-general", "forum/t/{$topic}-a-topic", 'forum/tag/one'] as $page) {
            preg_match_all('#<a class="koru-tag" href="([^"]+)"[^>]*>([^<]+)</a>#', (string) $this->get($page)->response()->getBody(), $links);

            $this->assertSame(['Five', 'Four', 'One', 'Three', 'Two'], $links[2], $page);
            $this->assertSame(site_url('forum/tag/five'), html_entity_decode($links[1][0]), $page);
        }
    }
}
