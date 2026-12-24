<?php

declare(strict_types=1);

/**
 * The error page. Says what happened in plain words. Never shows error details.
 *
 * @var \FreeCountry\View\View $view
 * @var int $status
 * @var string $heading
 * @var string $message
 * @var string|null $reference The code that finds this error in the log.
 */
?>
<section class="scr scr--card scr--error">
  <?= $view->render('partials/view', ['title' => $heading, 'art' => 'missing', 'alt' => 'No signal.', 'left' => ['Feed down'], 'feed' => 'Err ' . $status, 'right' => [], 'live' => false, 'tall' => true, 'spoken' => 'Error ' . $status]) ?>
  <div class="scr__day">
    <div class="tells">
      <p><?= e($message) ?></p>
<?php if ($reference !== null): ?>
      <p class="scene__reference">Reference: <code><?= e($reference) ?></code></p>
<?php endif ?>
    </div>
    <div class="card__go">
      <?= $view->render('partials/button', ['b' => ['label' => 'Back to the front door', 'href' => '/', 'primary' => true], 'class' => 'scr__lead', 'index' => '01']) ?>
    </div>
  </div>
</section>
