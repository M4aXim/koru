<?php

use Koru\Entities\Forum;

/**
 * The category index: each category with its forums, their counts and their latest post.
 * Forums at the top level, outside any category, come first under one heading.
 *
 * @var list<Forum> $categories
 * @var list<Forum> $loose      forums at the top level, outside any category
 */
$this->extend($shell) ?>

<?php $this->section('koru') ?>
<h1 class="koru-title"><?= esc(lang('Koru.forum')) ?></h1>

<?php
$groups = array_map(static fn ($category) => ['category' => $category, 'forums' => $category->children], $categories);

if ($loose !== []) {
    array_unshift($groups, ['category' => null, 'forums' => $loose]);
}
?>

<?php if ($groups === []) : ?>
    <section class="koru-empty">
        <p><?= esc(lang('Koru.noForumsTitle')) ?></p>
        <p><?= esc(lang('Koru.noForumsHint')) ?></p>
    </section>
<?php endif ?>

<?php foreach ($groups as $group) : ?>
    <?php $category = $group['category'] ?>
    <section class="koru-category"<?= $category === null ? '' : ' id="' . esc($category->anchor(), 'attr') . '"' ?>>
        <h2 class="koru-category__title"><?= esc($category === null ? lang('Koru.forums') : $category->title) ?></h2>
        <?php if ($category?->description) : ?>
            <p class="koru-category__description"><?= esc($category->description) ?></p>
        <?php endif ?>

        <?php if ($group['forums'] === []) : ?>
            <p class="koru-muted"><?= esc(lang('Koru.noForumsInCategory')) ?></p>
        <?php else : ?>
            <ul class="koru-forums" role="list">
                <?php foreach ($group['forums'] as $forum) : ?>
                    <li class="koru-forum<?= $forum->isLink() ? ' koru-forum--link' : '' ?>">
                        <div class="koru-forum__main">
                            <h3 class="koru-forum__title">
                                <?php $link = $forum->link() ?>
                                <?php if ($link === null) : ?>
                                    <?= esc($forum->title) ?>
                                <?php else : ?>
                                    <a href="<?= esc($link, 'attr') ?>"<?= $forum->isLink() ? ' rel="noopener"' : '' ?>><?= esc($forum->title) ?></a>
                                <?php endif ?>
                                <?php if ($forum->isLink()) : ?>
                                    <span class="koru-forum__external"><?= esc(lang('Koru.externalLink')) ?></span>
                                <?php endif ?>
                            </h3>
                            <?php if ($forum->description) : ?>
                                <p class="koru-forum__description"><?= esc($forum->description) ?></p>
                            <?php endif ?>
                            <?php if ($forum->children !== []) : ?>
                                <ul class="koru-subforums" role="list" aria-label="<?= esc(lang('Koru.subforums'), 'attr') ?>">
                                    <?php foreach ($forum->children as $child) : ?>
                                        <li><?php $link = $child->link() ?><?php if ($link === null) : ?><?= esc($child->title) ?><?php else : ?><a href="<?= esc($link, 'attr') ?>"<?= $child->isLink() ? ' rel="noopener"' : '' ?>><?= esc($child->title) ?></a><?php endif ?></li>
                                    <?php endforeach ?>
                                </ul>
                            <?php endif ?>
                        </div>

                        <?php if (! $forum->isLink() && ! $forum->isCategory()) : ?>
                            <p class="koru-forum__stats">
                                <span><?= esc(lang('Koru.topicCount', [$forum->topic_count])) ?></span>
                                <span><?= esc(lang('Koru.postCount', [$forum->post_count])) ?></span>
                            </p>
                            <p class="koru-forum__last">
                                <?php if ($forum->last_posted_at !== null) : ?>
                                    <?= esc(lang('Koru.lastPost')) ?>
                                    <time datetime="<?= esc($forum->last_posted_at->format(DATE_ATOM), 'attr') ?>"><?= esc($forum->last_posted_at->humanize()) ?></time>
                                <?php else : ?>
                                    <?= esc(lang('Koru.noPostsYet')) ?>
                                <?php endif ?>
                            </p>
                        <?php endif ?>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
<?php endforeach ?>
<?php $this->endSection() ?>
