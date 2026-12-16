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

namespace Koru;

use Closure;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\I18n\Time;
use Koru\Entities\Forum;
use Koru\Entities\Topic;
use Koru\Models\Readable;
use Koru\Models\TopicModel;
use Throwable;

/**
 * Saves new topics and replies. The post, its position, every counter and `last_*` pointer it changes, and the new version
 * of the pages it shows on are saved together or not at all. Ask refusal() first: saving doesn't.
 */
class Posting
{
    private const string FORMAT = 'markdown';

    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * Why the signed-in member may not start a topic in the forum, or reply to the topic: because of Koru's policies, or
     * else the site's own PostingRule. Null when they may.
     */
    public function refusal(Forum $forum, ?Topic $topic = null): ?PostingRefusal
    {
        $policy = service('koruPolicy');

        if (! ($topic === null ? $policy->can('forums.start', $forum) : $policy->can('topics.reply', $topic))) {
            return new PostingRefusal(lang($topic === null ? 'Koru.cantStart' : 'Koru.cantReply'));
        }

        $rule = config('Koru')->postingRule;

        return $rule === null ? null : (new $rule())->refuse(auth()->user(), $forum, $topic);
    }

    /**
     * @throws DatabaseException when nothing was saved
     */
    public function start(Forum $forum, string $title, NewPost $post): Topic
    {
        $row = $this->rowFor($post);

        return $this->together(function () use ($forum, $title, $row): Topic {
            $topic = [
                'forum_id'       => $forum->id,
                'user_id'        => $row['user_id'],
                'author_name'    => $row['author_name'],
                'title'          => $title,
                'slug'           => TopicModel::slugFrom($title),
                'last_poster_id' => $row['user_id'],
                'last_posted_at' => $row['created_at'],
                'created_at'     => $row['created_at'],
            ];
            $topic['id'] = (int) model('TopicModel')->insert($topic);
            $row += ['topic_id' => $topic['id'], 'forum_id' => $forum->id, 'position' => 1];
            $postId = (int) model('PostModel')->insert($row);

            $this->db->table('koru_topics')->where('id', $topic['id'])->update(['first_post_id' => $postId, 'last_post_id' => $postId]);
            $this->count($row, $postId, topics: 1);

            return new Topic($topic);
        });
    }

    /**
     * @return int|null the post's ID, or null when the topic was locked or hidden since it was read
     *
     * @throws DatabaseException when nothing was saved
     */
    public function reply(Topic $topic, NewPost $post): ?int
    {
        $row = $this->rowFor($post);

        return $this->together(function () use ($topic, $row): ?int {
            // First, as this locks the topic's row: replies at the same moment wait for each other, and so each get a
            // position of their own. The row may also have changed since it was read.
            Readable::published($this->db->table('koru_topics'), 'koru_topics')
                ->where('id', $topic->id)
                ->where('status', 'open')
                ->set('reply_count', 'reply_count + 1', false)
                ->update(['last_poster_id' => $row['user_id'], 'last_posted_at' => $row['created_at'], 'updated_at' => $row['created_at']]);

            if ($this->db->affectedRows() === 0) {
                return null;
            }

            // Hidden and deleted posts keep their positions.
            $last = (int) $this->db->table('koru_posts')->selectMax('position')->where('topic_id', $topic->id)->get()->getRow('position');
            $row += [
                'topic_id' => $topic->id,
                'forum_id' => (int) $this->db->table('koru_topics')->select('forum_id')->where('id', $topic->id)->get()->getRow('forum_id'),
                'position' => $last + 1,
            ];
            // PostModel gives the topic's pages and the lists a new version, which covers the topic's own row too.
            $postId = (int) model('PostModel')->insert($row);

            $this->db->table('koru_topics')->where('id', $topic->id)->update(['last_post_id' => $postId]);
            $this->count($row, $postId);

            return $postId;
        });
    }

    /**
     * The post's row, but for its place in a topic. Renders the body, so do it before anything is locked.
     *
     * @return array<string, int|string>
     */
    private function rowFor(NewPost $post): array
    {
        $class    = config('Koru')->renderers[self::FORMAT];
        $renderer = new $class();
        $rendered = $renderer->render($post->body);

        return [
            'user_id'        => (int) $post->author->id,
            'author_name'    => Authors::nameOf($post->author),
            'body_source'    => $post->body,
            'body_format'    => self::FORMAT,
            'body_html'      => $rendered->html,
            'body_text'      => $rendered->text,
            'render_version' => $renderer->version(),
            'ip_address'     => $post->ipAddress,
            'created_at'     => Time::now()->toDateTimeString(),
        ];
    }

    /**
     * Counts a new post for its forum and author, as Recounter does.
     *
     * @param array<string, int|string> $row
     */
    private function count(array $row, int $postId, int $topics = 0): void
    {
        $this->db->table('koru_forums')->where('id', $row['forum_id'])
            ->set('topic_count', "topic_count + {$topics}", false)
            ->set('post_count', 'post_count + 1', false)
            ->update(['last_post_id' => $postId, 'last_posted_at' => $row['created_at']]);

        // A member's first post adds their row. Two at once would both find none, so let the database decide. Not with
        // ignore(), which some drivers leave out.
        $this->db->table('koru_user_stats')->onConstraint('user_id')->upsertBatch([['user_id' => $row['user_id'], 'last_posted_at' => $row['created_at']]]);
        $this->db->table('koru_user_stats')->where('user_id', $row['user_id'])
            ->set('topic_count', "topic_count + {$topics}", false)
            ->set('post_count', 'post_count + 1', false)
            ->update();
    }

    /**
     * Runs `$write` in a transaction, which any exception rolls back.
     *
     * @template T
     *
     * @param Closure(): T $write
     *
     * @return T
     */
    private function together(Closure $write): mixed
    {
        // By default, CodeIgniter goes on after a failed query in a transaction.
        $this->db->transException(true)->transStart();

        try {
            $result = $write();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        } finally {
            $this->db->transException(false);
        }

        if (! $this->db->transComplete()) {
            throw new DatabaseException('The post was not saved.');
        }

        return $result;
    }
}
