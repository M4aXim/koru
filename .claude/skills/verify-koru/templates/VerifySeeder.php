<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use Koru\Database\Recounter;

/**
 * Verification scaffolding: a small, fixed forum whose names the verify-koru
 * feature map relies on. Dates are relative to now and always in the past.
 *
 *  Feedback (top-level forum)          1 topic
 *  Community (category)
 *    Announcements (forum)             "Welcome to Koru" (pinned, 25 posts), "Release notes" (1 post)
 *    Help (forum)                      30 topics, "Help topic 01" … "Help topic 30", 1 post each
 *    Project site (link forum)         https://example.com/
 *  Off topic (category)
 *    Lounge (forum)                    no topics
 */
class VerifySeeder extends Seeder
{
    private int $now;

    public function run(): void
    {
        helper('url');
        $this->now = time();
        $forums    = model('ForumModel');

        $feedback  = $forums->insert(['type' => 'forum', 'title' => 'Feedback', 'slug' => 'feedback', 'position' => 1, 'description' => 'Tell us what to improve.']);
        $community = $forums->insert(['type' => 'category', 'title' => 'Community', 'slug' => 'community', 'position' => 2, 'description' => 'Talk with other members.']);
        $news      = $forums->insert(['type' => 'forum', 'title' => 'Announcements', 'slug' => 'announcements', 'parent_id' => $community, 'position' => 1, 'description' => 'News from the team.']);
        $help      = $forums->insert(['type' => 'forum', 'title' => 'Help', 'slug' => 'help', 'parent_id' => $community, 'position' => 2]);
        $forums->insert(['type' => 'link', 'title' => 'Project site', 'slug' => 'project-site', 'parent_id' => $community, 'position' => 3, 'link_url' => 'https://example.com/']);
        $offTopic = $forums->insert(['type' => 'category', 'title' => 'Off topic', 'slug' => 'off-topic', 'position' => 3]);
        $forums->insert(['type' => 'forum', 'title' => 'Lounge', 'slug' => 'lounge', 'parent_id' => $offTopic, 'position' => 1]);

        $this->topic((int) $feedback, 'Dark mode please', 1, 3 * 86400);
        $welcome = $this->topic((int) $news, 'Welcome to Koru', 25, 40 * 86400);
        $this->db->table('koru_topics')->where('id', $welcome)->update(['is_pinned' => 1]);
        $this->topic((int) $news, 'Release notes', 1, 2 * 86400);

        for ($n = 1; $n <= 30; $n++) {
            // Topic 30 is the newest, so it leads the list and topic 01 lands on page 2.
            $this->topic((int) $help, sprintf('Help topic %02d', $n), 1, (31 - $n) * 3600 + 86400);
        }

        (new Recounter($this->db))->run();
    }

    /**
     * A topic with `$count` posts, the first `$age` seconds ago and each next one ten minutes later.
     */
    private function topic(int $forumId, string $title, int $count, int $age): int
    {
        $start = $this->now - $age;

        $this->db->table('koru_topics')->insert([
            'forum_id'       => $forumId,
            'author_name'    => 'Ada',
            'title'          => $title,
            'slug'           => url_title($title, '-', true),
            'last_posted_at' => date('Y-m-d H:i:s', $start),
            'created_at'     => date('Y-m-d H:i:s', $start),
        ]);
        $topicId = (int) $this->db->insertID();

        for ($position = 1; $position <= $count; $position++) {
            $body = "{$title}, post {$position}.";
            $this->db->table('koru_posts')->insert([
                'topic_id'    => $topicId,
                'forum_id'    => $forumId,
                'author_name' => $position % 2 === 1 ? 'Ada' : 'Grace',
                'position'    => $position,
                'body_source' => $body,
                'body_html'   => '<p>' . esc($body) . '</p>',
                'body_text'   => $body,
                'ip_address'  => '127.0.0.1',
                'created_at'  => date('Y-m-d H:i:s', $start + ($position - 1) * 600),
            ]);
        }

        return $topicId;
    }
}
