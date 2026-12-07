<?php

declare(strict_types=1);

namespace FreeCountry\View;

use FreeCountry\Content\ContentContract;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Content\Lines;
use FreeCountry\Net\NetBook;
use FreeCountry\Net\NetRefusal;
use FreeCountry\Net\Post;
use FreeCountry\Net\PostStatus;

/**
 * The radio net's words, from the content: its lines in dialogue/radio-net.json, the reactions, the
 * event posts, Follow and Following from the profile lines and About's Bonumark line. Every list but
 * the event posts holds one line (ContentContract).
 *
 * The words the content doesn't hold, like the tabs' names, are in the templates, and
 * docs/decisions.md lists them.
 */
final class NetText
{
    public function __construct(
        private readonly ContentLoader $content,
        private readonly NetBook $book,
    ) {
    }

    /**
     * One of the net's lines, like "send" or "all_empty".
     */
    public function line(string $list): string
    {
        return $this->content->dialogueLines(ContentContract::RADIO_NET, $list)[0];
    }

    /**
     * The line a refused post, reply or reaction shows.
     */
    public function refusal(NetRefusal $refusal): string
    {
        return $this->line($refusal->value);
    }

    /**
     * The reactions in the order posts show them: each id with its word.
     *
     * @return list<array{id: string, label: string}>
     */
    public function reactions(): array
    {
        return array_map(
            fn (string $id): array => ['id' => $id, 'label' => $this->content->dialogueLines(ContentContract::REACTIONS, NetBook::listName($id))[0]],
            $this->book->reactions,
        );
    }

    /**
     * The follow button's word: Follow, or Following once the player follows.
     */
    public function follow(bool $following): string
    {
        return $this->content->dialogueLines(ContentContract::PROFILE, $following ? 'following' : 'follow')[0];
    }

    /**
     * About's Bonumark line, which shows small and muted at the bottom of the net (decision 86).
     */
    public function bonumark(): string
    {
        return $this->content->dialogueLines(ContentContract::ABOUT, 'bonumark')[0];
    }

    /**
     * What a post or reply shows in place of its words, or null when it shows its words: the
     * deleted line, the removed line, or, to its author, the hidden line.
     */
    public function statusLine(Post $post): ?string
    {
        return match ($post->status) {
            PostStatus::Live => null,
            PostStatus::Deleted => $this->line('deleted'),
            PostStatus::Removed => $this->line('removed'),
            PostStatus::Hidden => $this->line('hidden'),
        };
    }

    /**
     * A live post's words: the player's text, or an event post's line, picked by its stored number
     * and filled once with the player's name and level, so a name with braces in it shows as written.
     * An event post of a kind config/net.php no longer has shows the deleted line.
     */
    public function words(Post $post): string
    {
        if ($post->event === null) {
            return $post->body;
        }

        $kind = $this->book->eventKind($post->event);
        if ($kind === null) {
            return $this->line('deleted');
        }

        $line = Lines::pick($this->content->dialogueLines(ContentContract::EVENT_POSTS, $kind->lines()), $post->pick ?? 0, $kind->id);

        return Lines::fill($line, ['name' => $post->playerName ?? '', 'level' => $post->level ?? 0]);
    }
}
