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
use CodeIgniter\Validation\FormatRules;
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
    protected $beforeUpdate = ['fillDefaults', 'normalizeSlug', 'refuseUnnamedMoves'];
    protected $afterInsert  = ['placeInTree'];
    protected $afterUpdate  = ['placeInTree'];

    /**
     * The forums the running update() saves, so that validate() can check the rules that depend on them.
     *
     * @var list<int>
     */
    private array $updating = [];

    public function update($id = null, $row = null): bool
    {
        $this->updating = $id === null ? [] : array_map(intval(...), (array) $id);

        try {
            return parent::update($id, $row);
        } finally {
            $this->updating = [];
        }
    }

    /**
     * Checks the model's rules, then the ones that depend on the forum tree, each broken one as an error on its field:
     * a link forum needs an http or https address, a parent must be a category or forum that isn't the forum itself or
     * one under it, and a forum with forums under it can't become a link. A rule is checked only when the row holds
     * one of its fields; the forum's other values are read from its stored row.
     *
     * The forum is the one update() saves or, as Bonfire's form validates, the one whose ID the row holds.
     *
     * @param mixed $row
     */
    public function validate($row): bool
    {
        if ($this->skipValidation) {
            return true;
        }

        $valid = parent::validate($row);

        // The parent's check returns early when no rule applies, without clearing an earlier save's errors.
        $this->ensureValidation();

        if ($valid) {
            $this->validation->reset();
        }

        $row = (array) $row;
        $ids = $this->updating !== [] ? $this->updating : (isset($row[$this->primaryKey]) ? [(int) $row[$this->primaryKey]] : [null]);

        $errors = [];

        foreach ($ids as $id) {
            $errors += $this->treeErrors($id, $row);
        }

        foreach ($errors as $field => $error) {
            // A field's own rule, such as the address's format, speaks first.
            if (! $this->validation->hasError($field)) {
                $this->validation->setError($field, $error);
            }
        }

        return $valid && $errors === [];
    }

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
     * Stops an update by where() from moving forums: it names no forum, so validate() couldn't check the move for a
     * loop and the paths couldn't follow it.
     *
     * @param array{id: list<int|string>|null, data: array<string, mixed>} $event
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when a move names no forum
     */
    protected function refuseUnnamedMoves(array $event): array
    {
        if (($event['data']['parent_id'] ?? null) !== null && ($event['id'] ?? []) === []) {
            throw new LogicException('Move forums with update() and their IDs, so their paths follow.');
        }

        return $event;
    }

    /**
     * The tree rules that a save of the forum with the row breaks, as messages by field.
     *
     * @param int|null             $id  the forum saved, or null for a new one
     * @param array<string, mixed> $row
     *
     * @return array<string, string>
     */
    private function treeErrors(?int $id, array $row): array
    {
        // Each check queries with a builder of its own, so that a query the caller is building isn't spent.
        return array_filter([
            'link_url'  => $this->linkUrlError($id, $row),
            'parent_id' => $this->parentError($id, $row),
            'type'      => $this->linkTypeError($id, $row),
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function linkUrlError(?int $id, array $row): ?string
    {
        if (! array_key_exists('type', $row) && ! array_key_exists('link_url', $row)) {
            return null;
        }

        $stored = $id === null ? null : $this->db->table($this->table)->select('type, link_url')->where('id', $id)->get()->getRowArray();
        $forum  = $row + ($stored ?? []);

        if (($forum['type'] ?? null) !== 'link' || (new FormatRules())->valid_url_strict((string) ($forum['link_url'] ?? ''), 'http,https')) {
            return null;
        }

        return (string) lang('Koru.linkUrlRequired');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function parentError(?int $id, array $row): ?string
    {
        if (($row['parent_id'] ?? '') === '') {
            return null;
        }

        $parentId   = (int) $row['parent_id'];
        $parentType = $this->db->table($this->table)->select('type')->where('id', $parentId)->where($this->deletedField, null)->get()->getRow('type');

        if ($parentType === null || $parentType === 'link') {
            return (string) lang('Koru.parentInvalid');
        }

        // Read from `parent_id`, so a stale `path` can't hide the loop.
        if ($id !== null && in_array($id, [...$this->ancestorsOf($parentId), $parentId], true)) {
            return (string) lang('Koru.parentIsDescendant');
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function linkTypeError(?int $id, array $row): ?string
    {
        if (($row['type'] ?? null) !== 'link' || $id === null) {
            return null;
        }

        // Deleted forums count too: restoring them would put them under the link.
        return $this->db->table($this->table)->where('parent_id', $id)->countAllResults() > 0 ? (string) lang('Koru.linkHasChildren') : null;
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
