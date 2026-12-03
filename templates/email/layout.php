<?php

declare(strict_types=1);

/**
 * The HTML version of every account email. The plain-text version carries the same lines.
 *
 * Email apps ignore stylesheets and strip scripts, so this one folder uses style attributes,
 * built from the color tokens in app.css (through Palette). Nothing here loads from the web:
 * no images, no fonts, no tracking. tests/Unit/SourceRulesTest.php allows the styles here only.
 *
 * @var \FreeCountry\View\View $view
 * @var string $subject
 * @var string $heading
 * @var list<string> $before
 * @var string $buttonLabel
 * @var string $buttonUrl
 * @var list<string> $after
 * @var list<string> $footer
 * @var array{bg: string, surface: string, line: string, text: string, muted: string, action: string, actionEdge: string, link: string} $colors
 */

$font = 'font-family: Arial, Helvetica, sans-serif;';
$body = $font . ' margin: 0; padding: 0; background-color: ' . $colors['bg'] . '; color: ' . $colors['text'] . ';';
$card = 'max-width: 32rem; margin: 0 auto; padding: 24px; background-color: ' . $colors['surface']
    . '; border: 1px solid ' . $colors['line'] . ';';
$title = $font . ' margin: 0 0 4px; font-size: 13px; letter-spacing: 2px; text-transform: uppercase; color: ' . $colors['muted'] . ';';
$headingStyle = $font . ' margin: 0 0 16px; font-size: 24px; line-height: 1.2; text-transform: uppercase; color: ' . $colors['text'] . ';';
$paragraph = $font . ' margin: 0 0 16px; font-size: 16px; line-height: 1.5; color: ' . $colors['text'] . ';';
$button = $font . ' display: inline-block; padding: 14px 24px; font-size: 16px; font-weight: bold; letter-spacing: 1px;'
    . ' text-transform: uppercase; text-decoration: none; color: ' . $colors['text'] . '; background-color: ' . $colors['action']
    . '; border: 1px solid ' . $colors['actionEdge'] . ';';
$link = 'color: ' . $colors['link'] . '; word-break: break-all;';
$small = $font . ' margin: 0 0 8px; font-size: 13px; line-height: 1.5; color: ' . $colors['muted'] . ';';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<title><?= e($subject) ?></title>
</head>
<body style="<?= e($body) ?>">
<div style="<?= e('padding: 24px 12px; background-color: ' . $colors['bg'] . ';') ?>">
<div style="<?= e($card) ?>">
<p style="<?= e($title) ?>">Free Country</p>
<h1 style="<?= e($headingStyle) ?>"><?= e($heading) ?></h1>
<?php foreach ($before as $line): ?>
<p style="<?= e($paragraph) ?>"><?= e($line) ?></p>
<?php endforeach ?>
<p style="<?= e('margin: 24px 0;') ?>"><a href="<?= e($buttonUrl) ?>" style="<?= e($button) ?>"><?= e($buttonLabel) ?></a></p>
<p style="<?= e($small . ' margin-bottom: 24px;') ?>">Or copy this link: <a href="<?= e($buttonUrl) ?>" style="<?= e($link) ?>"><?= e($buttonUrl) ?></a></p>
<?php foreach ($after as $line): ?>
<p style="<?= e($paragraph) ?>"><?= e($line) ?></p>
<?php endforeach ?>
</div>
<div style="<?= e('max-width: 32rem; margin: 0 auto; padding: 16px 24px;') ?>">
<?php foreach ($footer as $line): ?>
<p style="<?= e($small) ?>"><?= e($line) ?></p>
<?php endforeach ?>
</div>
</div>
</body>
</html>
