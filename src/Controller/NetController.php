<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Account\Player;
use FreeCountry\Account\Players;
use FreeCountry\Clock\GameClock;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Net\Net;
use FreeCountry\Net\NetMissing;
use FreeCountry\Net\NetRefusal;
use FreeCountry\Net\NetRefused;
use FreeCountry\Net\Post;
use FreeCountry\Net\PostPage;
use FreeCountry\Net\PostStatus;
use FreeCountry\Net\PostText;
use FreeCountry\Net\ReplyAlert;
use FreeCountry\Support\Flash;
use FreeCountry\View\NetPaths;
use FreeCountry\View\NetText;
use FreeCountry\View\PostCard;
use FreeCountry\View\WriteBox;
use FreeCountry\View\View;

/**
 * The radio net's screens (decision 86), behind the night gate like every game screen:
 *
 *   GET  /net                     New replies, the write box, the All and Following tabs and the
 *                                 posts, newest first, a page at a time (?tab=following, ?before=).
 *   POST /net/post                Send a post.
 *   GET  /net/post/{id}           A post, its replies oldest first, and a reply box.
 *   POST /net/post/{id}/reply     Send a reply under a post.
 *   POST /net/post/{id}/react     Tap a reaction on a post or reply.
 *   GET  /net/post/{id}/delete    Ask before deleting your own post or reply.
 *   POST /net/post/{id}/delete    Delete it.
 *   GET  /net/player/{id}         A player's page: their name, Follow, and their posts.
 *   POST /net/player/{id}/follow  Follow a player, or stop.
 *
 * It works without JavaScript. Every action is a form that posts, then redirects back to the page it
 * came from, at the post it was about. A refused post or reply goes back with its line beside the
 * box and the text still in it, so nothing typed is lost. Opening the net marks the player's new
 * replies seen, after showing them.
 */
final class NetController
{
    /** Where a refused post's text and line wait for the next page. */
    private const DRAFT = 'net.draft.';

    private const REFUSAL = 'net.refusal.';

    /** The box on the net. A reply box is named by its post's id. */
    private const POST_BOX = 'post';

