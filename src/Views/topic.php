<?php

use Koru\Entities\Forum;
use Koru\Entities\Post;
use Koru\Entities\Topic;
use Koru\PostForm;

/**
 * One page of a topic's posts. Each post's element ID is `p{id}`, the anchor its permalink lands on.
 *
 * @var Forum         $forum
 * @var Topic         $topic
 * @var list<Post>    $posts    each with its `author`
 * @var string        $tagList  the view of the topic's tags
 * @var string        $pager    the pager view, given `$page`, `$pages` and `$pageLink`
 * @var PostForm|null $form     the form to reply with, or null for a reader who may not
 * @var string        $postForm the view of that form
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<nav class="koru-crumbs" aria-label="<?= esc(lang('Koru.breadcrumbs'), 'attr') ?>">
    <a href="<?= esc($forum->link(), 'attr') ?>"><?= esc($forum->title) ?></a>
</nav>
<h1 class="koru-title"><?= esc($topic->title) ?></h1>
<?= $this->setVar('tags', $topic->tags)->include($tagList) ?>

<ol class="koru-posts" role="list">
    <?php foreach ($posts as $post) : ?>
        <li>
            <article class="koru-post" id="p<?= (int) $post->id ?>">
                <header class="koru-post__header">
                    <div class="koru-post__by">
                        <span class="koru-post__author"><?= esc($post->author->name) ?></span>
                        <?php foreach ($post->author->badges as $badge) : ?>
                            <span class="koru-badge"><?= esc($badge) ?></span>
                        <?php endforeach ?>
                    </div>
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

<?= $this->include($pager) ?>
<?php if ($form !== null) : ?>
    <?= $this->include($postForm) ?>
<?php endif ?>
<?php $this->endSection() ?>
