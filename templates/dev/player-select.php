<?php

declare(strict_types=1);

/**
 * A picker of every player, for the radio net's dev tools, with the admin picked first.
 *
 * @var \FreeCountry\View\View $view
 * @var string $id
 * @var array<int, string> $players Names by id.
 * @var int $adminId
 */
?>
<select class="input" id="<?= e($id) ?>" name="player" required>
<?php foreach ($players as $playerId => $name): ?>
  <option value="<?= e($playerId) ?>"<?php if ($playerId === $adminId): ?> selected<?php endif ?>><?= e($name) ?></option>
<?php endforeach ?>
</select>
