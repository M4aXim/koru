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
 * @var int        $page
 * @var int        $pages
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<nav class="koru-crumbs" aria-label="<?= esc(lang('Koru.breadcrumbs'), 'attr') ?>">
    <a href="<?= esc(url_to('koru-forum', $forum->id . '-' . $forum->slug), 'attr') ?>"><?= esc($forum->title) ?></a>
</nav>
<h1 class="koru-title"><?= esc($topic->title) ?></h1>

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

<?php if ($pages > 1) : ?>
    <nav class="koru-pager" aria-label="<?= esc(lang('Koru.pages'), 'attr') ?>">
        <?php for ($n = 1; $n <= $pages; $n++) : ?>
            <?php if ($n === $page) : ?>
                <span aria-current="page"><?= $n ?></span>
            <?php else : ?>
                <a href="<?= esc($topic->link($n), 'attr') ?>"><?= $n ?></a>
            <?php endif ?>
        <?php endfor ?>
    </nav>
<?php endif ?>
<?php $this->endSection() ?>
