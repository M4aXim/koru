<?php

use Koru\PressureMode;

/**
 * Switches pressure mode on and off. When the load switched it on, an admin can end it or keep it on.
 *
 * @var PressureMode $pressure
 */
$this->extend('master') ?>

<?php $this->section('main') ?>
<x-page-head title="<?= esc(lang('Koru.pressure'), 'attr') ?>" />

<form action="<?= esc(url_to('koru-pressure'), 'attr') ?>" method="post">
    <?= csrf_field() ?>

    <x-admin-box title="<?= esc($pressure->describe(), 'attr') ?>" description="<?= esc(lang('Koru.pressureHint'), 'attr') ?>">
        <?php if (! $pressure->isSwitchedOn()) : ?>
            <button class="btn btn-primary" type="submit" name="pressure" value="on"><?= esc(lang($pressure->isOn() ? 'Koru.pressureKeepOn' : 'Koru.pressureSwitchOn')) ?></button>
        <?php endif ?>
        <?php if ($pressure->isOn()) : ?>
            <button class="btn btn-outline-secondary" type="submit" name="pressure" value="off"><?= esc(lang('Koru.pressureSwitchOff')) ?></button>
        <?php endif ?>
    </x-admin-box>
</form>
<?php $this->endSection() ?>
