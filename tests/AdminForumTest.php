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

use Bonfire\Users\Models\UserModel;
use Bonfire\Users\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\TestResponse;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Koru\Models\ForumModel;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class AdminForumTest extends TestCase
{
    use AuthenticationTesting;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = fake(UserModel::class);
        $this->manager->addGroup('admin');
        $this->manager->addPermission('koru.forums.list', 'koru.forums.create', 'koru.forums.edit');
    }

    public function testOnlyForumManagersReachTheForumAdmin(): void
    {
        $admin = fake(UserModel::class);
        $admin->addGroup('admin');

        $this->actingAs($this->manager)->get(ADMIN_AREA)->assertSee(site_url(ADMIN_AREA . '/forums'));
        $this->actingAs($this->manager)->get(ADMIN_AREA . '/forums')->assertOK();
        $this->actingAs($this->manager)->get(ADMIN_AREA . '/forums/new')->assertSee(lang('Koru.parent'));

        $this->actingAs($admin)->get(ADMIN_AREA)->assertDontSee(site_url(ADMIN_AREA . '/forums'));
        $this->actingAs($admin)->get(ADMIN_AREA . '/forums')->assertRedirectTo(site_url(ADMIN_AREA));
    }

    public function testManagersRestrictAForumToGroupsOnItsAccessTab(): void
    {
        $forum = $this->createForum(['type' => 'forum', 'title' => 'Testing']);
        $tab   = ADMIN_AREA . "/forums/{$forum['id']}/access";

        $this->actingAs($this->manager)->get(ADMIN_AREA . "/forums/{$forum['id']}")->assertSee(site_url($tab));
        $this->assertSame([], $this->checkedBoxes($tab));

        $this->post($tab, ['restricted' => '1', 'groups' => ['beta' => ['view', 'reply'], 'made-up' => ['view'], '*' => 'view']])
            ->assertRedirectTo(site_url($tab));
        $this->assertSame(['restricted', 'groups[beta][] view', 'groups[beta][] reply'], $this->checkedBoxes($tab));

        // Restricted to nobody is not the same as unrestricted.
        $this->post($tab, ['restricted' => '1']);
        $this->assertSame(['restricted'], $this->checkedBoxes($tab));

        // A group that no longer exists keeps its row, so that saving the tab can't widen access by dropping it.
        service('forumAccess')->save((int) $forum['id'], ['retired' => ['view']]);
        $this->assertSame(['restricted', 'groups[retired][] view'], $this->checkedBoxes($tab));

        $stranger = fake(UserModel::class);
        $stranger->addGroup('admin');
        $this->actingAs($stranger)->post($tab, ['restricted' => '0'])->assertRedirectTo(site_url(ADMIN_AREA));
        $this->actingAs($this->manager);
        $this->assertSame(['restricted', 'groups[retired][] view'], $this->checkedBoxes($tab));

        $this->post($tab, ['restricted' => '0', 'groups' => ['beta' => ['view']]]);
        $this->assertSame([], $this->checkedBoxes($tab));
    }

    public function testIssue42SavesAForumWithPositionLeftEmptyAtPositionZero(): void
    {
        $forum = $this->createForum(['type' => 'forum', 'title' => 'Show and tell', 'position' => '']);

        $this->assertSame(0, (int) $forum['position']);
    }

    public function testIssue42TheModelFillsInPositionAndSlug(): void
    {
        $forums = model(ForumModel::class);
        $news   = $forums->insert(['type' => 'forum', 'title' => 'News & Updates', 'position' => null]);
        $party  = $forums->insert(['type' => 'forum', 'title' => '🎉', 'slug' => '']);

        $this->seeInDatabase('koru_forums', ['id' => $news, 'slug' => 'news-updates', 'position' => 0]);
        $this->seeInDatabase('koru_forums', ['id' => $party, 'slug' => 'forum']);

        // An edit that only clears the slug, as the admin form sends it, makes it from the stored title.
        $forums->update($news, ['slug' => 'old']);
        $forums->update($news, ['slug' => '']);
        $this->seeInDatabase('koru_forums', ['id' => $news, 'slug' => 'news-updates']);
    }

    public function testNestingAForumUnderACategoryRecordsItsPlaceInTheTree(): void
    {
        $category = $this->createForum(['type' => 'category', 'title' => 'Garret']);
        $forum    = $this->createForum(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => (string) $category['id']]);

        $this->assertSame("/{$category['id']}/", $category['path']);
        $this->assertSame(0, (int) $category['depth']);
        $this->assertSame("/{$category['id']}/{$forum['id']}/", $forum['path']);
        $this->assertSame(1, (int) $forum['depth']);

        // The list names each forum's parent, and still sorts and searches with the parent joined in.
        $this->actingAs($this->manager)->get(ADMIN_AREA . '/forums?sort=title&dir=desc&search=Plug')
            ->assertSee('Garret', 'td');
    }

    public function testMovingAForumMovesEverythingUnderIt(): void
    {
        $garret  = $this->createForum(['type' => 'category', 'title' => 'Garret']);
        $plugins = $this->createForum(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => (string) $garret['id']]);
        $themes  = $this->createForum(['type' => 'forum', 'title' => 'Themes', 'parent_id' => (string) $plugins['id']]);
        $archive = $this->createForum(['type' => 'category', 'title' => 'Archive']);

        $this->saveForum($plugins, ['parent_id' => (string) $archive['id']])->assertRedirect();

        $themes = $this->db->table('koru_forums')->where('id', $themes['id'])->get()->getRowArray();
        $this->assertSame("/{$archive['id']}/{$plugins['id']}/{$themes['id']}/", $themes['path']);
        $this->assertSame(2, (int) $themes['depth']);
    }

    public function testRefusesToNestAForumUnderItselfOrAForumInsideIt(): void
    {
        $garret  = $this->createForum(['type' => 'category', 'title' => 'Garret']);
        $plugins = $this->createForum(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => (string) $garret['id']]);

        foreach ([$garret, $plugins] as $parent) {
            $this->saveForum($garret, ['parent_id' => (string) $parent['id']])->assertSee(lang('Koru.parentIsDescendant'));
        }

        $this->seeInDatabase('koru_forums', ['id' => $garret['id'], 'parent_id' => null, 'path' => "/{$garret['id']}/"]);
    }

    /**
     * @param array<string, int|string> $data a `parent_id` names a forum of the fixture, or is an ID
     */
    #[DataProvider('provideIssue42TheModelRefusesABrokenRuleWithAnError')]
    public function testIssue42TheModelRefusesABrokenRuleWithAnError(?string $target, array $data, string $field, string $error): void
    {
        $forums = model(ForumModel::class);
        $ids    = ['garret' => $forums->insert(['type' => 'category', 'title' => 'Garret'])];
        $ids += [
            'plugins' => $forums->insert(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => $ids['garret']]),
            'docs'    => $forums->insert(['type' => 'link', 'title' => 'Docs', 'link_url' => 'https://example.org']),
            'looped'  => $forums->insert(['type' => 'forum', 'title' => 'Looped']),
        ];
        // Rows saved without their paths, or in a loop, as an import might leave them, mustn't hide a broken rule.
        $this->db->table('koru_forums')->update(['path' => '']);
        $this->db->table('koru_forums')->where('id', $ids['looped'])->update(['parent_id' => $ids['looped']]);
        $before = $this->db->table('koru_forums')->get()->getResultArray();

        if (isset($data['parent_id'])) {
            $data['parent_id'] = $ids[$data['parent_id']] ?? $data['parent_id'];
        }

        $saved = $target === null ? $forums->insert($data) : $forums->update($ids[$target], $data);

        $this->assertFalse($saved);
        $this->assertSame([$field => lang("Koru.{$error}")], $forums->errors());
        $this->assertSame($before, $this->db->table('koru_forums')->get()->getResultArray());
    }

    /**
     * @return iterable<string, array{string|null, array<string, int|string>, string, string}>
     */
    public static function provideIssue42TheModelRefusesABrokenRuleWithAnError(): iterable
    {
        yield 'a new link without an address' => [null, ['type' => 'link', 'title' => 'Wiki'], 'link_url', 'linkUrlRequired'];

        yield 'a forum turned into a link without an address' => ['plugins', ['type' => 'link'], 'link_url', 'linkUrlRequired'];

        yield 'a link whose address is cleared' => ['docs', ['link_url' => ''], 'link_url', 'linkUrlRequired'];

        yield 'a parent that is a link' => [null, ['type' => 'forum', 'title' => 'Wiki', 'parent_id' => 'docs'], 'parent_id', 'parentInvalid'];

        yield 'a parent that does not exist' => [null, ['type' => 'forum', 'title' => 'Wiki', 'parent_id' => 999], 'parent_id', 'parentInvalid'];

        yield 'a forum under itself' => ['garret', ['parent_id' => 'garret'], 'parent_id', 'parentIsDescendant'];

        yield 'a forum under one inside it' => ['garret', ['parent_id' => 'plugins'], 'parent_id', 'parentIsDescendant'];

        yield 'a parent whose line already loops' => [null, ['type' => 'forum', 'title' => 'Wiki', 'parent_id' => 'looped'], 'parent_id', 'parentIsDescendant'];

        yield 'a link with forums under it' => ['garret', ['type' => 'link', 'link_url' => 'https://example.org'], 'type', 'linkHasChildren'];
    }

    public function testIssue42TheModelRefusesSavesItsRulesCantCheck(): void
    {
        $forums  = model(ForumModel::class);
        $garret  = $forums->insert(['type' => 'category', 'title' => 'Garret']);
        $plugins = $forums->insert(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => $garret]);
        $looped  = $forums->insert(['type' => 'forum', 'title' => 'Looped']);
        $this->db->table('koru_forums')->where('id', $looped)->update(['parent_id' => $looped]);
        $before = $this->db->table('koru_forums')->get()->getResultArray();

        // Each save gets a model of its own, so that one's refusal leaves nothing behind for the next.
        $saves = [
            'a type change by where()'                      => static fn (ForumModel $m) => $m->where('id', $garret)->set(['type' => 'link', 'link_url' => 'https://example.org'])->update(),
            'a move to the top level by where()'            => static fn (ForumModel $m) => $m->where('id', $plugins)->set('parent_id', null)->update(),
            'an emptied slug of two forums'                 => static fn (ForumModel $m) => $m->update([$garret, $plugins], ['slug' => '']),
            'a loop saved without validation'               => static fn (ForumModel $m) => $m->skipValidation()->update($garret, ['parent_id' => $plugins]),
            'a forum added without validation under a loop' => static fn (ForumModel $m) => $m->skipValidation()->insert(['type' => 'forum', 'title' => 'Wiki', 'slug' => 'wiki', 'parent_id' => $looped]),
        ];

        foreach ($saves as $save => $run) {
            try {
                $run(new ForumModel());
                $this->fail("The model saved {$save}.");
            } catch (LogicException) {
                // Refused, as it should be.
            }
        }

        $this->assertSame($before, $this->db->table('koru_forums')->get()->getResultArray());
    }

    public function testTheModelOnlyStoresWebAddressesForLinkForums(): void
    {
        $saved = model(ForumModel::class)->insert(['type' => 'link', 'title' => 'Docs', 'slug' => 'docs', 'link_url' => 'javascript:alert(1)']);

        $this->assertFalse($saved);
        $this->dontSeeInDatabase('koru_forums', ['title' => 'Docs']);
    }

    public function testRefusesToTurnAForumWithForumsUnderItIntoALink(): void
    {
        $garret = $this->createForum(['type' => 'category', 'title' => 'Garret']);
        $this->createForum(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => (string) $garret['id']]);

        $this->saveForum($garret, ['type' => 'link', 'link_url' => 'https://example.org'])->assertSee(lang('Koru.linkHasChildren'));
        $this->seeInDatabase('koru_forums', ['id' => $garret['id'], 'type' => 'category']);
    }

    /**
     * The name of each checked box on the page, with its value for a group's abilities.
     *
     * @return list<string>
     */
    private function checkedBoxes(string $path): array
    {
        $result = $this->get($path);
        $result->assertOK();

        $document = new DOMDocument();
        @$document->loadHTML((string) $result->response()->getBody());
        $boxes = [];

        foreach ((new DOMXPath($document))->query('//main//input[@type="checkbox"][@checked]') as $box) {
            if ($box instanceof DOMElement) {
                $name    = $box->getAttribute('name');
                $boxes[] = $name === 'restricted' ? $name : $name . ' ' . $box->getAttribute('value');
            }
        }

        return $boxes;
    }

    /**
     * Posts the edit form of a forum with its own values, changed by $changes.
     *
     * @param array<string, mixed>  $forum
     * @param array<string, string> $changes
     */
    private function saveForum(array $forum, array $changes): TestResponse
    {
        $fields = ['type', 'title', 'slug', 'description', 'link_url', 'parent_id', 'position', 'is_open'];

        return $this->actingAs($this->manager)->post(
            ADMIN_AREA . "/forums/{$forum['id']}",
            ['fields' => $changes + array_map(strval(...), array_intersect_key($forum, array_flip($fields)))],
        );
    }

    /**
     * Posts the forum form for a new forum and returns its row.
     *
     * @param array<string, string> $fields
     *
     * @return array<string, mixed>
     */
    private function createForum(array $fields): array
    {
        $this->actingAs($this->manager)
            ->post(ADMIN_AREA . '/forums/new', ['fields' => $fields + ['slug' => '', 'description' => '', 'link_url' => '', 'parent_id' => '', 'position' => '0', 'is_open' => '1']])
            ->assertRedirect();

        return $this->db->table('koru_forums')->where('title', $fields['title'])->get()->getRowArray();
    }
}
