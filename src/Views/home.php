<?php $this->extend('Koru\Views\layout') ?>

<?php $this->section('koru') ?>
<section class="koru-empty">
    <h1><?= esc(lang('Koru.forum')) ?></h1>
    <p><?= esc(lang('Koru.emptyTitle')) ?></p>
    <p><?= esc(lang('Koru.emptyHint')) ?></p>
</section>
<?php $this->endSection() ?>
