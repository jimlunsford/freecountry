<?php

declare(strict_types=1);

/**
 * Follow, or Following once the player follows: one-way, with no approval. A tap on Following
 * stops. The form carries what the button showed, so a resent form changes nothing.
 *
 * @var \FreeCountry\View\View $view
 * @var string $action
 * @var bool $following
 * @var string $label Follow or Following, from the profile lines.
 * @var string $back
 */
?>
<form class="net-follow" method="post" action="<?= e($action) ?>">
  <?= $view->csrfField() ?>
  <input type="hidden" name="following" value="<?= e($following ? '1' : '0') ?>">
  <input type="hidden" name="back" value="<?= e($back) ?>">
  <button class="btn btn--compact<?= e($following ? '' : ' btn--primary') ?>" type="submit" aria-pressed="<?= e($following ? 'true' : 'false') ?>"><span class="btn__label"><span><?= e($label) ?></span></span></button>
</form>
