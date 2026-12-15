<?php

use Koru\Entities\Topic;

/**
 * The discussion feed: compact rows of the latest topics from every forum the reader can see.
 *
 * @var list<Topic> $topics each with its `forum`
 * @var string      $pager  the pager view, given `$page`, `$pages`, `$pageLink` and `$older`
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<h1 class="koru-title"><?= esc(lang('Koru.forum')) ?></h1>

<?php if ($topics === []) : ?>
    <section class="koru-empty">
        <p><?= esc(lang('Koru.emptyTitle')) ?></p>
        <p><?= esc(lang('Koru.emptyHint')) ?></p>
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
<?php $this->endSection() ?>
