<?php

use Koru\Entities\Forum;
use Koru\PostForm;

/**
 * The page to start a topic in a forum on.
 *
 * @var Forum    $forum
 * @var PostForm $form
 * @var string   $postForm the view of the form
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<nav class="koru-crumbs" aria-label="<?= esc(lang('Koru.breadcrumbs'), 'attr') ?>">
    <a href="<?= esc($forum->link(), 'attr') ?>"><?= esc($forum->title) ?></a>
</nav>
<h1 class="koru-title"><?= esc(lang('Koru.newTopic')) ?></h1>
<?= $this->include($postForm) ?>
<?php $this->endSection() ?>
