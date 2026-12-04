<?php

declare(strict_types=1);

/**
 * The bottom tab bar on logged-in screens. Pass the id of the current tab.
 *
 * Tabs marked unavailable show a "Soon" tag and are not links. Mark a tab available in the
 * same pull request that builds its screen. Gear arrives in Phase 3. The map comes after the first build.
 *
 * @var \FreeCountry\View\View $view
 * @var string $activeTab
 */

$tabs = [
    ['id' => 'town', 'label' => 'Town', 'href' => '/town', 'available' => true],
    ['id' => 'patrol', 'label' => 'Patrol', 'href' => '/patrol', 'available' => true],
    ['id' => 'gear', 'label' => 'Gear', 'href' => '/gear', 'available' => false],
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
        <?= $view->art('icon-' . $tab['id'], '', 'tabbar__icon') ?>
        <span><?= e($tab['label']) ?></span>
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
