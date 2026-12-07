<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\View;

use FreeCountry\Clock\GameClock;
use FreeCountry\Security\Csrf;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\View\Art;
use FreeCountry\View\Assets;
use FreeCountry\View\View;
use PHPUnit\Framework\TestCase;

/**
 * The templates and partials that every screen is built from.
 */
final class ViewTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testTheLayoutWrapsAPageWithTitleAndFooter(): void
    {
        $html = $this->view()->page('errors/error', [
            'pageTitle' => 'Off the map',
            'status' => 404,
            'heading' => 'Off the map',
            'message' => 'There is nothing at this address.',
            'reference' => null,
        ]);

        self::assertStringContainsString('<title>Off the map | Free Country</title>', $html);
        self::assertStringContainsString('class="site-footer"', $html);
        self::assertStringNotContainsString('class="tabbar"', $html);
        self::assertStringNotContainsString('noindex', $html, 'Production pages can be indexed.');
    }

    public function testALoggedInScreenGetsTheTabBarInsteadOfTheFooter(): void
    {
        $html = $this->view()->page('errors/error', [
            'status' => 404,
            'heading' => 'Off the map',
            'message' => 'Nothing here.',
            'reference' => null,
            'activeTab' => 'town',
        ]);

        self::assertStringContainsString('<body class="has-tabbar">', $html);
        self::assertStringContainsString('class="tabbar"', $html);
        self::assertStringNotContainsString('class="site-footer"', $html);
    }

    public function testTheTabBarMarksTheCurrentTabAndScreensNotBuiltAreNotLinks(): void
    {
        $html = $this->view()->render('partials/tabbar', ['activeTab' => 'town']);

        self::assertSame(1, substr_count($html, 'aria-current="page"'));
        self::assertMatchesRegularExpression('#<a class="tabbar__item" href="/town" aria-current="page"#', $html);
        self::assertMatchesRegularExpression('#<a class="tabbar__item" href="/patrol" aria-current="false"#', $html, 'Patrol is built.');
        self::assertMatchesRegularExpression('#<a class="tabbar__item" href="/safehouse" aria-current="false"#', $html, 'The safehouse is built.');
        self::assertMatchesRegularExpression('#<a class="tabbar__item" href="/gear" aria-current="false"#', $html, 'Gear is built.');
        self::assertStringNotContainsString('href="/map"', $html, 'Map is not a link yet.');
        self::assertStringContainsString('Map<span class="sr-only">, not yet available</span>', $html);
        self::assertSame(1, substr_count($html, 'aria-hidden="true">Soon</span>'));
    }

    public function testTheSceneEscapesEverythingItPrints(): void
    {
        $html = $this->view()->scene([
            'heading' => '<Main Street>',
            'art' => 'scene-town',
            'artAlt' => 'A "town"',
            'paragraphs' => ['Tom & Jerry <script>'],
            'actions' => [['label' => 'Go <now>', 'href' => '/town?a=1&b=2']],
        ]);

        self::assertStringContainsString('&lt;Main Street&gt;', $html);
        self::assertStringContainsString('alt="A &quot;town&quot;"', $html);
        self::assertStringContainsString('Tom &amp; Jerry &lt;script&gt;', $html);
        self::assertStringContainsString('Go &lt;now&gt;', $html);
        self::assertStringContainsString('href="/town?a=1&amp;b=2"', $html);
        self::assertStringNotContainsString('<script>', $html);
    }

    public function testTheSceneHeadingLevelCanChange(): void
    {
        $html = $this->view()->scene([
            'heading' => 'Sample',
            'headingLevel' => 3,
            'title' => 'Subtitle',
            'art' => 'scene-town',
            'artAlt' => 'Town',
            'actions' => [['label' => 'Go', 'href' => '/']],
        ]);

        self::assertStringContainsString('<h3 class="scene__title">Sample</h3>', $html);
        self::assertStringContainsString('<h4 class="scene__subtitle">Subtitle</h4>', $html);
    }

    public function testActionsComeInThreeKinds(): void
    {
        $html = $this->view()->render('partials/actions', ['actions' => [
            ['label' => 'Head out', 'href' => '/patrol', 'primary' => true],
            ['label' => 'Rest', 'post' => '/rest', 'name' => 'hours', 'value' => '8'],
            ['label' => 'Map', 'disabled' => true, 'note' => 'Soon'],
        ]]);

        self::assertStringContainsString('<a class="btn btn--primary" href="/patrol">', $html);
        self::assertStringContainsString('<form method="post" action="/rest">', $html);
        self::assertMatchesRegularExpression('#<input type="hidden" name="_csrf" value="[0-9a-f]{128}">#', $html);
        self::assertStringContainsString('<input type="hidden" name="hours" value="8">', $html);
        self::assertStringContainsString('<button class="btn" type="button" aria-disabled="true">', $html);
        self::assertStringContainsString('<span class="btn__note">Soon</span>', $html);
        self::assertStringContainsString('<span class="btn__index" aria-hidden="true">03</span>', $html);
    }

    public function testAtMostFourActions(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $action = ['label' => 'Go', 'href' => '/'];
        $this->view()->render('partials/actions', ['actions' => [$action, $action, $action, $action, $action]]);
    }

    public function testAnActionNeedsAKind(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('needs href, post or disabled');

        $this->view()->render('partials/actions', ['actions' => [['label' => 'Nothing']]]);
    }

    public function testAMeterGivesScreenReadersOneValue(): void
    {
        $html = $this->view()->render('partials/meter', ['label' => 'Health', 'value' => 7, 'max' => 10, 'kind' => 'player']);

        self::assertStringContainsString('role="meter" aria-label="Health" aria-valuemin="0" aria-valuemax="10" aria-valuenow="7" aria-valuetext="7 of 10"', $html);
        self::assertSame(7, substr_count($html, 'bar__seg is-lit'));
        self::assertSame(10, substr_count($html, 'class="bar__seg'));
        self::assertStringContainsString('07/10', $html);
    }

    public function testAMeterNeedsAKnownKind(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->view()->render('partials/meter', ['label' => 'Health', 'value' => 7, 'max' => 10, 'kind' => 'blue']);
    }

    public function testTemplateNamesCannotLeaveTheFolder(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->view()->render('../config/balance');
    }

    public function testAMissingTemplateIsAnError(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->view()->render('partials/nothing-here');
    }

    public function testAFailedTemplateLeavesNoHalfPageBehind(): void
    {
        $level = ob_get_level();

        try {
            $this->view()->render('partials/meter', ['label' => 'Health', 'value' => 1, 'max' => 1, 'kind' => 'nope']);
        } catch (\InvalidArgumentException) {
        }

        self::assertSame($level, ob_get_level());
    }

    public function testTheSafehouseTabShowsTheNewReplyNumberWithWordsAfterItsName(): void
    {
        $asked = 0;
        $view = $this->view(netAlerts: static function () use (&$asked): int {
            $asked++;

            return 3;
        });

        $html = $view->render('partials/tabbar', ['activeTab' => 'town']);
        self::assertStringContainsString('<span class="count tabbar__count" aria-hidden="true">3</span>', $html);
        self::assertMatchesRegularExpression('#<span>Safehouse<span class="sr-only">, 3 new replies</span></span>#', $html, 'The words come after the name.');
        $view->render('partials/tabbar', ['activeTab' => 'town']);
        self::assertSame(1, $asked, 'One query a page.');

        $one = $this->view(netAlerts: static fn (): int => 1)->render('partials/tabbar', ['activeTab' => 'town']);
        self::assertStringContainsString('<span class="sr-only">, 1 new reply</span>', $one);
        $many = $this->view(netAlerts: static fn (): int => 250)->render('partials/tabbar', ['activeTab' => 'town']);
        self::assertStringContainsString('aria-hidden="true">99+</span>', $many);
        self::assertStringContainsString('<span class="sr-only">, 250 new replies</span>', $many);
    }

    public function testNoNumberWithoutNewRepliesOrAPlayer(): void
    {
        foreach ([$this->view(), $this->view(netAlerts: static fn (): int => 0)] as $view) {
            $html = $view->render('partials/tabbar', ['activeTab' => 'safehouse']);
            self::assertStringNotContainsString('tabbar__count', $html);
            self::assertStringNotContainsString('new repl', $html);
        }
    }

    public function testPostTextIsEscapedWithItsLineBreaksKept(): void
    {
        self::assertSame("&lt;b&gt;Hi&lt;/b&gt; &amp; {name}<br>\nNext line", $this->view()->postText("<b>Hi</b> & {name}\nNext line"));
        self::assertSame('**not bold** [no](link)', $this->view()->postText('**not bold** [no](link)'), 'No Markdown.');
    }

    /**
     * @param (\Closure(): int)|null $netAlerts
     */
    private function view(bool $development = false, ?\Closure $netAlerts = null): View
    {
        $root = (string) realpath(self::ROOT);
        $assets = new Assets($root . '/public');

        return new View(
            $root . '/templates',
            $assets,
            new Art($assets),
            new Csrf(new ArraySessionStore()),
            new GameClock('America/New_York', '0400'),
            $development,
            $netAlerts,
        );
    }
}
