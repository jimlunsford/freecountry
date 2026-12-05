<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Account\Player;
use FreeCountry\Clock\GameClock;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Story\GuidedFight;
use FreeCountry\Game\Story\InvasionNight;
use FreeCountry\Game\Story\NightPlan;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Game\Story\Stories;
use FreeCountry\Game\Story\StoryRefusal;
use FreeCountry\Game\Story\StoryRefused;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\PatrolText;
use FreeCountry\View\StoryText;
use FreeCountry\View\View;

/**
 * Invasion night, the first thing a player sees, before the town (decision 55).
 *
 *   GET  /invasion-night       The step the player is on: a scene card or the guided fight.
 *   POST /invasion-night       Next, from a card or the fight once it is won. The last card's
 *                              button, Report in, ends the night and opens the town.
 *   POST /invasion-night/move  Play the move the guided fight asks for.
 *
 * Every POST redirects, so a reload never sends a form again. Once the night is done, every one of
 * these sends the player to the town.
 */
final class InvasionNightController
{
    private const TITLE = 'Invasion night';

    /** The placeholder scene for every card of the night. Each card can get its own later. */
    private const ART = 'scene-night';

    private const ART_ALT = 'A small town at night.';

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly InvasionNight $night,
        private readonly Stories $stories,
        private readonly Catalog $catalog,
        private readonly PatrolText $patrolText,
        private readonly StoryText $storyText,
        private readonly Flash $flash,
    ) {
    }

    public function show(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $story = $this->stories->current($player->id);
        if ($story->nightDone) {
            return Response::redirect('/town', 302);
        }

        $fight = $story->nightFight;
        if ($story->nightStep === $this->night->fightStep() && $fight !== null) {
            return $this->fightPage($story, $fight, $now);
        }

        return $this->cardPage($player, $story, $now);
    }

    public function next(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $serial = Form::number($request->postString('story'));
        $step = Form::number($request->postString('step'));
        if ($serial === null || $step === null) {
            return $this->refused(StoryRefusal::NightStale);
        }

        try {
            $story = $this->night->next($player->id, $serial, $step, $now);
        } catch (StoryRefused $refused) {
            return $this->refused($refused->refusal);
        }

        return Response::redirect($story->nightDone ? '/town' : '/invasion-night');
    }

    public function move(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $serial = Form::number($request->postString('story'));
        $round = Form::number($request->postString('round'));
        $move = Move::tryFrom($request->postString('move') ?? '');
        if ($serial === null || $round === null) {
            return $this->refused(StoryRefusal::NightStale);
        }
        if ($move === null) {
            return $this->refused(StoryRefusal::NotThatMove);
        }

        try {
            $this->night->move($player->id, $serial, $round, $move, $now);
        } catch (StoryRefused $refused) {
            return $this->refused($refused->refusal);
        }

        return Response::redirect('/invasion-night#fight');
    }

    private function cardPage(Player $player, PlayerStory $story, \DateTimeImmutable $now): Response
    {
        $step = $story->nightStep;
        $cards = $this->storyText->cards($this->night->plan()->cards, $player->background);
        $card = $cards[$this->night->card($step) ?? 0] ?? $cards[0];
        $last = $this->night->isLast($step);

        return Response::html($this->view->page('story/card', [
            'pageTitle' => self::TITLE,
            'kicker' => sprintf('%d of %d', $step + 1, $this->night->steps()),
            'heading' => self::TITLE,
            'art' => self::ART,
            'artAlt' => self::ART_ALT,
            'paragraphs' => $card['paragraphs'],
            'label' => $card['label'],
            'extraHtml' => '',
            'actions' => [[
                'label' => $last ? 'Report in' : 'Next',
                'post' => '/invasion-night',
                'fields' => ['story' => (string) $story->serial, 'step' => (string) $step],
                'primary' => true,
            ]],
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    private function fightPage(PlayerStory $story, Fight $fight, \DateTimeImmutable $now): Response
    {
        $plan = $this->night->plan();
        $guided = $this->night->guidedFight();
        $asked = $guided->asks($fight);
        $name = $this->patrolText->enemyName($fight->enemyId);
        $own = [
            'contact' => [$plan->lines, NightPlan::CONTACT],
            'down' => [$plan->lines, NightPlan::WIN],
        ];
        $line = $plan->line($fight->round);

        if ($asked === null) {
            $controlsHtml = $this->view->render('partials/actions', ['actions' => [[
                'label' => 'Next',
                'post' => '/invasion-night',
                'fields' => ['story' => (string) $story->serial, 'step' => (string) $story->nightStep],
                'primary' => true,
            ]]]);
        } else {
            $moves = [];
            foreach (Move::cases() as $move) {
                $moves[] = ['move' => $move, 'allowed' => $move === $asked, 'note' => self::note($move, $asked, $fight)];
            }
            $controlsHtml = $this->view->render('partials/moves', [
                'action' => '/invasion-night/move',
                'fields' => ['story' => $story->serial, 'round' => $fight->round],
                'moves' => $moves,
            ]);
        }

        return Response::html($this->view->page('patrol/fight', [
            'pageTitle' => $name,
            'kicker' => sprintf('%s, round %d', self::TITLE, $fight->isOpen() ? $fight->round + 1 : $fight->round),
            'fight' => $fight,
            'enemyName' => $name,
            'role' => $this->catalog->enemy($fight->enemyId)->role->label(),
            'card' => $this->patrolText->card($fight),
            'paragraphs' => $asked === null || $line === null ? [] : [$this->storyText->line($plan->lines, $line, $fight->seed)],
            'health' => GuidedFight::health($fight),
            'maxHealth' => InvasionNight::maxHealth($fight),
            'lastRound' => $this->patrolText->lastRound($fight, $own),
            'log' => $this->patrolText->log($fight, $own),
            'controlsHtml' => $controlsHtml,
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * The note under a move's button: what the asked move does, "Wait" under the others, and "Not
     * tonight" under the two the guided fight never asks for.
     */
    private static function note(Move $move, Move $asked, Fight $fight): string
    {
        if ($move === Move::FallBack || $move === Move::FightItOut) {
            return 'Not tonight';
        }
        if ($move !== $asked) {
            return 'Wait';
        }

        return match ($move) {
            Move::Attack => match ($fight->setup) {
                Setup::Aimed => 'Aimed shot',
                Setup::Steady => 'Steady shot',
                Setup::None => 'Now',
            },
            Move::Aim => 'Next attack hits harder',
            Move::TakeCover => 'Blocks most of a hit, steadies next attack',
            default => 'Free tonight',
        };
    }

    /**
     * Say why, then go back to where the night stands, or to the town once it is done.
     */
    private function refused(StoryRefusal $refusal): Response
    {
        $done = $refusal === StoryRefusal::NightDone;
        $this->flash->set($refusal === StoryRefusal::NightStale || $done ? Flash::INFO : Flash::ALERT, $refusal->message());

        return Response::redirect($done ? '/town' : '/invasion-night');
    }
}
