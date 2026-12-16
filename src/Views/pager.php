<?php

/**
 * Numbered page links: the first, the last and two either side of the current page, so a long topic doesn't print
 * thousands of them. Pages include it as `$this->include($pager)`.
 *
 * @var int|null             $page     the page shown, or null when paging by cursor past the numbered pages
 * @var int                  $pages    the highest page number to link
 * @var Closure(int): string $pageLink the address of a page
 * @var string|null          $older    the "Older topics" address, when the list pages on by cursor
 * @var bool                 $filtered whether the pages are of a filtered list, which crawlers shouldn't follow
 */
$centre = $page ?? $pages;
$shown  = array_unique([1, ...range(max(1, $centre - 2), min($pages, $centre + 2)), $pages]);
sort($shown);
$older ??= null;
$filtered ??= false;
?>
<?php if ($pages > 1 || $older !== null) : ?>
    <nav class="koru-pager" aria-label="<?= esc(lang('Koru.pages'), 'attr') ?>">
        <?php foreach ($shown as $i => $n) : ?>
            <?php if ($i > 0 && $n > $shown[$i - 1] + 1) : ?>
                <span class="koru-pager__gap">…</span>
            <?php endif ?>
            <?php if ($n === $page) : ?>
                <span aria-current="page"><?= $n ?></span>
            <?php else : ?>
                <a href="<?= esc($pageLink($n), 'attr') ?>"<?= $filtered ? ' rel="nofollow"' : '' ?>><?= $n ?></a>
            <?php endif ?>
        <?php endforeach ?>
        <?php if ($older !== null) : ?>
            <a class="koru-pager__older" href="<?= esc($older, 'attr') ?>" rel="nofollow"><?= esc(lang('Koru.olderTopics')) ?></a>
        <?php endif ?>
    </nav>
<?php endif ?>
