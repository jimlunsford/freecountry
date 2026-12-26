<?php

declare(strict_types=1);

/**
 * The Radio net button near the top of the Safehouse (decision 86): its name, and at the right the same
 * number of new replies as the Safehouse tab.
 *
 * @var \FreeCountry\View\View $view
 */

$count = $view->netAlerts();
?>
<a class="btn scr__line net-button" href="/net"><span class="btn__label"><span>Radio net<?= $view->render('partials/net-count', ['count' => $count, 'words' => true, 'class' => '']) ?></span></span><?= $view->render('partials/net-count', ['count' => $count, 'words' => false, 'class' => '']) ?></a>
