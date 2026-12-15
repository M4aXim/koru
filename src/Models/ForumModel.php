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

use CodeIgniter\Model;
use Koru\Entities\Forum;
use LogicException;

/**
 * The forum tree. Every save keeps `path` and `depth` in step with `parent_id`, for the forum and everything under it.
 */
class ForumModel extends Model
{
    protected $table          = 'koru_forums';
    protected $returnType     = Forum::class;
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;
    protected $allowedFields  = [
        'parent_id', 'type', 'title', 'slug', 'description', 'link_url', 'position', 'is_open', 'deleted_at',
    ];
    protected $validationRules = [
        'type'  => 'required|in_list[category,forum,link]',
        'title' => 'required|max_length[255]',
        // Left empty, it's made from the title.
        'slug' => 'permit_empty|max_length[255]',
        // The index puts it in an href, so only web addresses, whoever saves the forum.
        'link_url' => 'permit_empty|max_length[255]|valid_url_strict[http,https]',
    ];
    protected $beforeInsert = ['fillDefaults', 'normalizeSlug'];
    protected $beforeUpdate = ['fillDefaults', 'normalizeSlug', 'refuseLoops'];
    protected $afterInsert  = ['placeInTree'];
    protected $afterUpdate  = ['placeInTree'];

    /**
     * The forums that aren't deleted, as a tree: the top-level ones in order, each with its `children` in order.
     * A forum under a deleted one is left out with it.
     *
     * @return list<Forum>
     */
    public function tree(): array
    {
        /** @var list<Forum> $forums */
        $forums = $this->orderBy('position')->orderBy('title')->orderBy('id')->findAll();

        $byId = [];

        foreach ($forums as $forum) {
            $byId[$forum->id] = $forum;
        }

        $roots = [];

        foreach ($forums as $forum) {
            if ($forum->parent_id === null) {
                $roots[] = $forum;
            } elseif (isset($byId[$forum->parent_id])) {
                $byId[$forum->parent_id]->children[] = $forum;
            }
        }

        return $roots;
    }

    /**
     * A forum, as opposed to a category or link, that isn't deleted and doesn't sit under a deleted forum, so its page
     * opens exactly when the index lists it. Checking ancestors costs a query only for nested forums.
     */
    public function findReadable(int $id): ?Forum
    {
        $forum = $this->where('type', 'forum')->find($id);

        if (! $forum instanceof Forum) {
            return null;
        }

        $ancestors = array_values(array_diff(array_filter(explode('/', (string) $forum->path)), [(string) $id]));

        // Every ancestor must still be there and not deleted; a purged one counts as hidden too.
        if ($ancestors !== [] && $this->whereIn('id', $ancestors)->countAllResults() !== count($ancestors)) {
            return null;
        }

        return $forum;
    }

    /**
     * Saves an empty position as 0. The column's default only applies when the insert leaves the column out, and a
     * form sends an empty number as null.
     *
     * @param array{data: array<string, mixed>} $event
     *
     * @return array{data: array<string, mixed>}
     */
    protected function fillDefaults(array $event): array
    {
        if (array_key_exists('position', $event['data']) && $event['data']['position'] === null) {
            $event['data']['position'] = 0;
        }

        return $event;
    }

    /**
     * Keeps slugs to what a forum address can hold, whoever saves the forum: `News/Updates?` becomes `newsupdates`.
     * A new forum without a slug, or a save that empties it, gets one made from the title. A slug with nothing left,
     * such as one of only emoji, becomes `forum`.
     *
     * @param array{id?: list<int|string>|null, data: array<string, mixed>} $event
     *
     * @return array{id?: list<int|string>|null, data: array<string, mixed>}
     */
    protected function normalizeSlug(array $event): array
    {
        // Only an update's event names forums.
        if (array_key_exists('id', $event) && ! array_key_exists('slug', $event['data'])) {
            return $event;
        }

        $slug = (string) ($event['data']['slug'] ?? '');

        if ($slug === '') {
            $slug = (string) ($event['data']['title'] ?? $this->db->table($this->table)->select('title')
                ->where('id', $event['id'][0] ?? 0)->get()->getRow('title'));
        }

        helper('url');
        $slug                  = url_title($slug, '-', true);
        $event['data']['slug'] = $slug === '' ? 'forum' : $slug;

        return $event;
    }

