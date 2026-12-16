<?php

use Koru\Entities\Topic;
use Koru\PostForm;

/**
 * A reply that wasn't posted, for a browser without JavaScript. htmx takes only the form from it.
 *
 * @var Topic    $topic
 * @var PostForm $form
 * @var string   $postForm the view of the form
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<nav class="koru-crumbs" aria-label="<?= esc(lang('Koru.breadcrumbs'), 'attr') ?>">
    <a href="<?= esc($topic->link(), 'attr') ?>"><?= esc($topic->title) ?></a>
</nav>
<h1 class="koru-title"><?= esc(lang('Koru.yourReply')) ?></h1>
<?= $this->include($postForm) ?>
<?php $this->endSection() ?>
