<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Story\Briefings;
use FreeCountry\Game\Story\Stories;
use FreeCountry\Game\Story\StoryRefusal;
use FreeCountry\Game\Story\StoryRefused;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\StoryText;
use FreeCountry\View\View;

/**
 * Harlan's briefings (decision 47).
 *
 *   POST /briefing                    Open the briefing that is due. It counts as had from then on,
 *                                     its order becomes the current order and its supply drop is
 *                                     paid into carried supplies, once. Then its first card.
 *   GET  /briefing?number=2&card=3    A briefing the player has had, one card a screen. Next goes
 *                                     card by card. Skip goes straight to the last card, which
 *                                     shows the new order and the drop, so skipping never costs the
 *                                     drop. Harlan's corner in the safehouse links here to replay
 *                                     one, which pays nothing: reading a card changes nothing.
 */
final class BriefingController
{
    /** The placeholder scene for every card of a briefing. Each can get its own later. */
    private const ART = 'scene-briefing';

    private const ART_ALT = 'A table in the safehouse under a single lamp.';

    /** Harlan's dialogue file: the name over his order. */
    private const HARLAN = 'harlan';

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly Briefings $briefings,
        private readonly Stories $stories,
        private readonly StoryText $text,
        private readonly ContentLoader $content,
        private readonly Flash $flash,
    ) {
    }

    public function open(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $serial = Form::number($request->postString('story'));
        $number = Form::number($request->postString('briefing'));
        if ($serial === null || $number === null) {
            return $this->refused(StoryRefusal::BriefingStale);
        }

        try {
            $opened = $this->briefings->open($player->id, $serial, $number, $now);
        } catch (StoryRefused $refused) {
            return $this->refused($refused->refusal);
        }

        $this->flash->set(Flash::DONE, sprintf('Harlan\'s supply drop: +%d supplies, carried.', $opened['drop']));

        return Response::redirect(self::url($number, 1));
    }

    public function show(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        // Only a briefing the player has had can be read. One that is due opens from the town.
        $briefing = Form::number($request->queryString('number')) ?? 0;
        if ($briefing < 1 || $briefing > $this->stories->current($player->id)->briefingsHad) {
            return Response::redirect('/town', 302);
        }

        $rules = $this->briefings->rules();
        $id = $rules->briefingId($briefing);
        $cards = $this->text->cards($id, $player->background);
        $count = count($cards);
        $at = min(max(Form::number($request->queryString('card')) ?? 1, 1), $count);
        $card = $cards[$at - 1];
        $last = $at === $count;

        $actions = $last
            ? [
                ['label' => 'Town', 'href' => '/town', 'primary' => true],
                ['label' => 'Harlan\'s corner', 'href' => '/safehouse#harlan', 'note' => 'Every briefing you have had'],
            ]
            : [
                ['label' => 'Next', 'href' => self::url($briefing, $at + 1), 'primary' => true],
                ['label' => 'Skip', 'href' => self::url($briefing, $count), 'note' => 'To the order and the drop'],
            ];

        return Response::html($this->view->page('story/card', [
            'pageTitle' => sprintf('Briefing %d', $briefing),
            'activeTab' => 'safehouse',
            'progress' => sprintf('%d of %d', $at, $count),
            'heading' => sprintf('Briefing %d', $briefing),
            'art' => self::ART,
            'artAlt' => self::ART_ALT,
            'paragraphs' => $card['paragraphs'],
            'label' => $card['label'],
            'extraHtml' => $last ? $this->view->render('partials/briefing-end', [
                'speaker' => $this->content->dialogue(self::HARLAN)['speaker'],
                'order' => $this->text->order($id) ?? '',
                'drop' => $rules->drop($briefing),
            ]) : '',
            'actions' => $actions,
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * The address of a briefing's card, both counting from 1. Harlan's corner links to the first.
     */
    public static function url(int $briefing, int $card): string
    {
        return sprintf('/briefing?number=%d&card=%d', $briefing, $card);
    }

    /**
     * Say why, then go back to the town, where the briefing that is due waits behind its button.
     */
    private function refused(StoryRefusal $refusal): Response
    {
        $this->flash->set($refusal === StoryRefusal::BriefingStale ? Flash::INFO : Flash::ALERT, $refusal->message());

        return Response::redirect('/town');
    }
}