    /**
     * Stops an update() from putting a forum under itself or a forum inside it. The parent's line of ancestors is read
     * from `parent_id`, so a stale `path` can't hide a loop. Saves that bypass the model's events, such as
     * updateBatch(), aren't checked.
     *
     * @param array{id: list<int|string>|null, data: array<string, mixed>} $event
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when the new parent is the forum or lies under it, or no forum is named
     */
    protected function refuseLoops(array $event): array
    {
        $parentId = $event['data']['parent_id'] ?? null;

        if ($parentId === null) {
            return $event;
        }

        // An update by where() names no forum, so its path couldn't follow the move.
        if (($event['id'] ?? []) === []) {
            throw new LogicException('Move forums with update() and their IDs, so their paths follow.');
        }

        $line = [...$this->ancestorsOf((int) $parentId), (int) $parentId];

        foreach ($event['id'] as $id) {
            if (in_array((int) $id, $line, true)) {
                throw new LogicException((string) lang('Koru.parentIsDescendant'));
            }
        }

        return $event;
    }

    /**
     * @param array{id: int|list<int>|list<string>|string|null} $event
     *
     * @return array<string, mixed>
     */
    protected function placeInTree(array $event): array
    {
        foreach ((array) ($event['id'] ?? []) as $id) {
            $this->syncPath((int) $id);
        }

        return $event;
    }

    /**
     * Rewrites the path of the forum from its line of ancestors, and the paths of every forum under it to match.
     */
    private function syncPath(int $id): void
    {
        $oldPath = $this->db->table($this->table)->select('path')->where('id', $id)->get()->getRow('path');

        if ($oldPath === null) {
            return;
        }

        $oldPath = (string) $oldPath;
        $newPath = '/' . implode('/', [...$this->ancestorsOf($id), $id]) . '/';

        if ($oldPath === $newPath) {
            return;
        }

        $this->db->transStart();

        $this->db->table($this->table)->where('id', $id)->update(['path' => $newPath, 'depth' => self::depthOf($newPath)]);

        // A new forum has no path yet, so nothing can be under it.
        if ($oldPath !== '') {
            $descendants = $this->db->table($this->table)
                ->select('id, path')
                ->like('path', $oldPath, 'after')
                ->where('id !=', $id)
                ->get()->getResultArray();

            foreach ($descendants as $descendant) {
                $path = $newPath . substr((string) $descendant['path'], strlen($oldPath));

                $this->db->table($this->table)->where('id', $descendant['id'])->update(['path' => $path, 'depth' => self::depthOf($path)]);
            }
        }

        $this->db->transComplete();
    }

    /**
     * The IDs above a forum, from the top level down, followed through `parent_id`, deleted forums included.
     *
     * @return list<int>
     *
     * @throws LogicException when the forums' parents already form a loop
     */
    private function ancestorsOf(int $id): array
    {
        $line = [];
        $seen = [$id => true];

        while (($parentId = $this->db->table($this->table)->select('parent_id')->where('id', $id)->get()->getRow('parent_id')) !== null) {
            $id = (int) $parentId;

            if (isset($seen[$id])) {
                throw new LogicException((string) lang('Koru.parentIsDescendant'));
            }

            $seen[$id] = true;
            array_unshift($line, $id);
        }

        return $line;
    }

    /**
     * How far below the top level a path is: `/3/` is 0, `/3/12/` is 1.
     */
    private static function depthOf(string $path): int
    {
        return substr_count($path, '/') - 2;
    }
}
