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

use Bonfire\Assets\AssetLocator;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class StylesheetTest extends TestCase
{
    private const string PATH = __DIR__ . '/../resources/css/koru.css';

    public function testTheStylesheetAndScriptAreServedFromThePackage(): void
    {
        foreach (['css', 'js'] as $type) {
            $url = (new AssetLocator())->url("koru/{$type}/koru.{$type}", $type);

            // Bonfire sends the file as a download, whose body a test response doesn't hold; an asset it can't find is a 404.
            $this->get(substr($url, strlen(base_url())))->assertStatus(200);
        }
    }

    public function testTheStylesheetLetsTheThemeWinAndStaysInBudget(): void
    {
        $css = (string) file_get_contents(self::PATH);

        $this->assertLessThanOrEqual(20 * 1024, strlen((string) gzencode($css, 9)), 'koru.css is at most 20 KB after gzip');

        preg_match_all('/@layer\s+([^{;]+)[{;]/', $css, $layers);
        $names = array_map(trim(...), explode(',', implode(',', $layers[1])));
        $this->assertNotSame([], array_filter($names));
        $this->assertSame([], array_values(array_filter($names, static fn (string $name): bool => ! str_starts_with($name, 'koru.'))), 'Every layer is a koru.* layer');

        preg_match_all('/(--koru-[\w-]+)\s*:\s*([^;]+);/', $css, $tokens, PREG_SET_ORDER);
        $this->assertNotSame([], $tokens);

        foreach ($tokens as [, $name, $value]) {
            $this->assertMatchesRegularExpression('/^var\(--site-[\w-]+,\s*\S/', $value, "{$name} falls back to a --site-* variable, then a default");
        }
    }
}
