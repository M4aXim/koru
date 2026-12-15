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

namespace Koru\Controllers\Admin;

use Bonfire\Core\AdminController;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Koru\Entities\Forum;
use Koru\Policies\ForumAccess;

/**
 * The Access tab of a forum in the admin: which groups may view it, start topics and reply.
 */
class ForumAccessController extends AdminController
{
    public function edit(string $id): RedirectResponse|string
    {
        if (! auth()->user()->can('koru.forums.edit')) {
            return redirect()->to(ADMIN_AREA)->with('error', lang('Bonfire.notAuthorized'));
        }

        $forum = $this->forum($id);
        $saved = service('forumAccess')->groupsOf($forum->id);

        return $this->render('Koru\Views\admin\forum_access', [
            'forum'      => $forum,
            'restricted' => $saved !== null,
            'groups'     => $this->groups($saved ?? []),
            'saved'      => $saved ?? [],
        ]);
    }

    public function save(string $id): RedirectResponse
    {
        if (! auth()->user()->can('koru.forums.edit')) {
            return redirect()->to(ADMIN_AREA)->with('error', lang('Bonfire.notAuthorized'));
        }

        $forum  = $this->forum($id);
        $access = service('forumAccess');
        $groups = null;

        if ($this->request->getPost('restricted') === '1') {
            $posted = (array) $this->request->getPost('groups');
            $groups = [];

            foreach (array_keys($this->groups($access->groupsOf($forum->id) ?? [])) as $group) {
                $abilities = $posted[$group] ?? [];

                if (is_array($abilities) && $abilities !== []) {
                    $groups[$group] = $abilities;
                }
            }
        }

        $access->save($forum->id, $groups);

        return redirect()->to(url_to('forums-access', $forum->id))->with('message', lang('Resources.saved'));
    }

    private function forum(string $id): Forum
    {
        return model('ForumModel')->find((int) $id) ?? throw PageNotFoundException::forPageNotFound();
    }

    /**
     * The groups to choose from, as titles by name: everyone, then Shield's, then any that the forum still names but
     * that no longer exist, so that saving doesn't drop them.
     *
     * @param array<string, list<string>> $saved
     *
     * @return array<string, string>
     */
    private function groups(array $saved): array
    {
        $titles = array_map(static fn (array $group): string => $group['title'], setting('AuthGroups.groups'));
        $names  = array_map(strval(...), array_keys($saved));

        return [ForumAccess::EVERYONE => lang('Koru.everyone')] + $titles + array_combine($names, $names);
    }
}
