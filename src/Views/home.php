<?php

use Koru\Entities\Topic;

/**
 * The discussion feed: compact rows of the latest topics from every forum the reader can see.
 *
 * Each tab is a link to its own address. With htmx, it swaps in the `#koru-feed` of that page instead.
 *
 * @var list<Topic>                                                             $topics    each with its `forum`
 * @var string                                                                  $tab       the tab shown: '' (Recent), `unanswered` or `mine`
 * @var list<array{label: string, link: string, current: bool, filtered: bool}> $tabs      crawlers shouldn't follow the links to filtered ones
 * @var int|null                                                                $page      1, or null on a page after the `?before=` cursor
 * @var string                                                                  $topicList the view of the topics' rows
 * @var string                                                                  $pager     the pager view, given `$page`, `$pages`, `$pageLink`, `$older` and `$filtered`
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<script src="https://unpkg.com/htmx.org@4.0.2/dist/htmx.min.js" integrity="sha384-6NzMyCdh08UZ4b4M17SJJKQLdDijx4z2IqqKLKD0Q/PzCFQLpFuk3konY0WgqbTy" crossorigin="anonymous" defer></script>
<h1 class="koru-title"><?= esc(lang('Koru.forum')) ?></h1>

<div id="koru-feed">
<nav class="koru-tabs" aria-label="<?= esc(lang('Koru.topicLists'), 'attr') ?>">
    <?php foreach ($tabs as $item) : ?>
        <?php $href = esc($item['link'], 'attr') ?>
        <?php // htmx 4 swaps error pages too; one has no #koru-feed, so it would empty the feed.?>
        <a href="<?= $href ?>" hx-get="<?= $href ?>" hx-target="#koru-feed" hx-select="#koru-feed" hx-swap="outerHTML" hx-push-url="true" hx-status:4xx="swap:none" hx-status:5xx="swap:none"<?= $item['current'] ? ' aria-current="page"' : '' ?><?= $item['filtered'] ? ' rel="nofollow"' : '' ?>><?= esc($item['label']) ?></a>
    <?php endforeach ?>
</nav>

<?php if ($topics === []) : ?>
    <section class="koru-empty">
        <?php if ($page === null) : ?>
            <p><?= esc(lang('Koru.noOlderTopics')) ?></p>
        <?php elseif ($tab === 'unanswered') : ?>
            <p><?= esc(lang('Koru.noUnanswered')) ?></p>
        <?php elseif ($tab === 'mine') : ?>
            <p><?= esc(lang('Koru.noMine')) ?></p>
        <?php else : ?>
            <p><?= esc(lang('Koru.emptyTitle')) ?></p>
            <p><?= esc(lang('Koru.emptyHint')) ?></p>
        <?php endif ?>
    </section>
<?php else : ?>
    <?= $this->include($topicList) ?>
<?php endif ?>

<?= $this->include($pager) ?>
</div>
<?php $this->endSection() ?>
