<?php

use Koru\Entities\Forum;
use Koru\Policies\ForumAccess;

/**
 * The Access tab of a forum: a switch that restricts it, and what each group may do when it's on.
 *
 * @var Forum                            $forum
 * @var array<string, string>            $groups titles by group name
 * @var array<string, list<string>>|null $saved  abilities by group name, or null when the forum isn't restricted
 */
$this->extend('master') ?>

<?php $this->section('crumb') ?><?= esc(lang('Koru.access')) ?><?php $this->endSection() ?>

<?php $this->section('main') ?>
<x-page-head back="<?= esc(url_to('forums-list'), 'attr') ?>" backLabel="<?= esc(lang('Koru.forums'), 'attr') ?>" title="<?= esc($forum->title, 'attr') ?>" />

<x-tabs>
    <li class="nav-item">
        <a class="nav-link" href="<?= esc(url_to('forums-edit', $forum->id), 'attr') ?>"><?= esc(lang('Resources.details')) ?></a>
    </li>
    <?= service('resourceTabs')->renderTabsFor('forums') ?>
</x-tabs>

<form action="<?= esc(url_to('forums-access', $forum->id), 'attr') ?>" method="post">
    <?= csrf_field() ?>

    <x-admin-box>
        <x-setting-row label="<?= esc(lang('Koru.restrict'), 'attr') ?>" for="restricted" description="<?= esc(lang('Koru.restrictHint'), 'attr') ?>">
            <x-switch name="restricted" id="restricted" checked="<?= $saved !== null ? '1' : '0' ?>" />
        </x-setting-row>
    </x-admin-box>

    <x-admin-box title="<?= esc(lang('Koru.groupAccess'), 'attr') ?>" description="<?= esc(lang('Koru.groupAccessHint'), 'attr') ?>">
        <table class="table bf-table">
            <thead>
                <tr>
                    <th scope="col"><?= esc(lang('Koru.group')) ?></th>
                    <?php foreach (ForumAccess::ABILITIES as $ability) : ?>
                        <th scope="col"><?= esc(lang("Koru.can.{$ability}")) ?></th>
                    <?php endforeach ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($groups as $group => $title) : ?>
                    <tr>
                        <th scope="row"><?= esc($title) ?></th>
                        <?php foreach (ForumAccess::ABILITIES as $ability) : ?>
                            <td>
                                <input type="checkbox" class="form-check-input" name="groups[<?= esc($group, 'attr') ?>][]" value="<?= $ability ?>"
                                    aria-label="<?= esc($title . ': ' . lang("Koru.can.{$ability}"), 'attr') ?>"<?= in_array($ability, $saved[$group] ?? [], true) ? ' checked' : '' ?>>
                            </td>
                        <?php endforeach ?>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </x-admin-box>

    <x-save-bar />
</form>
<?php $this->endSection() ?>
