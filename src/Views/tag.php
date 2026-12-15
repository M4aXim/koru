<?php

use Koru\Entities\Tag;
use Koru\Entities\Topic;

/**
 * A tag's topics, from every forum the reader can see, by latest activity.
 *
 * @var Tag         $tag
 * @var list<Topic> $topics    each with its `forum`
 * @var int|null    $page      1, or null on a page after the `?before=` cursor
 * @var string      $topicList the view of the topics' rows
 * @var string      $pager     the pager view, given `$page`, `$pages`, `$pageLink` and `$older`
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<h1 class="koru-title"><?= esc($tag->name) ?></h1>

<?php if ($topics === []) : ?>
    <section class="koru-empty">
        <p><?= esc(lang($page === null ? 'Koru.noOlderTopics' : 'Koru.noTopicsWithTag')) ?></p>
    </section>
<?php else : ?>
    <?= $this->include($topicList) ?>
<?php endif ?>

<?= $this->include($pager) ?>
<?php $this->endSection() ?>
