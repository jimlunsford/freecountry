<?php

declare(strict_types=1);

/**
 * The tab bar on logged-in screens: along the bottom on a phone, across the top on a desktop. Pass the
 * id of the current tab.
 *
 * Tabs marked unavailable show a "Soon" tag and are not links. Mark a tab available in the
 * same pull request that builds its screen. The map comes after the first build.
 *
 * The Safehouse tab shows the number of new replies under the player's posts on the radio net
 * (decision 78), with words for screen readers.
 *
 * @var \FreeCountry\View\View $view
 * @var string $activeTab
 */

$tabs = [
    ['id' => 'town', 'label' => 'Town', 'href' => '/town', 'available' => true],
    ['id' => 'patrol', 'label' => 'Patrol', 'href' => '/patrol', 'available' => true],
    ['id' => 'gear', 'label' => 'Gear', 'href' => '/gear', 'available' => true],
    ['id' => 'safehouse', 'label' => 'Safehouse', 'href' => '/safehouse', 'available' => true],
    ['id' => 'map', 'label' => 'Map', 'href' => '/map', 'available' => false],
];
?>
<nav class="tabbar" aria-label="Main">
  <ul class="tabbar__list">
<?php foreach ($tabs as $tab): ?>
    <li>
<?php if ($tab['available']): ?>
      <a class="tabbar__item" href="<?= e($tab['href']) ?>" aria-current="<?= e($tab['id'] === $activeTab ? 'page' : 'false') ?>">
<?php if ($tab['id'] === 'safehouse'): ?>
        <span class="tabbar__glyph">
          <?= $view->art('icon-' . $tab['id'], '', 'tabbar__icon') ?>
          <?= $view->render('partials/net-count', ['count' => $view->netAlerts(), 'words' => false, 'class' => 'tabbar__count']) ?>
        </span>
        <span><?= e($tab['label']) ?><?= $view->render('partials/net-count', ['count' => $view->netAlerts(), 'words' => true, 'class' => '']) ?></span>
<?php else: ?>
        <?= $view->art('icon-' . $tab['id'], '', 'tabbar__icon') ?>
        <span><?= e($tab['label']) ?></span>
<?php endif ?>
      </a>
<?php else: ?>
      <span class="tabbar__item is-unavailable">
        <span class="tabbar__glyph">
          <?= $view->art('icon-' . $tab['id'], '', 'tabbar__icon') ?>
          <span class="tabbar__soon" aria-hidden="true">Soon</span>
        </span>
        <span><?= e($tab['label']) ?><span class="sr-only">, not yet available</span></span>
      </span>
<?php endif ?>
    </li>
<?php endforeach ?>
  </ul>
</nav>
