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

use Koru\Entities\Forum;
use Koru\Entities\Topic;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TestCase;

/**
 * Where forums and topics go, asked of the entities themselves.
 *
 * @internal
 */
final class AddressesTest extends TestCase
{
    /**
     * @param array<string, mixed> $row
     */
    #[DataProvider('provideForumAnswersWhereItGoes')]
    public function testForumAnswersWhereItGoes(array $row, int $page, ?string $expected): void
    {
        $this->assertSame($expected, (new Forum($row))->link($page));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, string|null}>
     */
    public static function provideForumAnswersWhereItGoes(): iterable
    {
        yield 'forum page 1' => [['id' => 12, 'type' => 'forum', 'slug' => 'plugins'], 1, 'http://example.com/index.php/forum/f/12-plugins'];

        yield 'forum page 3' => [['id' => 12, 'type' => 'forum', 'slug' => 'plugins'], 3, 'http://example.com/index.php/forum/f/12-plugins?page=3'];

        yield 'link forum' => [['id' => 13, 'type' => 'link', 'slug' => 'docs', 'link_url' => 'https://example.org/docs'], 1, 'https://example.org/docs'];

        yield 'category has no page' => [['id' => 14, 'type' => 'category', 'slug' => 'garret'], 1, null];
    }

    public function testForumPagesOnPastATopicByCursor(): void
    {
        $forum = new Forum(['id' => 12, 'type' => 'forum', 'slug' => 'plugins']);

        $this->assertSame('http://example.com/index.php/forum/f/12-plugins?before=40', $forum->linkBefore(new Topic(['id' => 40])));
    }

    public function testCategoryHasAnAnchorOnTheIndex(): void
    {
        $this->assertSame('koru-category-14', (new Forum(['id' => 14, 'type' => 'category', 'slug' => 'garret']))->anchor());
    }
}
