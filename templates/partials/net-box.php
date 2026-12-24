<?php

declare(strict_types=1);

/**
 * The write box with Send beside it, on the net or under a post as its reply box. Before the first briefing
 * the before-briefing line shows in its place (decision 74). A refused post comes back with its
 * line above the box and its text still in it, so nothing typed is lost.
 *
 * No maxlength: the server counts characters the way a person does, and says so when a post runs
 * long. The box is required, so a browser won't send it empty, and the server refuses an empty one.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\View\WriteBox|null $box
 * @var string|null $closed The before-briefing line, or null.
 */
?>
<?php if ($box !== null): ?>
<form class="write" id="write" method="post" action="<?= e($box->action) ?>">
  <?= $view->csrfField() ?>
  <input type="hidden" name="form_id" value="<?= e($box->formId) ?>">
<?php if ($box->refusal !== null): ?>
  <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $box->refusal]) ?>
<?php endif ?>
  <label class="sr-only" for="write-text"><?= e($box->label) ?></label>
  <div class="write__row">
    <textarea class="input write__text" id="write-text" name="text" rows="2" placeholder="<?= e($box->placeholder) ?>" required><?= e($box->text) ?></textarea>
    <button class="btn btn--primary btn--compact write__send" type="submit"><span class="btn__label"><span><?= e($box->send) ?></span></span></button>
  </div>
</form>
<?php elseif ($closed !== null): ?>
<div class="write write--closed" id="write">
  <p><?= e($closed) ?></p>
</div>
<?php endif ?>
