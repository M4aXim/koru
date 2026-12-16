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

namespace Koru\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\I18n\Time;
use CodeIgniter\Model;
use Koru\Authors;
use Koru\Entities\Forum;
use Koru\Entities\Topic;

class TopicModel extends Model
{
    /**
     * What replies, readers and reactions change on a topic. A save of only these takes nothing off a page.
     */
    private const array ACTIVITY = ['reply_count', 'view_count', 'reaction_count', 'hot_score', 'last_post_id', 'last_poster_id', 'last_posted_at', 'updated_at'];

    protected $table            = 'koru_topics';
    protected $returnType       = Topic::class;
    protected $useTimestamps    = true;
    protected $useSoftDeletes   = true;
    protected $allowedFields    = ['forum_id', 'user_id', 'author_name', 'title', 'slug', 'last_poster_id', 'last_posted_at', 'created_at'];
    protected $afterInsert      = ['bumpLists'];
    protected $afterInsertBatch = ['bumpLists'];
    protected $afterUpdate      = ['bumpTopics'];
    protected $afterUpdateBatch = ['bumpTopics'];
    protected $afterDelete      = ['bumpTopics'];

    /**
     * A slug made from a topic's title, of what an address can hold: `Crème brûlée?` becomes `creme-brulee`. One with
     * nothing to make it from, such as only emoji, gets `topic`.
     */
    public static function slugFrom(string $title): string
    {
        helper(['text', 'url']);

        $slug = url_title((string) preg_replace('/[^\x20-\x7E]+/', ' ', convert_accented_characters($title)), '-', true);
        $slug = trim(substr($slug, 0, 100), '-');

        return $slug === '' ? 'topic' : $slug;
    }

    /**
     * A topic a reader can see, with its readable `forum`, and its last post's position as `last_position` so its page
     * count needs no more queries.
     */
    public function findForReading(int $id): ?Topic
    {
        Readable::published($this->builder(), $this->table)
            ->select("{$this->table}.*, last.position AS last_position")
            ->join('koru_posts last', "last.id = {$this->table}.last_post_id", 'left');
        $topic = $this->find($id);

        if (! $topic instanceof Topic) {
            return null;
        }

        $topic->forum = model('ForumModel')->findReadable($topic->forum_id);

        return $topic->forum instanceof Forum ? $topic : null;
    }

