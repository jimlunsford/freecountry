<?php

declare(strict_types=1);

/**
 * Sign-up step 4: birth month and year. The question is neutral: it doesn't say what age is
 * needed, and nothing is picked ahead of time.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var int $stepNumber
 * @var int $stepCount
 * @var array<string, string> $values
 * @var array<string, string> $errors
 * @var list<int> $years
 */

$months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$error = $errors['age'] ?? null;
$picked = ['month' => $values['month'] ?? '', 'year' => $values['year'] ?? ''];
?>
<section class="scr scr--door">
<?= $view->render('partials/door', [
    'kicker' => sprintf('Enlist: step %d of %d', $stepNumber, $stepCount),
    'heading' => 'Your birthday',
]) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
<?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
  <form class="form" method="post" action="/enlist" novalidate>
    <?= $view->csrfField() ?>
    <input type="hidden" name="step" value="age">
    <fieldset class="fieldset"<?php if ($error !== null): ?> aria-describedby="enlist-age-error"<?php endif ?>>
      <legend class="label">When were you born?</legend>
      <p class="field__help">We keep only the month and year.</p>
<?php if ($error !== null): ?>
      <p class="field__error" id="enlist-age-error"><span aria-hidden="true">&#9888;</span> <?= e($error) ?></p>
<?php endif ?>
      <div class="field-row">
        <div class="field">
          <label class="label" for="enlist-month">Month</label>
          <select class="input" id="enlist-month" name="month" autocomplete="bday-month"<?php if ($error !== null): ?> aria-invalid="true"<?php endif ?>>
            <option value="">Month</option>
<?php foreach ($months as $index => $month): ?>
            <option value="<?= e((string) ($index + 1)) ?>"<?php if ($picked['month'] === (string) ($index + 1)): ?> selected<?php endif ?>><?= e($month) ?></option>
<?php endforeach ?>
          </select>
        </div>
        <div class="field">
          <label class="label" for="enlist-year">Year</label>
          <select class="input" id="enlist-year" name="year" autocomplete="bday-year"<?php if ($error !== null): ?> aria-invalid="true"<?php endif ?>>
            <option value="">Year</option>
<?php foreach ($years as $year): ?>
            <option value="<?= e((string) $year) ?>"<?php if ($picked['year'] === (string) $year): ?> selected<?php endif ?>><?= e((string) $year) ?></option>
<?php endforeach ?>
          </select>
        </div>
      </div>
    </fieldset>
    <button class="btn btn--primary scr__lead" type="submit">Next</button>
  </form>
  </div>
  <ul class="link-list scr__out">
    <li><a href="/enlist?step=name">Back</a></li>
  </ul>
</section>
