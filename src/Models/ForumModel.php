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
use Koru\Policies\ForumPolicy;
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
    protected $beforeInsert = ['refuseUncheckedLoops', 'fillDefaults', 'normalizeSlug'];
    protected $beforeUpdate = ['refuseUncheckedChanges', 'refuseUncheckedLoops', 'fillDefaults', 'normalizeSlug'];
    protected $afterInsert  = ['placeInTree', 'clearAccess'];
    protected $afterUpdate  = ['placeInTree', 'clearAccess'];
    protected $afterDelete  = ['clearAccess'];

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

        // The parent's check returns early when no rule applies, without clearing an earlier save's errors.
        $this->ensureValidation();
        $this->validation->reset();

        $valid = parent::validate($row);
        $row   = (array) $row;

        if ($this->updating !== []) {
            $ids = $this->updating;
        } else {
            // A new forum has no ID.
            $ids = [isset($row[$this->primaryKey]) ? (int) $row[$this->primaryKey] : null];
        }

        $errors = [];

        foreach ($ids as $id) {
            $errors += $this->treeErrors($id, $row);
        }

        foreach ($errors as $field => $error) {
            $this->validation->setError($field, $error);
        }

        return $valid && $errors === [];
    }

    /**
     * The forums a reader can see, as a tree: the top-level ones in order, each with its `children` in order.
     * A forum under a hidden one is left out with it.
     *
     * @return list<Forum>
     */
    public function tree(): array
    {
        Readable::forums($this->builder(), $this->table);

        $forums = $this->findViewable();
        $byId   = [];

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
     * The forums, as opposed to categories and links, in a tree() a reader can see, by ID.
     *
     * @param list<Forum> $tree
     *
     * @return array<int, Forum>
     */
    public function readableForums(array $tree): array
    {
        $forums = [];

        while (($forum = array_pop($tree)) !== null) {
            if ($forum->type === 'forum') {
                $forums[$forum->id] = $forum;
            }

            array_push($tree, ...$forum->children);
        }

        return $forums;
    }

    /**
     * The IDs of the forums that guests can read, whoever asks. What a guest may view everyone may, so the current
     * user's own forums include them all.
     *
     * @return list<int>
     */
    public function guestForumIds(): array
    {
        $policy = new ForumPolicy(service('forumAccess'));
        $forums = array_filter($this->readableForums($this->tree()), static fn (Forum $forum): bool => $policy->view(null, $forum));
        $ids    = array_keys($forums);
        sort($ids);

        return $ids;
    }

    /**
     * The top-level categories a reader can see, in the index's order, without their forums.
     *
     * @return list<Forum>
     */
    public function categories(): array
    {
        Readable::forums($this->builder(), $this->table)->where('parent_id', null)->where('type', 'category');

        return $this->findViewable();
    }

    /**
     * A forum, as opposed to a category or link, that a reader can see, so its page opens exactly when the index
     * lists it.
     */
    public function findReadable(int $id): ?Forum
    {
        Readable::forums($this->builder(), $this->table)->where('type', 'forum');
        $forum = $this->find($id);

        return $forum instanceof Forum && service('koruPolicy')->can('forums.view', $forum) && Readable::inLiveLine($this->db, $forum)
            ? $forum
            : null;
    }

    /**
     * Runs the query being built, in the index's order, and keeps the forums the current user may view.
     *
     * @return list<Forum>
     */
    private function findViewable(): array
    {
        $forums = $this->orderBy('position')->orderBy('title')->orderBy('id')->findAll();

        return array_values(array_filter($forums, static fn (Forum $forum): bool => service('koruPolicy')->can('forums.view', $forum)));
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
     * Stops the updates that the tree rules can't check: one by where() that changes a parent, type or link address,
     * since it names no forum to check or to move the path of, and one that empties the slug of other than one forum,
     * which would give them all one title's slug.
     *
     * @param array{id: list<int|string>|null, data: array<string, mixed>} $event
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when the update is one of those
     */
    protected function refuseUncheckedChanges(array $event): array
    {
        $ids  = $event['id'] ?? [];
        $data = $event['data'];

        if ($ids === [] && array_intersect_key($data, array_flip(['parent_id', 'type', 'link_url'])) !== []) {
            throw new LogicException((string) lang('Koru.unnamedTreeChange'));
        }

        if (array_key_exists('slug', $data) && (string) $data['slug'] === '' && ! isset($data['title']) && count($ids) !== 1) {
            throw new LogicException((string) lang('Koru.slugOfManyEmptied'));
        }

        return $event;
    }

    /**
     * Stops a save that skips validation from making a loop, after which no path could be synced.
     *
     * @param array{id?: list<int|string>|null, data: array<string, mixed>} $event
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when the save would make a loop
     */
    protected function refuseUncheckedLoops(array $event): array
    {
        if (! $this->skipValidation || ! isset($event['data']['parent_id'])) {
            return $event;
        }

        // An insert's event names no forum: a new one makes a loop only under a parent whose line already loops.
        foreach ($event['id'] ?? [null] as $id) {
            if ($this->makesLoop($id === null ? null : (int) $id, (int) $event['data']['parent_id'])) {
                throw new LogicException((string) lang('Koru.parentIsDescendant'));
            }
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

        $forum = $row;

        if ($id !== null && (! array_key_exists('type', $row) || ! array_key_exists('link_url', $row))) {
            $forum += $this->db->table($this->table)->select('type, link_url')->where('id', $id)->get()->getRowArray() ?? [];
        }

        // The model's rule on `link_url` checks the address's format; this one that a link has one.
        return ($forum['type'] ?? null) === 'link' && (string) ($forum['link_url'] ?? '') === '' ? (string) lang('Koru.linkUrlRequired') : null;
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

        return $this->makesLoop($id, $parentId) ? (string) lang('Koru.parentIsDescendant') : null;
    }

    /**
     * Whether putting the forum under the parent would make a loop: the parent is the forum or lies under it, or the
     * parent's own line already loops. Read from `parent_id`, so a stale `path` can't hide one.
     *
     * @param int|null $id the forum, or null for a new one
     */
    private function makesLoop(?int $id, int $parentId): bool
    {
        try {
            return in_array($id, [...$this->ancestorsOf($parentId), $parentId], true);
        } catch (LogicException) {
            return true;
        }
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
     * A forum inherits access from its parents, so a change to the tree can change who sees what.
     *
     * @param array<string, mixed> $event
     *
     * @return array<string, mixed>
     */
    protected function clearAccess(array $event): array
    {
        service('forumAccess')->clear();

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
