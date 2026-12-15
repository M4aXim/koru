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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class AdminTagTest extends TestCase
{
    use AuthenticationTesting;
    use ForumFixtures;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = fake(UserModel::class);
        $this->manager->addGroup('admin');
        $this->manager->addPermission('koru.tags.list', 'koru.tags.create', 'koru.tags.edit', 'koru.tags.delete');
    }

    public function testTagManagersAddEditAndDeleteTags(): void
    {
        // Left empty, the slug is made from the name.
        $this->save('new', ['name' => 'Crème brûlée_tips & other very long names'])->assertRedirect();
        $this->seeInDatabase('koru_tags', ['slug' => 'creme-brulee-tips-other-very-l', 'color' => null]);
        $id = (int) $this->db->table('koru_tags')->get()->getRow('id');

        // A save that changes only the colour keeps the slug, which is the tag's own and so not taken.
        $this->save((string) $id, ['name' => 'Dessert', 'slug' => 'dessert', 'color' => '#2FA568'])->assertRedirect();
        $this->save((string) $id, ['name' => 'Dessert', 'slug' => 'dessert', 'color' => '#000000'])->assertRedirect();
        $this->seeInDatabase('koru_tags', ['id' => $id, 'name' => 'Dessert', 'slug' => 'dessert', 'color' => '#000000']);

        $topic = $this->makeTopic($this->makeForum());
        $this->makeTag('Kept', [$topic]);
        $this->db->table('koru_topic_tags')->insert(['topic_id' => $topic, 'tag_id' => $id]);
        $delete = [ADMIN_AREA . '/actions/tags/delete-records', ['selects' => [$id], 'confirmed' => '1']];

        $stranger = fake(UserModel::class);
        $stranger->addGroup('admin');
        $this->actingAs($stranger)->get(ADMIN_AREA . '/tags')->assertRedirectTo(site_url(ADMIN_AREA));
        $this->post(...$delete);
        $this->seeInDatabase('koru_tags', ['id' => $id]);

        $this->actingAs($this->manager)->get(ADMIN_AREA . '/tags')->assertSee('Dessert');
        $this->post(...$delete);
        $this->dontSeeInDatabase('koru_tags', ['id' => $id]);
        // It comes off its topics, which keep their other tags.
        $this->seeNumRecords(1, 'koru_topic_tags', []);
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('provideRefusesATagThatBreaksARule')]
    public function testRefusesATagThatBreaksARule(array $fields, string $error): void
    {
        $this->makeTag('Taken');

        $this->save('new', $fields)->assertSee($error);

        $this->seeNumRecords(1, 'koru_tags', []);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function provideRefusesATagThatBreaksARule(): iterable
    {
        $slug = 'A slug is 1 to 30 lowercase letters, digits and hyphens.';

        yield 'a slug with other characters' => [['name' => 'C++', 'slug' => 'C++'], $slug];

        yield 'a slug that is too long' => [['name' => 'Long', 'slug' => str_repeat('a', 31)], $slug];

        yield 'a name no slug can be made from' => [['name' => '🎉'], $slug];

        yield 'a slug that is taken' => [['name' => 'Other', 'slug' => 'taken'], 'Another tag has this slug.'];

        yield 'a colour that is not hex' => [['name' => 'Red', 'color' => 'red;x:y'], 'A colour is a hex code, such as #2fa568.'];
    }

    /**
     * Posts the tag form.
     *
     * @param string                $page   `new`, or the tag's ID
     * @param array<string, string> $fields
     */
    private function save(string $page, array $fields): TestResponse
    {
        return $this->actingAs($this->manager)
            ->post(ADMIN_AREA . "/tags/{$page}", ['fields' => $fields + ['slug' => '', 'color' => '']]);
    }
}
