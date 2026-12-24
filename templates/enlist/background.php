<?php

declare(strict_types=1);

/**
 * Sign-up step 5: the background. It is permanent.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var int $stepNumber
 * @var int $stepCount
 * @var array<string, string> $errors
 * @var list<array{background: \FreeCountry\Account\Background, card: string, bonus: string}> $cards Each background's card from
 *     the content: who the player was, then the bonus in plain words.
 */

$error = $errors['background'] ?? null;
?>
<section class="scr scr--door scr--pick">
<?= $view->render('partials/door', [
    'kicker' => sprintf('Enlist: step %d of %d', $stepNumber, $stepCount),
    'heading' => 'Your background',
]) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
<?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
  <form class="form" method="post" action="/enlist" novalidate>
    <?= $view->csrfField() ?>
    <input type="hidden" name="step" value="background">
    <fieldset class="fieldset"<?php if ($error !== null): ?> aria-describedby="enlist-background-error"<?php endif ?>>
      <legend class="label">What did you do before the invasion?</legend>
      <p class="field__help">Each one gives a small edge. You can't change it later.</p>
<?php if ($error !== null): ?>
      <p class="field__error" id="enlist-background-error"><span aria-hidden="true">&#9888;</span> <?= e($error) ?></p>
<?php endif ?>
      <div class="choices">
<?php foreach ($cards as $card): ?>
<?php $background = $card['background'] ?>
        <div class="choice">
          <input class="choice__input" id="background-<?= e($background->value) ?>" name="background" type="radio" value="<?= e($background->value) ?>">
          <label class="choice__label" for="background-<?= e($background->value) ?>">
            <span class="choice__title"><?= e($background->label()) ?></span>
            <span class="choice__line"><?= e($card['card']) ?></span>
            <span class="choice__bonus"><?= e($card['bonus']) ?></span>
          </label>
        </div>
<?php endforeach ?>
        <button class="btn btn--primary scr__lead" type="submit">Enlist</button>
      </div>
    </fieldset>
  </form>
  </div>
  <ul class="link-list scr__out">
    <li><a href="/enlist?step=age">Back</a></li>
  </ul>
</section>
