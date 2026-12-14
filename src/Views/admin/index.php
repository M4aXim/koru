<?php $this->extend('master') ?>

<?php $this->section('main') ?>
<x-page-head title="<?= esc(lang('Koru.forum'), 'attr') ?>" />

<x-empty-state title="<?= esc(lang('Koru.adminEmptyTitle'), 'attr') ?>" hint="<?= esc(lang('Koru.adminEmptyHint'), 'attr') ?>" />
<?php $this->endSection() ?>
