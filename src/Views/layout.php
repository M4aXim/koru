<?php

use Koru\Entities\Forum;

/**
 * The forum's shell inside the site theme: a header, the navigation rail, the page and the side rail.
 * Pages extend it and fill its `koru` section. On narrow screens the navigation opens as a drawer
 * and the side rail moves below the page.
 *
 * @var list<Forum> $categories
 */
$this->extend($layout) ?>

<?php $this->section($section) ?>
<?php $home = esc(url_to('koru-home'), 'attr') ?>
<?= asset_link('koru/css/koru.css', 'css') ?>
<script src="https://unpkg.com/htmx.org@4.0.2/dist/htmx.min.js" integrity="sha384-6NzMyCdh08UZ4b4M17SJJKQLdDijx4z2IqqKLKD0Q/PzCFQLpFuk3konY0WgqbTy" crossorigin="anonymous" defer></script>
<?= asset_link('koru/js/koru.js', 'js', ['defer' => 'defer']) ?>
<div class="koru"<?= auth()->loggedIn() ? '' : ' data-guest' ?>>
    <header class="koru-header">
        <a class="koru-header__title" href="<?= $home ?>"><?= esc(lang('Koru.forum')) ?></a>
        <button class="koru-header__menu" type="button" popovertarget="koru-nav"><?= esc(lang('Koru.menu')) ?></button>
    </header>

    <div class="koru-shell">
        <nav class="koru-rail koru-rail--nav" id="koru-nav" popover aria-label="<?= esc(lang('Koru.forum'), 'attr') ?>">
            <ul class="koru-nav" role="list">
                <li><a href="<?= $home ?>"><?= esc(lang('Koru.home')) ?></a></li>
            </ul>
            <?php if (($categories ?? []) !== []) : ?>
                <?php $categoryIndex = esc(url_to(config('Koru')->home === 'index' ? 'koru-home' : 'koru-category-index'), 'attr') ?>
                <h2 class="koru-rail__heading"><?= esc(lang('Koru.categories')) ?></h2>
                <ul class="koru-nav" role="list">
                    <?php foreach ($categories as $category) : ?>
                        <li><a href="<?= $categoryIndex ?>#<?= esc($category->anchor(), 'attr') ?>"><?= esc($category->title) ?></a></li>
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
                <?php if (! auth()->loggedIn()) : ?>
                    <p><?= esc(lang('Koru.signInText')) ?></p>
                    <p><a href="<?= esc(url_to('login'), 'attr') ?>"><?= esc(lang('Koru.signIn')) ?></a></p>
                <?php endif ?>
            </section>
        </aside>
    </div>

    <?php // koru.js puts a toast's message here. It must be on the page before that for screen readers to announce it.?>
    <div class="koru-toast" role="status"></div>
</div>
<?php $this->endSection() ?>
