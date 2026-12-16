<?php

use Koru\Entities\Forum;
use Koru\Entities\Topic;

/**
 * A forum's topics, pinned ones first, then by latest activity.
 *
 * @var Forum       $forum
 * @var list<Topic> $topics
 * @var string      $topicList the view of the topics' rows
 * @var string      $pager     the pager view, given `$page`, `$pages`, `$pageLink` and `$older`
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<h1 class="koru-title"><?= esc($forum->title) ?></h1>
<?php if ($forum->description) : ?>
    <p class="koru-muted"><?= esc($forum->description) ?></p>
<?php endif ?>
<?php if (service('koruPolicy')->can('forums.start', $forum)) : ?>
    <p class="koru-actions"><a class="koru-button" href="<?= esc($forum->newTopicLink(), 'attr') ?>"><?= esc(lang('Koru.newTopic')) ?></a></p>
<?php endif ?>

<?php if ($topics === []) : ?>
    <section class="koru-empty">
        <p><?= esc(lang('Koru.noTopicsTitle')) ?></p>
    </section>
<?php else : ?>
    <?= $this->include($topicList) ?>
<?php endif ?>

<?= $this->include($pager) ?>
<?php $this->endSection() ?>
