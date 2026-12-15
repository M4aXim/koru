<?php

use Koru\Entities\Tag;

/**
 * A topic's tags, each a link to its page. Views include it as
 * `$this->setVar('tags', $topic->tags)->include($tagList)`.
 *
 * @var list<Tag> $tags
 */
?>
<?php if ($tags !== []) : ?>
    <ul class="koru-tags" role="list" aria-label="<?= esc(lang('Koru.tags'), 'attr') ?>">
        <?php foreach ($tags as $tag) : ?>
            <li><a class="koru-tag" href="<?= esc($tag->link(), 'attr') ?>"<?= $tag->color ? ' style="--koru-tag-color: ' . esc($tag->color, 'attr') . '"' : '' ?>><?= esc($tag->name) ?></a></li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
