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
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\DefaultAttributes\DefaultAttributesExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\StringContainerInterface;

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
            ->addExtension(new DefaultAttributesExtension())
            // Before DefaultAttributesExtension, which then sees these links too.
            ->addEventListener(DocumentParsedEvent::class, self::linkImages(...), 100);

        $this->converter = new MarkdownConverter($environment);
    }

    public function version(): int
    {
        return 1;
    }

    public function render(string $source): Rendered
    {
        // CodeIgniter replaces `{csp-script-nonce}` anywhere on a page by an attribute, whose quotes would end one of ours.
        $html = str_replace('{', '&#123;', trim($this->converter->convert($source)->getContent()));

        // Each `<` the author wrote is an entity here, so this takes out only the renderer's own tags.
        return new Rendered($html, trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }

    /**
     * Makes each image a link. A browser loads an image by itself, with the reader's cookies, so one at `/logout` would
     * sign out everyone who reads the post. Another site can redirect there, so its images are no safer.
     */
    private static function linkImages(DocumentParsedEvent $event): void
    {
        // Each node to look at, with whether it's in a link. Doesn't look inside images, which only give their text: that
        // of one image in another would be read again for each level.
        $nodes = [[$event->getDocument(), false]];

        while ($nodes !== []) {
            [$node, $isInLink] = array_pop($nodes);

            if (! $node instanceof Image) {
                foreach ($node->children() as $child) {
                    $nodes[] = [$child, $isInLink || $node instanceof Link];
                }

                continue;
            }

            $alt  = self::textOf($node);
            $text = $alt === '' ? $node->getUrl() : $alt;

            // A link can't hold another.
            $node->replaceWith($isInLink ? new Text($text) : new Link($node->getUrl(), $text, $node->getTitle()));
        }
    }

    private static function textOf(Image $image): string
    {
        $text = '';

        foreach ($image->iterator() as $node) {
            $text .= match (true) {
                $node instanceof StringContainerInterface => $node->getLiteral(),
                $node instanceof Newline                  => ' ',
                default                                   => '',
            };
        }

        return $text;
    }
}
