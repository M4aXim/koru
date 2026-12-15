<?php
/**
 * The "Throttled visitors" dashboard widget.
 *
 * @var string                $title
 * @var list<object>          $rows  each with its `bucket`, `route_class` and `total`
 * @var array<string, string> $names by bucket
 */
?>
<section class="bf-card bf-list-card">
    <header class="bf-card-head">
        <h2><?= esc($title) ?></h2>
    </header>
    <div class="bf-card-body">
        <?php if ($rows === []) : ?>
            <p class="bf-rows-empty"><?= esc(lang('Koru.noneThrottled')) ?></p>
        <?php else : ?>
            <ul class="bf-rows">
                <?php foreach ($rows as $row) : ?>
                    <li>
                        <span class="bf-rows-main">
                            <span class="bf-rows-text"><?= esc($names[$row->bucket] ?? $row->bucket) ?></span>
                        </span>
                        <span class="bf-rows-meta"><?= esc(lang("Koru.routeClass.{$row->route_class}")) ?></span>
                        <span class="bf-rows-meta"><?= number_format((int) $row->total) ?></span>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </div>
</section>
