<?php

use Koru\Entities\Forum;

/**
 * The forum's shell inside the site theme: a header, the navigation rail, the page and the side rail.
 * Pages extend it and fill its `koru` section. On narrow screens the navigation opens as a drawer
 * and the side rail moves below the page.
 *
 * @var list<Forum> $forums
 */
$this->extend($layout) ?>

<?php $this->section($section) ?>
<?= asset_link('koru/css/koru.css', 'css') ?>
<div class="koru">
    <header class="koru-header">
        <a class="koru-header__title" href="<?= esc(url_to('koru-home'), 'attr') ?>"><?= esc(lang('Koru.forum')) ?></a>
        <button class="koru-header__menu" type="button" popovertarget="koru-nav"><?= esc(lang('Koru.menu')) ?></button>
    </header>

    <div class="koru-shell">
        <nav class="koru-rail koru-rail--nav" id="koru-nav" popover aria-label="<?= esc(lang('Koru.forum'), 'attr') ?>">
            <ul class="koru-nav" role="list">
                <li><a href="<?= esc(url_to('koru-home'), 'attr') ?>"><?= esc(lang('Koru.home')) ?></a></li>
            </ul>
            <?php $categories = array_filter($forums ?? [], static fn ($forum) => $forum->type === 'category') ?>
            <?php if ($categories !== []) : ?>
                <h2 class="koru-rail__heading"><?= esc(lang('Koru.categories')) ?></h2>
                <ul class="koru-nav" role="list">
                    <?php foreach ($categories as $category) : ?>
                        <li><a href="<?= esc(url_to('koru-home'), 'attr') ?>#koru-category-<?= (int) $category->id ?>"><?= esc($category->title) ?></a></li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>
        </nav>

        <div class="koru-main">
            <?= $this->renderSection('koru') ?>
        </div>

        <aside class="koru-rail koru-rail--side" aria-label="<?= esc(lang('Koru.about'), 'attr') ?>">
            <section class="koru-card">
                <h2 class="koru-card__title"><?= esc(lang('Koru.welcomeTitle')) ?></h2>
                <p><?= esc(lang('Koru.welcomeText')) ?></p>
            </section>
        </aside>
    </div>
</div>
<?php $this->endSection() ?>
