<?php

use Koru\Entities\Topic;

/**
 * The rows of a topic list. Pages include it as `$this->include($topicList)`.
 *
 * In a list across forums each topic has its `forum`, which its row links to. A forum's own list has none, and marks
 * the pinned topics it puts first.
 *
 * @var list<Topic> $topics
 * @var string      $tagList the view of a topic's tags
 */
?>
<ul class="koru-topics" role="list">
    <?php foreach ($topics as $topic) : ?>
        <?php $pinned = $topic->is_pinned && $topic->forum === null ?>
        <li class="koru-topic<?= $pinned ? ' koru-topic--pinned' : '' ?>">
            <div class="koru-topic__main">
                <?php if ($pinned) : ?>
                    <span class="koru-topic__badge"><?= esc(lang('Koru.pinned')) ?></span>
                <?php endif ?>
                <a class="koru-topic__title" href="<?= esc($topic->link(), 'attr') ?>"><?= esc($topic->title) ?></a>
                <span class="koru-topic__author">
                    <?php if ($topic->forum !== null) : ?>
                        <a href="<?= esc($topic->forum->link(), 'attr') ?>"><?= esc($topic->forum->title) ?></a> ·
                    <?php endif ?>
                    <?= esc($topic->author->name) ?>
                </span>
                <?= $this->setVar('tags', $topic->tags)->include($tagList) ?>
            </div>
            <p class="koru-topic__stats">
                <span><?= esc(lang('Koru.replyCount', [$topic->reply_count])) ?></span>
                <time datetime="<?= esc($topic->last_posted_at->format(DATE_ATOM), 'attr') ?>"><?= esc($topic->last_posted_at->humanize()) ?></time>
            </p>
        </li>
    <?php endforeach ?>
</ul>
