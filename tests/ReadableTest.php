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

use Koru\Entities\Forum;
use Koru\Entities\Post;
use Koru\Entities\Topic;
use Koru\Models\ForumModel;
use Koru\Models\PostModel;
use Koru\Models\TopicModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class ReadableTest extends TestCase
{
    use ForumFixtures;

    /**
     * @param callable(self, array{category: int, forum: int, topic: int, post: int}): mixed $hide
     * @param array{forum: bool, topic: bool, post: bool}                                    $readable
     */
    #[DataProvider('provideReaderSeesWhatIsPublishedAndUndeletedUnderLiveForums')]
    public function testReaderSeesWhatIsPublishedAndUndeletedUnderLiveForums(callable $hide, array $readable): void
    {
        $category = $this->makeForum(['type' => 'category', 'title' => 'Staff', 'slug' => 'staff']);
        $forum    = $this->makeForum(['title' => 'Internal', 'slug' => 'internal', 'parent_id' => $category]);
        $topic    = $this->makeTopic($forum);
        $post     = $this->makePost($topic, $forum, ['position' => 2]);

        $hide($this, ['category' => $category, 'forum' => $forum, 'topic' => $topic, 'post' => $post]);

        $this->assertSame($readable, [
            'forum' => model(ForumModel::class)->findReadable($forum) instanceof Forum,
            'topic' => model(TopicModel::class)->findForReading($topic) instanceof Topic,
            'post'  => model(PostModel::class)->findForPermalink($post) instanceof Post,
        ]);
    }

    /**
     * @return iterable<string, array{callable(self, array{category: int, forum: int, topic: int, post: int}): mixed, array{forum: bool, topic: bool, post: bool}}>
     */
    public static function provideReaderSeesWhatIsPublishedAndUndeletedUnderLiveForums(): iterable
    {
        $deleted = ['deleted_at' => '2026-12-02 12:00:00'];

        yield 'nothing hidden' => [static function (): void {}, ['forum' => true, 'topic' => true, 'post' => true]];

        yield 'category deleted' => [
            static fn (self $test, array $ids) => model(ForumModel::class)->delete($ids['category']),
            ['forum' => false, 'topic' => false, 'post' => false],
        ];

        yield 'category purged' => [
            static fn (self $test, array $ids) => model(ForumModel::class)->delete($ids['category'], true),
            ['forum' => false, 'topic' => false, 'post' => false],
        ];

        yield 'forum deleted' => [
            static fn (self $test, array $ids) => model(ForumModel::class)->delete($ids['forum']),
            ['forum' => false, 'topic' => false, 'post' => false],
        ];

        yield 'topic pending' => [
            static fn (self $test, array $ids) => $test->db->table('koru_topics')->where('id', $ids['topic'])->update(['visibility' => 'pending']),
            ['forum' => true, 'topic' => false, 'post' => false],
        ];

        yield 'topic deleted' => [
            static fn (self $test, array $ids) => $test->db->table('koru_topics')->where('id', $ids['topic'])->update($deleted),
            ['forum' => true, 'topic' => false, 'post' => false],
        ];

        yield 'post pending' => [
            static fn (self $test, array $ids) => $test->db->table('koru_posts')->where('id', $ids['post'])->update(['visibility' => 'pending']),
            ['forum' => true, 'topic' => true, 'post' => false],
        ];

        yield 'post deleted' => [
            static fn (self $test, array $ids) => $test->db->table('koru_posts')->where('id', $ids['post'])->update($deleted),
            ['forum' => true, 'topic' => true, 'post' => false],
        ];
    }
}
