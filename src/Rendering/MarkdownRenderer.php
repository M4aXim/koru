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

namespace Koru\Rendering;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\DefaultAttributes\DefaultAttributesExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use League\CommonMark\MarkdownConverter;

/**
 * CommonMark with tables, task lists and bare addresses as links. HTML in the source shows as text.
 */
class MarkdownRenderer implements Renderer
{
    private readonly MarkdownConverter $converter;

    public function __construct()
    {
        $environment = new Environment([
            'html_input'         => 'escape',
            'allow_unsafe_links' => false,
            // Deeper nesting, and more `*` on a line, only serve to keep the server busy.
            'max_nesting_level'       => 100,
            'max_delimiters_per_line' => 1000,
            // Links earn a spammer nothing with search engines.
            'default_attributes' => ['attributes' => [Link::class => ['rel' => 'nofollow ugc']]],
        ]);

        $environment
            ->addExtension(new CommonMarkCoreExtension())
            ->addExtension(new TableExtension())
            ->addExtension(new TaskListExtension())
            ->addExtension(new AutolinkExtension())
            ->addExtension(new DefaultAttributesExtension());

        $this->converter = new MarkdownConverter($environment);
    }

    public function version(): int
    {
        return 1;
    }

    public function render(string $source): Rendered
    {
        $html = trim($this->converter->convert($source)->getContent());

        // Each `<` the author wrote is an entity here, so this takes out only the renderer's own tags.
        return new Rendered($html, trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }
}
