<?php

use Koru\Entities\Topic;

/**
 * The discussion feed: compact rows of the latest topics from every forum the reader can see.
 *
 * Each tab is a link to its own address. With htmx, it swaps in the `#koru-feed` of that page instead.
 *
 * @var list<Topic>                                             $topics each with its `forum`
 * @var string                                                  $tab    the tab shown: '' (Recent), `unanswered` or `mine`
 * @var list<array{label: string, link: string, current: bool}> $tabs
 * @var int|null                                                $page   1, or null on a page after the `?before=` cursor
 * @var string                                                  $pager  the pager view, given `$page`, `$pages`, `$pageLink` and `$older`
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
        <a href="<?= $href ?>" hx-get="<?= $href ?>" hx-target="#koru-feed" hx-select="#koru-feed" hx-swap="outerHTML" hx-push-url="true" hx-status:4xx="swap:none" hx-status:5xx="swap:none"<?= $item['current'] ? ' aria-current="page"' : '' ?>><?= esc($item['label']) ?></a>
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
    <ul class="koru-topics" role="list">
        <?php foreach ($topics as $topic) : ?>
            <li class="koru-topic">
                <div class="koru-topic__main">
                    <a class="koru-topic__title" href="<?= esc($topic->link(), 'attr') ?>"><?= esc($topic->title) ?></a>
                    <span class="koru-topic__author">
                        <a href="<?= esc($topic->forum->link(), 'attr') ?>"><?= esc($topic->forum->title) ?></a>
                        · <?= esc($topic->author_name) ?>
                    </span>
                </div>
                <p class="koru-topic__stats">
                    <span><?= esc(lang('Koru.replyCount', [$topic->reply_count])) ?></span>
                    <time datetime="<?= esc($topic->last_posted_at->format(DATE_ATOM), 'attr') ?>"><?= esc($topic->last_posted_at->humanize()) ?></time>
                </p>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>

<?= $this->include($pager) ?>
</div>
<?php $this->endSection() ?>
