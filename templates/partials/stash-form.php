<?php

declare(strict_types=1);

/**
 * One of the safehouse's two forms: stash an amount, or take an amount out. The form carries the
 * supplies the page was shown with, so a resent form moves nothing.
 *
 * @var \FreeCountry\View\View $view
 * @var string $id
 * @var string $title
 * @var string $action Where the form posts.
 * @var string $label The amount field's label.
 * @var string $help What the player has now, in words.
 * @var string $button
 * @var array<string, string> $shown The supplies the page was shown with: carried and stashed.
 * @var \FreeCountry\Game\Town\TownRefusal|null $refusal Why this form can't be used now, if so.
 */
?>
<form class="panel" method="post" action="<?= e($action) ?>" aria-labelledby="<?= e($id) ?>-title">
  <div class="panel__head"><h2 class="label" id="<?= e($id) ?>-title"><?= e($title) ?></h2></div>
  <div class="panel__body">
    <?= $view->csrfField() ?>
<?php foreach ($shown as $fieldName => $fieldValue): ?>
    <input type="hidden" name="<?= e($fieldName) ?>" value="<?= e($fieldValue) ?>">
<?php endforeach ?>
<?= $view->render('partials/field', [
    'id' => $id . '-amount',
    'name' => 'amount',
    'label' => $label,
    'type' => 'text',
    'value' => '',
    'autocomplete' => 'off',
    'help' => $help,
    'attrs' => ['inputmode' => 'numeric', 'pattern' => '[0-9]*'],
]) ?>
<?php if ($refusal === null): ?>
    <button class="btn" type="submit"><?= e($button) ?></button>
<?php else: ?>
    <button class="btn" type="button" aria-disabled="true"><span class="btn__label"><span><?= e($button) ?></span><span class="btn__note"><?= e($refusal->note()) ?></span></span></button>
<?php endif ?>
  </div>
</form>
