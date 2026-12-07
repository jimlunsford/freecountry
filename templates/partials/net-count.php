<?php

declare(strict_types=1);

/**
 * The number of new replies under the player's posts (decision 78), on the Safehouse tab and the
 * Radio net button. Render it twice: the number to see, hidden from screen readers, and, after the
 * tab's or button's own name, the words they read instead. Color is never the only signal. Nothing
 * when there are none. One line, so no space comes with it.
 *
 * @var \FreeCountry\View\View $view
 * @var int $count
 * @var bool $words True for the words screen readers read, false for the number to see.
 * @var string $class The number's class: "tabbar__count" on the tab, "net-button__count" on the button.
 */
?>
<?php if ($count > 0 && $words): ?><span class="sr-only"><?= e(sprintf($count === 1 ? ', %d new reply' : ', %d new replies', $count)) ?></span><?php elseif ($count > 0): ?><span class="count <?= e($class) ?>" aria-hidden="true"><?= e($count > 99 ? '99+' : (string) $count) ?></span><?php endif ?>
