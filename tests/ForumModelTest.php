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

use Koru\Models\ForumModel;
use LogicException;
use Tests\Support\TestCase;
use Throwable;

/**
 * @internal
 */
final class ForumModelTest extends TestCase
{
    public function testRefusesANestingLoopFromAnySave(): void
    {
        $forums  = model(ForumModel::class);
        $garret  = $forums->insert(['type' => 'category', 'title' => 'Garret', 'slug' => 'garret']);
        $plugins = $forums->insert(['type' => 'forum', 'title' => 'Plugins', 'slug' => 'plugins', 'parent_id' => $garret]);

        $refusal = null;

        try {
            $forums->update($garret, ['parent_id' => $plugins]);
        } catch (Throwable $e) {
            $refusal = $e;
        }

        $this->assertInstanceOf(LogicException::class, $refusal, 'A forum was saved under one of its own children.');
        $this->seeInDatabase('koru_forums', ['id' => $garret, 'parent_id' => null, 'path' => "/{$garret}/"]);
    }

    public function testTheTreeLeavesOutForumsUnderADeletedOne(): void
    {
        $forums  = model(ForumModel::class);
        $archive = $forums->insert(['type' => 'category', 'title' => 'Archive', 'slug' => 'archive']);
        $forums->insert(['type' => 'forum', 'title' => 'Old stuff', 'slug' => 'old-stuff', 'parent_id' => $archive]);
        $forums->delete($archive);

        $this->assertSame([], $forums->tree());
    }
}
