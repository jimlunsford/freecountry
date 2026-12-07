<?php

declare(strict_types=1);

/**
 * The Radio net button near the top of the Safehouse (decision 86). It shows the same number of new
 * replies as the Safehouse tab.
 *
 * @var \FreeCountry\View\View $view
 */

$count = $view->netAlerts();
?>
<a class="btn net-button" href="/net">
  <span class="btn__label"><span>Radio net<?= $view->render('partials/net-count', ['count' => $count, 'words' => true, 'class' => '']) ?></span></span>
  <?= $view->render('partials/net-count', ['count' => $count, 'words' => false, 'class' => 'net-button__count']) ?>
</a>
