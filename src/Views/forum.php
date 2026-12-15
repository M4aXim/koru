<?php

use Koru\Entities\Forum;
use Koru\Entities\Topic;

/**
 * A forum's topics, pinned ones first, then by latest activity.
 *
 * @var Forum       $forum
 * @var list<Topic> $topics
 * @var int|null    $page   the numbered page shown, or null when paging by cursor
 * @var int         $pages  how many numbered page links to show
 * @var Topic|null  $older  the last topic shown, when an "Older topics" link should page on from it
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<h1 class="koru-title"><?= esc($forum->title) ?></h1>
<?php if ($forum->description) : ?>
    <p class="koru-muted"><?= esc($forum->description) ?></p>
<?php endif ?>

<?php if ($topics === []) : ?>
    <section class="koru-empty">
        <p><?= esc(lang('Koru.noTopicsTitle')) ?></p>
    </section>
<?php else : ?>
    <ul class="koru-topics" role="list">
        <?php foreach ($topics as $topic) : ?>
            <li class="koru-topic<?= $topic->is_pinned ? ' koru-topic--pinned' : '' ?>">
                <div class="koru-topic__main">
                    <?php if ($topic->is_pinned) : ?>
                        <span class="koru-topic__badge"><?= esc(lang('Koru.pinned')) ?></span>
                    <?php endif ?>
                    <a class="koru-topic__title" href="<?= esc($topic->link(), 'attr') ?>"><?= esc($topic->title) ?></a>
                    <span class="koru-topic__author"><?= esc($topic->author_name) ?></span>
                </div>
                <p class="koru-topic__stats">
                    <span><?= esc(lang('Koru.replyCount', [$topic->reply_count])) ?></span>
                    <time datetime="<?= esc($topic->last_posted_at->format(DATE_ATOM), 'attr') ?>"><?= esc($topic->last_posted_at->humanize()) ?></time>
                </p>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>

<?php if ($pages > 1 || $older !== null) : ?>
    <?php $base = url_to('koru-forum', $forum->id . '-' . $forum->slug) ?>
    <nav class="koru-pager" aria-label="<?= esc(lang('Koru.pages'), 'attr') ?>">
        <?php for ($n = 1; $n <= $pages; $n++) : ?>
            <?php if ($n === $page) : ?>
                <span aria-current="page"><?= $n ?></span>
            <?php else : ?>
                <a href="<?= esc($n === 1 ? $base : $base . '?page=' . $n, 'attr') ?>"><?= $n ?></a>
            <?php endif ?>
        <?php endfor ?>
        <?php if ($older !== null) : ?>
            <a class="koru-pager__older" href="<?= esc($base . '?before=' . $older->id, 'attr') ?>" rel="nofollow"><?= esc(lang('Koru.olderTopics')) ?></a>
        <?php endif ?>
    </nav>
<?php endif ?>
<?php $this->endSection() ?>
