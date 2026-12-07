<?php

declare(strict_types=1);

namespace FreeCountry\View;

/**
 * The radio net's addresses. Every one is built here, and a form's way back is checked here.
 */
final class NetPaths
{
    /** The net's own pages, the only places a net form sends the player back to. */
    private const BACK = '#\A/net(?:/post/\d{1,18}|/player/\d{1,18})?(?:\?(?:tab=following(?:&before=\d{1,18})?|before=\d{1,18}))?\z#';

    /**
     * The net: All, or Following, from the newest or below a post.
     */
    public static function net(bool $following = false, ?int $before = null): string
    {
        $query = [];
        if ($following) {
            $query['tab'] = 'following';
        }
        if ($before !== null) {
            $query['before'] = $before;
        }

        return '/net' . ($query === [] ? '' : '?' . http_build_query($query));
    }

    public static function post(int $id): string
    {
        return '/net/post/' . $id;
    }

    public static function player(int $id, ?int $before = null): string
    {
        return '/net/player/' . $id . ($before === null ? '' : '?before=' . $before);
    }

    /**
     * A form's way back, if it is one of the net's own pages, else the net.
     */
    public static function back(?string $value): string
    {
        $value ??= '';

        return preg_match(self::BACK, $value) === 1 ? $value : '/net';
    }
}
