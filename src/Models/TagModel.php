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

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Model;
use InvalidArgumentException;
use Koru\Entities\Tag;
use Koru\Entities\Topic;

/**
 * The tags, which admins manage, and the topics that carry them.
 */
class TagModel extends Model
{
    /**
     * The most tags one topic can have.
     */
    public const int MAX_PER_TOPIC = 5;

    protected $table           = 'koru_tags';
    protected $returnType      = Tag::class;
    protected $allowedFields   = ['name', 'slug', 'color'];
    protected $validationRules = [
        // For the `{id}` below.
        'id'    => 'permit_empty|is_natural_no_zero',
        'name'  => 'required|max_length[50]',
        'slug'  => 'required|regex_match[/\A[a-z0-9-]{1,30}\z/]|is_unique[koru_tags.slug,id,{id}]',
        'color' => 'permit_empty|regex_match[/\A#[0-9a-fA-F]{6}\z/]',
    ];
    protected $validationMessages = [
        'slug' => [
            'required'    => 'Koru.tagSlugInvalid',
            'regex_match' => 'Koru.tagSlugInvalid',
            'is_unique'   => 'Koru.tagSlugTaken',
        ],
        'color' => ['regex_match' => 'Koru.colorInvalid'],
    ];
    protected $afterUpdate      = ['bumpPages'];
    protected $afterUpdateBatch = ['bumpPages'];
    protected $afterDelete      = ['untagTopics', 'bumpPages'];

    /**
     * A slug made from a tag's name: `Crème brûlée` becomes `creme-brulee`. Empty when the name has nothing to make
     * one from.
     */
    public static function slugFrom(string $name): string
    {
        helper('url');

        return trim(substr(mb_url_title(str_replace('_', ' ', $name), '-', true), 0, 30), '-');
    }

    /**
     * Gives the topics their `tags`, in one query.
     *
     * @param list<Topic> $topics
     *
     * @return list<Topic>
     */
    public function loadFor(array $topics): array
    {
        if ($topics === []) {
            return [];
        }

        $rows = $this->db->table('koru_topic_tags tt')
            ->select('tt.topic_id, t.*')
            ->join('koru_tags t', 't.id = tt.tag_id')
            ->whereIn('tt.topic_id', array_map(static fn (Topic $topic): int => $topic->id, $topics))
            ->orderBy('t.name')
            ->orderBy('t.id')
            ->get()->getResult(Tag::class);
        $tags = [];

        foreach ($rows as $tag) {
            $tags[(int) $tag->topic_id][] = $tag;
        }

        foreach ($topics as $topic) {
            $topic->tags = $tags[$topic->id] ?? [];
        }

        return $topics;
    }

    /**
     * Replaces a topic's tags. IDs that name no tag are left out.
     *
     * @param list<int> $tagIds
     *
     * @throws DatabaseException        when the save failed, and the topic's tags are as they were
     * @throws InvalidArgumentException when there are more than MAX_PER_TOPIC
     */
    public function tagTopic(int $topicId, array $tagIds): void
    {
        $tagIds = array_unique($tagIds);

        if (count($tagIds) > self::MAX_PER_TOPIC) {
            throw new InvalidArgumentException((string) lang('Koru.tooManyTags', [self::MAX_PER_TOPIC]));
        }

        $known = $tagIds === [] ? [] : $this->db->table($this->table)->select('id')->whereIn('id', $tagIds)->get()->getResultArray();

        $this->db->transStart();
        // Writing to the topic's row locks it, so that two saves at once can't add up to more tags than allowed.
        $this->db->table('koru_topics')->where('id', $topicId)->set('id', 'id', false)->update();
        $this->db->table('koru_topic_tags')->where('topic_id', $topicId)->delete();

        if ($known !== []) {
            $this->db->table('koru_topic_tags')->insertBatch(
                array_map(static fn (array $tag): array => ['topic_id' => $topicId, 'tag_id' => (int) $tag['id']], $known),
            );
        }

        if (! $this->db->transComplete()) {
            throw new DatabaseException("The tags of topic {$topicId} were not saved.");
        }

        service('pageVersions')->topicsChanged([$topicId]);
    }

    /**
     * Any page can show a tag, so a change to one gives them all a new version.
     *
     * @param array<string, mixed> $event
     *
     * @return array<string, mixed>
     */
    protected function bumpPages(array $event): array
    {
        service('pageVersions')->everythingChanged();

        return $event;
    }

    /**
     * Takes deleted tags off their topics.
     *
     * @param array{id: list<int|string>|null, result: bool} $event
     *
     * @return array<string, mixed>
     */
    protected function untagTopics(array $event): array
    {
        // The event comes after a failed delete too.
        if ($event['result'] && ($event['id'] ?? []) !== []) {
            $this->db->table('koru_topic_tags')->whereIn('tag_id', $event['id'])->delete();
        }

        return $event;
    }
}
