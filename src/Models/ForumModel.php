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

/**
 * The forum tree. Every save keeps `path` and `depth` in step with `parent_id`, for the forum and everything under it.
 */
class ForumModel extends Model
{
    public const TYPES = ['category', 'forum', 'link'];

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
    protected $afterInsert = ['placeInTree'];
    protected $afterUpdate = ['placeInTree'];

    /**
     * The forums that aren't deleted, as a tree: the top-level ones in order, each with its `children` in order.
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
            if ($forum->parent_id !== null && isset($byId[$forum->parent_id])) {
                $byId[$forum->parent_id]->children[] = $forum;
            } else {
                $roots[] = $forum;
            }
        }

        return $roots;
    }

    /**
     * @param array{id: int|list<int>|string|list<string>|null} $event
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
        $table = $this->db->table($this->table);
        $row   = $table->select('path, parent_id')->where('id', $id)->get()->getRowArray();

        if ($row === null) {
            return;
        }

        $parentPath = '/';

        if ($row['parent_id'] !== null) {
            $parentPath = (string) ($this->db->table($this->table)->select('path')->where('id', $row['parent_id'])->get()->getRow('path') ?? '/');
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
     * How far below the top level a path is: `/3/` is 0, `/3/12/` is 1.
     */
    private static function depthOf(string $path): int
    {
        return substr_count($path, '/') - 2;
    }
}
