<?php

use Koru\Entities\Forum;
use Koru\Entities\Topic;

/**
 * A forum's topics, pinned ones first, then by latest activity.
 *
 * @var Forum       $forum
 * @var list<Topic> $topics
 * @var string      $pager  the pager view, given `$page`, `$pages`, `$pageLink` and `$older`
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<h1 class="koru-title"><?= esc($forum->title) ?></h1>
<?php if ($forum->description) : ?>
    <p class="koru-muted"><?= esc($forum->description) ?></p>
<?php endif ?>
<?php if (service('koruPolicy')->can('forums.start', $forum)) : ?>
    <?php // Disabled until topics can be started (#15).?>
    <p class="koru-actions"><button class="koru-button" type="button" disabled><?= esc(lang('Koru.newTopic')) ?></button></p>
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

<?= $this->include($pager) ?>
<?php $this->endSection() ?>