    /**
     * A forum's published topics, pinned ones first, then by latest activity. Reads the
     * (forum_id, visibility, is_pinned, last_posted_at, id) index in order. With `$before`, starts after that topic
     * instead of skipping `$offset` rows, so a deep page costs the same as the first. Each has its `tags` and `author`.
     *
     * @return list<Topic>
     */
    public function listForForum(int $forumId, int $limit, int $offset = 0, ?Topic $before = null): array
    {
        Readable::published($this->builder(), $this->table)->where('forum_id', $forumId);

        if ($before instanceof Topic) {
            $this->after($before);
        }

        return Authors::loadFor(model('TagModel')->loadFor($this->orderBy('is_pinned', 'DESC')
            ->orderBy('last_posted_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll($limit, $offset)));
    }

    /**
     * The published topics in `$forums`, by latest activity, pinned or not, each with its `tags` and `author`. With `$before`,
     * starts after that topic. Reads the (visibility, last_posted_at, id) index in order or, with `unanswered`, the
     * (visibility, answer_post_id, reply_count, last_posted_at) one. No index has both a topic's tags and its latest
     * activity, so with `tag` the database either walks the first index or sorts all the tag's topics.
     *
     * @param list<int>                                                $forums the forums a reader can see
     * @param array{unanswered?: bool, author?: int|string, tag?: int} $only   only topics with no replies and no
     *                                                                         accepted answer, only those a member
     *                                                                         started, or only those with a tag
     *
     * @return list<Topic>
     */
    public function listLatest(array $forums, int $limit, ?Topic $before = null, array $only = []): array
    {
        if ($forums === []) {
            return [];
        }

        Readable::published($this->builder(), $this->table)->whereIn('forum_id', $forums);

        if ($only['unanswered'] ?? false) {
            $this->where('answer_post_id', null)->where('reply_count', 0);
        }

        if (isset($only['author'])) {
            $this->where('user_id', $only['author']);
        }

        if (isset($only['tag'])) {
            $this->whereIn('id', static fn (BaseBuilder $query): BaseBuilder => $query->select('topic_id')->from('koru_topic_tags')->where('tag_id', $only['tag']));
        }

        if ($before instanceof Topic) {
            $this->olderThan($before);
        }

        return Authors::loadFor(model('TagModel')->loadFor($this->orderBy('last_posted_at', 'DESC')->orderBy('id', 'DESC')->findAll($limit)));
    }

    /**
     * The latest activity among the published topics in `$forums`, by range of `$size` IDs. Range 1 starts at ID 1, and
     * a range without such topics is left out. Reads every topic.
     *
     * @param list<int> $forums
     *
     * @return array<int, Time>
     */
    public function latestByRange(array $forums, int $size): array
    {
        if ($forums === []) {
            return [];
        }

        // The last ID of the range before. Without a division, as only some databases round those down.
        $before = "id - 1 - (id - 1) % {$size}";
        $rows   = Readable::published($this->db->table($this->table), $this->table)
            ->select("{$before} AS ids_before", false)
            ->selectMax('last_posted_at')
            ->whereIn('forum_id', $forums)
            ->groupBy($before, false)
            ->orderBy('ids_before')
            ->get()->getResultArray();
        $latest = [];

        foreach ($rows as $row) {
            $latest[intdiv((int) $row['ids_before'], $size) + 1] = Time::parse((string) $row['last_posted_at']);
        }

        return $latest;
    }

    /**
     * The published topics in `$forums` whose IDs are in range `$range` of latestByRange(), with only what their
     * address and latest activity need.
     *
     * @param list<int> $forums
     *
     * @return list<Topic>
     */
    public function inRange(array $forums, int $range, int $size): array
    {
        if ($forums === []) {
            return [];
        }

        Readable::published($this->builder(), $this->table)->whereIn('forum_id', $forums);

        return $this->select('id, slug, last_posted_at')
            ->where('id >', ($range - 1) * $size)
            ->where('id <=', $range * $size)
            ->orderBy('id')
            ->findAll();
    }

    /**
     * Gives the pages that list topics a new version, after new topics.
     *
     * @param array<string, mixed> $event
     *
     * @return array<string, mixed>
     */
    protected function bumpLists(array $event): array
    {
        service('pageVersions')->topicsChanged([]);

        return $event;
    }

    /**
     * Gives the pages that show the saved or deleted topics a new version.
     *
     * @param array<string, mixed> $event
     *
     * @return array<string, mixed>
     */
    protected function bumpTopics(array $event): array
    {
        $ids = (array) ($event['id'] ?? []);

        // An update by where(), or of a batch, doesn't say which.
        if ($ids === []) {
            service('pageVersions')->everythingChanged();
        } else {
            service('pageVersions')->topicsChanged($ids, isset($event['data']) && array_diff(array_keys($event['data']), self::ACTIVITY) === []);
        }

        return $event;
    }

    /**
     * Topics that sort after `$topic` in a topic list: (is_pinned, last_posted_at, id) less than its own, spelled out
     * because not every driver compares row values. Within the topic's own pinned group, the equality on `is_pinned`
     * and the `<=` bound on `last_posted_at` let the index seek straight to the cursor. After a pinned topic, every
     * unpinned one follows too.
     */
    private function after(Topic $topic): void
    {
        $pinned = (int) $topic->toRawArray()['is_pinned'];

        $this->groupStart();

        if ($pinned === 1) {
            $this->where('is_pinned', 0)->orGroupStart();
        }

        $this->where('is_pinned', $pinned);
        $this->olderThan($topic);

        if ($pinned === 1) {
            $this->groupEnd();
        }

        $this->groupEnd();
    }

    /**
     * Topics whose (last_posted_at, id) is less than `$topic`'s. The `<=` bound lets the index seek to the cursor.
     */
    private function olderThan(Topic $topic): void
    {
        $postedAt = $topic->toRawArray()['last_posted_at'];

        $this->where('last_posted_at <=', $postedAt)
            ->groupStart()
            ->where('last_posted_at <', $postedAt)
            ->orWhere('id <', $topic->id)
            ->groupEnd();
    }
}
