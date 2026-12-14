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
        'slug'  => 'required|max_length[255]',
    ];
    protected $beforeUpdate = ['refuseLoops'];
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
     * Stops any save, not only the admin form's, from putting a forum under itself or a forum inside it.
     *
     * @param array{id: list<int|string>, data: array<string, mixed>} $event
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when the new parent is the forum or lies under it
     */
    protected function refuseLoops(array $event): array
    {
        $parentId = $event['data']['parent_id'] ?? null;

        if ($parentId === null) {
            return $event;
        }

        $parentPath = (string) $this->pathOf((int) $parentId);

        foreach ($event['id'] as $id) {
            if ((int) $id === (int) $parentId || str_contains($parentPath, "/{$id}/")) {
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
     * Rewrites the path of the forum from its parent's, and the paths of every forum under it to match.
     */
    private function syncPath(int $id): void
    {
        $row = $this->db->table($this->table)->select('path, parent_id')->where('id', $id)->get()->getRowArray();

        if ($row === null) {
            return;
        }

        $parentPath = '/';

        if ($row['parent_id'] !== null) {
            // A parent saved without its path, such as by an import, gets it first.
            if ($this->pathOf((int) $row['parent_id']) === '') {
                $this->syncPath((int) $row['parent_id']);
            }

            $parentPath = $this->pathOf((int) $row['parent_id']) ?? '/';
        }

        $oldPath = (string) $row['path'];
        $newPath = $parentPath . $id . '/';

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
     * The stored path of a forum, deleted or not, or null when there is no such forum.
     */
    private function pathOf(int $id): ?string
    {
        $path = $this->db->table($this->table)->select('path')->where('id', $id)->get()->getRow('path');

        return $path === null ? null : (string) $path;
    }

    /**
     * How far below the top level a path is: `/3/` is 0, `/3/12/` is 1.
     */
    private static function depthOf(string $path): int
    {
        return substr_count($path, '/') - 2;
    }
}
