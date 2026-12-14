<?php $this->extend($layout) ?>

<?php $this->section($section) ?>
<div class="koru">
    <section class="koru-empty">
        <h1><?= esc(lang('Koru.forum')) ?></h1>
        <p><?= esc(lang('Koru.emptyTitle')) ?></p>
        <p><?= esc(lang('Koru.emptyHint')) ?></p>
    </section>
</div>
<?php $this->endSection() ?>
