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

use Bonfire\View\Theme;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class HomeTest extends TestCase
{
    protected function tearDown(): void
    {
        // Theme caches the theme list statically; clear the test theme for the next test
        self::setPrivateProperty(Theme::class, 'themeInfo', null);

        parent::tearDown();
    }

    public function testGuestSeesTheEmptyForumHomeInTheSiteTheme(): void
    {
        $result = $this->get('forum');

        $result->assertOK();
        $result->assertSee(lang('Koru.emptyTitle'));
        // Rendered inside Bonfire's App theme layout, not on its own
        $result->assertSeeElement('footer');
    }

    public function testThemeCanOverrideAKoruView(): void
    {
        self::setPrivateProperty(Theme::class, 'themeInfo', [
            ['name' => 'KoruTest', 'path' => SUPPORTPATH . 'Themes/KoruTest/', 'hasComponents' => false],
        ]);
        config('Koru')->theme = 'KoruTest';

        $result = $this->get('forum');

        $result->assertOK();
        $result->assertSee("The theme's own forum home.");
        $result->assertDontSee(lang('Koru.emptyTitle'));
    }
}
