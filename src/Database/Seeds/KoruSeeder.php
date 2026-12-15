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

namespace Koru\Database\Seeds;

use CodeIgniter\Database\Seeder;
use Faker\Factory;
use Faker\Generator;
use Koru\Database\Recounter;
use RuntimeException;

/**
 * Fake members, forums, topics and about `$posts` posts, for checking how pages perform with real volumes:
 * `php spark db:seed "Koru\Database\Seeds\KoruSeeder"`. It adds to what is there, then rebuilds the counters.
 */
class KoruSeeder extends Seeder
{
    public int $posts   = 50000;
    public int $members = 50;
    public int $forums  = 6;

    /**
     * The most posts one topic gets. Topics get between 1 and this many.
     */
    public int $maxPostsPerTopic = 40;

    private Generator $faker;

    public function run(): void
    {
        if (! class_exists(Factory::class)) {
            throw new RuntimeException((string) lang('Koru.seederNeedsFaker'));
        }

        $this->faker = Factory::create();
        helper('url');

        $this->db->transStart();

        $members = $this->seedMembers();
        $forums  = $this->seedForums();

        for ($remaining = $this->posts; $remaining > 0; $remaining -= $count) {
            $count = min($remaining, $this->faker->numberBetween(1, $this->maxPostsPerTopic));
            $this->seedTopic($this->faker->randomElement($forums), $members, $count);
        }

        (new Recounter($this->db))->run();

        $this->db->transComplete();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function seedMembers(): array
    {
        $members = [];

        for ($n = 0; $n < $this->members; $n++) {
            // A random suffix keeps names unique when the seeder runs again.
            $name = substr($this->faker->userName(), 0, 20) . '_' . bin2hex(random_bytes(3));
            $this->db->table('users')->insert(['username' => $name, 'active' => 1, 'created_at' => date('Y-m-d H:i:s')]);
            $members[] = ['id' => (int) $this->db->insertID(), 'name' => $name];
        }

        return $members;
    }

    /**
     * One category holding `$forums` forums.
     *
     * @return list<int>
     */
    private function seedForums(): array
    {
        $model    = model('ForumModel');
        $category = $model->insert(['type' => 'category', 'title' => 'Seeded', 'slug' => 'seeded']);
        $forums   = [];

        for ($n = 1; $n <= $this->forums; $n++) {
            $title    = ucfirst($this->faker->unique()->word()) . " {$n}";
            $forums[] = (int) $model->insert(['type' => 'forum', 'title' => $title, 'slug' => url_title($title, '-', true), 'parent_id' => $category, 'position' => $n]);
        }

        return $forums;
    }

    /**
     * A topic with `$count` posts, numbered from 1, each a little later than the one before.
     *
     * @param list<array{id: int, name: string}> $members
     */
    private function seedTopic(int $forumId, array $members, int $count): void
    {
        $author = $this->faker->randomElement($members);
        $title  = rtrim($this->faker->sentence(6), '.');
        // Far enough back that the last post, up to two days after the one before, is still in the past.
        $time = time() - $count * 2 * 86400 - $this->faker->numberBetween(0, 365 * 86400);

        $this->db->table('koru_topics')->insert([
            'forum_id'       => $forumId,
            'user_id'        => $author['id'],
            'author_name'    => $author['name'],
            'title'          => $title,
            'slug'           => url_title($title, '-', true),
            'is_pinned'      => (int) $this->faker->boolean(2),
            'last_posted_at' => date('Y-m-d H:i:s', $time),
            'created_at'     => date('Y-m-d H:i:s', $time),
        ]);
        $topicId = (int) $this->db->insertID();

        $posts = [];

        for ($position = 1; $position <= $count; $position++) {
            $posts[] = ['topic_id' => $topicId, 'forum_id' => $forumId] + $this->fakePost($position, $author, $time);
            $author  = $this->faker->randomElement($members);
            $time += $this->faker->numberBetween(60, 2 * 86400);
        }

        $this->db->table('koru_posts')->insertBatch($posts);
    }

    /**
     * @param array{id: int, name: string} $author
     *
     * @return array<string, int|string>
     */
    private function fakePost(int $position, array $author, int $time): array
    {
        $paragraphs = (array) $this->faker->paragraphs($this->faker->numberBetween(1, 4));
        $text       = implode("\n\n", $paragraphs);

        return [
            'user_id'     => $author['id'],
            'author_name' => $author['name'],
            'position'    => $position,
            'body_source' => $text,
            'body_html'   => implode('', array_map(static fn (string $p): string => '<p>' . esc($p) . '</p>', $paragraphs)),
            'body_text'   => $text,
            'ip_address'  => $this->faker->ipv4(),
            'created_at'  => date('Y-m-d H:i:s', $time),
        ];
    }
}
