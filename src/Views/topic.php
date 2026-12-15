<?php

use Koru\Entities\Forum;
use Koru\Entities\Post;
use Koru\Entities\Topic;

/**
 * One page of a topic's posts. Each post's element ID is `p{id}`, the anchor its permalink lands on.
 *
 * @var Forum      $forum
 * @var Topic      $topic
 * @var list<Post> $posts
 * @var string     $pager the pager view, given `$page`, `$pages` and `$pageLink`
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<nav class="koru-crumbs" aria-label="<?= esc(lang('Koru.breadcrumbs'), 'attr') ?>">
    <a href="<?= esc($forum->link(), 'attr') ?>"><?= esc($forum->title) ?></a>
</nav>
<h1 class="koru-title"><?= esc($topic->title) ?></h1>
<?php if ($topic->tags !== []) : ?>
    <ul class="koru-tags" role="list" aria-label="<?= esc(lang('Koru.tags'), 'attr') ?>">
        <?php foreach ($topic->tags as $tag) : ?>
            <li><a class="koru-tag" href="<?= esc($tag->link(), 'attr') ?>"<?= $tag->color ? ' style="--koru-tag-color: ' . esc($tag->color, 'attr') . '"' : '' ?>><?= esc($tag->name) ?></a></li>
        <?php endforeach ?>
    </ul>
<?php endif ?>

<ol class="koru-posts" role="list">
    <?php foreach ($posts as $post) : ?>
        <li>
            <article class="koru-post" id="p<?= (int) $post->id ?>">
                <header class="koru-post__header">
                    <span class="koru-post__author"><?= esc($post->author_name) ?></span>
                    <?php if ($post->created_at !== null) : ?>
                        <a class="koru-post__time" href="<?= esc(url_to('koru-post', $post->id), 'attr') ?>" rel="nofollow">
                            <time datetime="<?= esc($post->created_at->format(DATE_ATOM), 'attr') ?>"><?= esc($post->created_at->humanize()) ?></time>
                        </a>
                    <?php endif ?>
                </header>
                <div class="koru-post__body"><?= $post->body_html ?></div>
            </article>
        </li>
    <?php endforeach ?>
</ol>

<?php if (service('koruPolicy')->can('topics.reply', $topic)) : ?>
    <?php // Disabled until replies can be posted (#15).?>
    <p class="koru-actions"><button class="koru-button" type="button" disabled><?= esc(lang('Koru.reply')) ?></button></p>
<?php endif ?>
<?= $this->include($pager) ?>
<?php $this->endSection() ?>
