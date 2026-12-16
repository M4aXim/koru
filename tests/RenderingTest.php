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

use Dom\Element;
use Dom\HTMLDocument;
use Koru\Rendering\MarkdownRenderer;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class RenderingTest extends TestCase
{
    /**
     * What Markdown can make. Anything else came from HTML that the author wrote.
     */
    private const array ELEMENTS = [
        'p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'ul', 'ol', 'li', 'pre', 'code', 'em', 'strong', 'a',
        'table', 'thead', 'tbody', 'tr', 'th', 'td', 'input',
    ];

    private const array ATTRIBUTES = ['href', 'title', 'rel', 'class', 'align', 'start', 'type', 'checked', 'disabled'];
    private const array PIECES     = [
        '<script>alert(1)</script>', '<script src=//evil.test>', '</code></pre><script>', '<img src=x onerror=alert(1)>', '<svg/onload=alert(1)>',
        '<a href="javascript:alert(1)">', '<iframe srcdoc="<script>">', '<!--', '-->', '<![CDATA[', '<?php', '<style>', '</p>',
        '[x](javascript:alert(1))', '[x](JaVaScRiPt:alert(1))', '[x](<java&#10;script:alert(1)>)', '[x](&#106;avascript:alert(1))', '[x](vbscript:x)',
        '[x](data:text/html,<script>)', '![x](javascript:alert(1))', '<javascript:alert(1)>', '[x][r]', "\n\n[r]: javascript:alert(1) \"onclick=\"\n\n",
        '[x](http://a.test "\" onmouseover=\"alert(1)")', '![" onerror="alert(1)](http://a.test)', '[x](http://a.test/"onclick="alert(1))', 'http://a.test/"onclick=alert(1)',
        '![x](/logout)', '![](/logout)', '![', '](/y)', '[**![x](http://a.test)**](http://b.test)', '[x](/y "{csp-script-nonce} hx-get=/logout ")', '![{csp-style-nonce}](/y)', "\n```{csp-script-nonce}\n",
        "\n```\"onclick=\"alert(1)\n", "\n```js\n", "\n~~~\n", '`', '``', '*', '**', '_', '\\', '[', ']', '(', ')', '!', '<', '>', '"', "'", '&', '&lt;', '&#60;', '&quot;',
        "\n", "\n\n", "\n> ", "\n- ", "\n- [x] ", "\n1. ", "\n# ", "\n|a|b|\n|-|-|\n|", '|', '    ', "\t", ' ', 'word', 'www.a.test', "\0", "\u{202E}", 'é',
    ];

    public function testNothingAnAuthorWritesBecomesLiveHtml(): void
    {
        $random   = new Randomizer(new Mt19937(15));
        $renderer = new MarkdownRenderer();

        for ($run = 0; $run < 400; $run++) {
            $source = '';

            for ($left = $random->getInt(1, 14); $left > 0; $left--) {
                $source .= self::PIECES[$random->getInt(0, count(self::PIECES) - 1)];
            }

            // As a browser reads it, since that's who must not find anything to run.
            // CodeIgniter fills in its CSP placeholders anywhere on the page, quotes and all.
            $html = str_replace(['{csp-script-nonce}', '{csp-style-nonce}'], 'nonce="abc"', $renderer->render($source)->html);
            $page = HTMLDocument::createFromString("<!doctype html><body>{$html}</body>", LIBXML_NOERROR);

            foreach ($page->body->querySelectorAll('*') as $element) {
                $this->assertHarmless($element, "{$source}\n=> {$html}");
            }
        }
    }

    public function testAnImageIsALinkToItUnlessItsInALink(): void
    {
        $rendered = (new MarkdownRenderer())->render("![my\n*cat*](/cat.png \"Tom\") ![](/a.png) [**![b ![c](/c.png)](/b.png)**](/page)");

        $this->assertSame(
            '<p><a rel="nofollow ugc" href="/cat.png" title="Tom">my cat</a> <a rel="nofollow ugc" href="/a.png">/a.png</a> '
            . '<a rel="nofollow ugc" href="/page"><strong>b c</strong></a></p>',
            $rendered->html,
        );
        $this->assertSame('my cat /a.png b c', $rendered->text);
    }

    private function assertHarmless(Element $element, string $message): void
    {
        $this->assertContains($element->localName, self::ELEMENTS, $message);

        foreach ($element->attributes as $attribute) {
            $this->assertContains($attribute->name, self::ATTRIBUTES, $message);

            if ($attribute->name === 'href') {
                // Browsers leave out control characters and spaces when they look for the scheme.
                $address = (string) preg_replace('/[\x00-\x20]+/', '', $attribute->value);
                $this->assertDoesNotMatchRegularExpression('/\A(?:javascript|vbscript|file|data):/i', $address, $message);
            }
        }
    }
}