    /**
     * @param \Closure(): Response $notFound The app's 404 page.
     */
    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly Net $net,
        private readonly NetText $text,
        private readonly Players $players,
        private readonly Flash $flash,
        private readonly \Closure $notFound,
    ) {
    }

    public function show(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $following = $request->queryString('tab') === 'following';
        $before = Form::number($request->queryString('before'));
        $posts = $this->net->posts();

        // New replies show first, then count as seen: the number on the tab clears.
        $alerts = $posts->replyAlerts($player->id);
        if ($alerts !== []) {
            $posts->markSeen($player->id, max(array_map(static fn (ReplyAlert $alert): int => $alert->newest, $alerts)), $now);
        }

        $size = $this->net->rules()->pageSize;
        $page = $following ? $posts->following($player->id, $before, $size) : $posts->all($player->id, $before, $size);
        $here = NetPaths::net($following, $before);
        $open = $this->net->mayPost($player->id);

        return Response::html($this->view->page('net/index', [
            'pageTitle' => 'Radio net',
            'activeTab' => 'safehouse',
            'flash' => $this->flash->take(),
            'alerts' => array_map(fn (ReplyAlert $alert): array => [
                'href' => NetPaths::post($alert->post->id),
                'count' => $alert->count,
                'words' => $alert->post->isLive() ? $this->text->words($alert->post) : ($this->text->statusLine($alert->post) ?? ''),
            ], $alerts),
            'box' => $this->box($open, '/net/post', self::POST_BOX),
            'closed' => $this->closed($open),
            'following' => $following,
            'posts' => $this->cards($page, $player, $now, $here),
            'empty' => $page->isEmpty() && $before === null ? $this->text->line($following ? 'following_empty' : 'all_empty') : null,
            'older' => $page->older === null ? null : NetPaths::net($following, $page->older),
            'newest' => $before === null ? null : NetPaths::net($following, null),
            'bonumark' => $this->text->bonumark(),
        ] + ClockData::for($this->clock, $now)));
    }

    public function post(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login');
        }

        $text = $request->postString('text') ?? '';
        try {
            $id = $this->net->post($player->id, $request->postString('form_id') ?? '', $text, $now);
        } catch (NetRefused $refused) {
            $this->keep(self::POST_BOX, $text, $refused->refusal);

            return Response::redirect('/net#write');
        } catch (NetMissing) {
            return Response::redirect('/net');
        }

        return Response::redirect('/net#' . PostCard::anchorFor($id));
    }

    /**
     * @param array<mixed> $params Values from the path: the post's or player's id.
     */
    public function thread(Request $request, array $params): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $id = self::id($params);
        $post = $id === null ? null : $this->net->posts()->find($player->id, $id);
        if ($post === null) {
            return ($this->notFound)();
        }
        if ($post->parentId !== null) {
            // A reply lives on its post's page.
            return Response::redirect(NetPaths::post($post->parentId) . '#' . PostCard::anchorFor($post->id), 302);
        }

        $here = NetPaths::post($post->id);
        $box = (string) $post->id;
        $replies = $this->net->posts()->replies($player->id, $post->id);
        $open = $post->isLive() && $this->net->mayPost($player->id);

        return Response::html($this->view->page('net/post', [
            'pageTitle' => 'Radio net',
            'activeTab' => 'safehouse',
            'flash' => $this->flash->take(),
            'post' => $this->card($post, $player, $now, $here),
            'replies' => array_map(fn (Post $reply): PostCard => $this->card($reply, $player, $now, $here), $replies),
            'box' => $post->isLive() ? $this->box($open, $here . '/reply', $box) : null,
            'closed' => $post->isLive() ? $this->closed($open) : null,
            'refusal' => $post->isLive() ? null : $this->flash->takeText(self::REFUSAL . $box),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * @param array<mixed> $params Values from the path: the post's or player's id.
     */
    public function reply(Request $request, array $params): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login');
        }

        $id = self::id($params);
        if ($id === null) {
            return ($this->notFound)();
        }

        $text = $request->postString('text') ?? '';
        try {
            $reply = $this->net->reply($player->id, $id, $request->postString('form_id') ?? '', $text, $now);
        } catch (NetRefused $refused) {
            $this->keep((string) $id, $text, $refused->refusal);

            return Response::redirect(NetPaths::post($id) . '#write');
        } catch (NetMissing) {
            return ($this->notFound)();
        }

        return Response::redirect(NetPaths::post($id) . '#' . PostCard::anchorFor($reply));
    }

    /**
     * @param array<mixed> $params Values from the path: the post's or player's id.
     */
    public function react(Request $request, array $params): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login');
        }

        $id = self::id($params);
        if ($id === null) {
            return ($this->notFound)();
        }

        $had = $request->postString('had') ?? '';
        try {
            $this->net->react($player->id, $id, $request->postString('reaction') ?? '', $had === '' ? null : $had, $now);
        } catch (NetRefused $refused) {
            $this->flash->set(Flash::ALERT, $this->text->refusal($refused->refusal));
        } catch (NetMissing) {
            return ($this->notFound)();
        }

        return Response::redirect(self::back($request) . '#' . PostCard::anchorFor($id));
    }

    /**
     * Ask before deleting: the post or reply, and Delete or Keep it. Never a JavaScript dialog.
     *
     * @param array<mixed> $params Values from the path: the post's or player's id.
     */
    public function confirmDelete(Request $request, array $params): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $id = self::id($params);
        $post = $id === null ? null : $this->net->posts()->find($player->id, $id);
        if ($post === null || !$post->isBy($player->id)) {
            return ($this->notFound)();
        }

        $back = self::back($request, query: true);
        if (!$post->isLive()) {
            return Response::redirect($back . '#' . PostCard::anchorFor($post->id), 302);
        }

        return Response::html($this->view->page('net/delete', [
            'pageTitle' => 'Radio net',
            'activeTab' => 'safehouse',
            'post' => $this->card($post, $player, $now, $back)->preview(),
            'action' => NetPaths::post($post->id) . '/delete',
            'back' => $back,
            'isReply' => $post->isReply(),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * @param array<mixed> $params Values from the path: the post's or player's id.
     */
    public function delete(Request $request, array $params): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login');
        }

        $id = self::id($params);
        if ($id === null) {
            return ($this->notFound)();
        }

        try {
            $this->net->delete($player->id, $id, $now);
        } catch (NetMissing) {
            return ($this->notFound)();
        }

        return Response::redirect(self::back($request) . '#' . PostCard::anchorFor($id));
    }

    /**
     * A player's page: their name, Follow or Following, and their posts, newest first. Prompt 2
     * builds it into the service record.
     *
     * @param array<mixed> $params Values from the path: the post's or player's id.
     */
    public function player(Request $request, array $params): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $id = self::id($params);
        $other = $id === null ? null : $this->players->find($id);
        if ($other === null) {
            return ($this->notFound)();
        }

        $before = Form::number($request->queryString('before'));
        $page = $this->net->posts()->byPlayer($player->id, $other->id, $before, $this->net->rules()->pageSize);
        $here = NetPaths::player($other->id, $before);
        $following = $this->net->posts()->follows($player->id, $other->id);

        return Response::html($this->view->page('net/player', [
            'pageTitle' => $other->name,
            'activeTab' => 'safehouse',
            'flash' => $this->flash->take(),
            'name' => $other->name,
            'self' => $other->id === $player->id,
            'follow' => [
                'action' => NetPaths::player($other->id) . '/follow',
                'following' => $following,
                'label' => $this->text->follow($following),
                'back' => $here,
            ],
            'posts' => $this->cards($page, $player, $now, $here),
            'older' => $page->older === null ? null : NetPaths::player($other->id, $page->older),
            'newest' => $before === null ? null : NetPaths::player($other->id),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * @param array<mixed> $params Values from the path: the post's or player's id.
     */
    public function follow(Request $request, array $params): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login');
        }

        $id = self::id($params);
        if ($id === null) {
            return ($this->notFound)();
        }

        try {
            $this->net->follow($player->id, $id, $request->postString('following') === '1', $now);
        } catch (NetMissing) {
            return ($this->notFound)();
        }

        return Response::redirect(self::back($request));
    }

    /**
     * The id from the path, or null when it isn't one.
     *
     * @param array<mixed> $params
     */
    private static function id(array $params): ?int
    {
        $value = $params['id'] ?? null;

        return is_string($value) ? Form::number($value) : null;
    }

    /**
     * The page a form came from, if it is one of the net's own, else the net.
     */
    private static function back(Request $request, bool $query = false): string
    {
        return NetPaths::back($query ? $request->queryString('back') : $request->postString('back'));
    }

    /**
     * The write box, or null before the first briefing: its form, a fresh one-time id, the text a
     * refused post left and its line.
     *
     */
    private function box(bool $open, string $action, string $name): ?WriteBox
    {
        $refusal = $this->flash->takeText(self::REFUSAL . $name);
        $text = $this->flash->takeText(self::DRAFT . $name) ?? '';
        if (!$open) {
            return null;
        }

        return new WriteBox(
            $action,
            Net::formId(),
            $name === self::POST_BOX ? 'Your post' : 'Your reply',
            $text,
            $refusal,
            $this->text->line('write_box'),
            $this->text->line('send'),
        );
    }

    /**
     * The before-briefing line in the box's place, or null when the player may post.
     */
    private function closed(bool $open): ?string
    {
        return $open ? null : $this->text->refusal(NetRefusal::BeforeBriefing);
    }

    /**
     * Keep a refused post's text and its line for the page the player goes back to.
     */
    private function keep(string $name, string $text, NetRefusal $refusal): void
    {
        $this->flash->setText(self::DRAFT . $name, mb_strcut($text, 0, PostText::MAX_BYTES, 'UTF-8'));
        $this->flash->setText(self::REFUSAL . $name, $this->text->refusal($refusal));
    }

    /**
     * @return list<PostCard>
     */
    private function cards(PostPage $page, Player $player, \DateTimeImmutable $now, string $here): array
    {
        return array_map(fn (Post $post): PostCard => $this->card($post, $player, $now, $here), $page->posts);
    }

    /**
     * What a post's card shows. See templates/partials/net-post.php.
     */
    private function card(Post $post, Player $player, \DateTimeImmutable $now, string $here): PostCard
    {
        $live = $post->isLive();
        // A deleted or removed post shows only its line, in its place. A hidden one shows its words
        // to its author, with its line under them (decision 83).
        $shown = $live || $post->status === PostStatus::Hidden;

        return new PostCard(
            $post->id,
            $shown ? $post->playerName : null,
            $shown && $post->playerId !== null ? NetPaths::player($post->playerId) : null,
            $this->clock->when($post->createdAt, $now),
            $post->createdAt->format(\DateTimeInterface::ATOM),
            $shown && $post->isEvent(),
            $shown ? $this->text->words($post) : null,
            $this->text->statusLine($post),
            $live ? array_map(static fn (array $reaction): array => $reaction + [
                'count' => $post->count($reaction['id']),
                'mine' => $post->mine === $reaction['id'],
            ], $this->text->reactions()) : [],
            $post->mine ?? '',
            $post->isReply() ? null : $post->replies,
            $live && $post->isBy($player->id) ? NetPaths::post($post->id) . '/delete?' . http_build_query(['back' => $here]) : null,
            $here,
        );
    }
}
