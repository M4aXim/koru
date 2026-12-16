<?php

use Koru\PostForm;

/**
 * The form for a new topic or a reply, or only the reason why the member may not post. Pages include it as
 * `$this->include($postForm)`.
 *
 * With htmx, only an answer with status 422 replaces the form, by the one on the page it gets. After any other that
 * doesn't lead on to the new post, the form stays as it is and koru.js shows `data-signed-out`, `data-unsure` when the post may
 * have been saved, or else `data-failed`.
 *
 * @var PostForm $form
 */
$action = esc($form->action, 'attr');
$error  = static fn (string $field): string => isset($form->errors[$field])
    ? '<p class="koru-error" id="koru-' . $field . '-error">' . esc($form->errors[$field]) . '</p>'
    : '';
$notice = esc($form->refusal->message ?? $form->errors['form'] ?? lang('Koru.fixPost'));

if ($form->refusal?->link !== null) {
    $notice .= ' <a href="' . esc($form->refusal->link) . '">' . esc($form->refusal->label ?? $form->refusal->link) . '</a>';
}
?>
<?php if ($form->refusal !== null && $form->isEmpty()) : ?>
    <p class="koru-notice"><?= $notice ?></p>
<?php else : ?>
<form class="koru-form" id="koru-form" method="post" action="<?= $action ?>" hx-post="<?= $action ?>" hx-target="this" hx-select="#koru-form" hx-swap="none" hx-status:422="swap:outerHTML" hx-disable="find button" data-failed="<?= esc(lang('Koru.postFailed'), 'attr') ?>" data-unsure="<?= esc(lang('Koru.postUnsure'), 'attr') ?>" data-signed-out="<?= esc(lang('Koru.signedOut'), 'attr') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="started" value="<?= esc($form->started, 'attr') ?>">
    <?php if ($form->refusal !== null || $form->errors !== []) : ?>
        <div class="koru-notice" role="alert"><?= $notice ?></div>
    <?php endif ?>
    <?php if ($form->hasTitle) : ?>
        <div class="koru-field">
            <label for="koru-title"><?= esc(lang('Koru.title')) ?></label>
            <input class="koru-input" id="koru-title" name="title" value="<?= esc($form->title, 'attr') ?>" maxlength="<?= PostForm::MAX_TITLE ?>"<?= isset($form->errors['title']) ? ' aria-invalid="true" aria-describedby="koru-title-error"' : '' ?> required>
            <?= $error('title') ?>
        </div>
    <?php endif ?>
    <div class="koru-field">
        <label for="koru-body"><?= esc(lang($form->hasTitle ? 'Koru.post' : 'Koru.yourReply')) ?></label>
        <?php // A browser leaves out the first line break, so that one the author wrote stays. And CodeIgniter fills in a `{csp-script-nonce}`.?>
        <textarea class="koru-input" id="koru-body" name="body" rows="8"<?= isset($form->errors['body']) ? ' aria-invalid="true" aria-describedby="koru-body-error koru-body-hint"' : ' aria-describedby="koru-body-hint"' ?> required><?= "\n" . str_replace('{', '&#123;', esc($form->body)) ?></textarea>
        <?= $error('body') ?>
        <p class="koru-muted" id="koru-body-hint"><?= esc(lang('Koru.markdownHint')) ?></p>
    </div>
    <?php // Out of sight, for bots to fill in.?>
    <div class="koru-trap" aria-hidden="true">
        <label for="koru-trap"><?= esc(lang('Koru.trap')) ?></label>
        <input id="koru-trap" name="<?= PostForm::TRAP ?>" tabindex="-1" autocomplete="off">
    </div>
    <p class="koru-actions"><button class="koru-button" type="submit"><?= esc(lang($form->hasTitle ? 'Koru.startTopic' : 'Koru.reply')) ?></button></p>
</form>
<?php endif ?>
