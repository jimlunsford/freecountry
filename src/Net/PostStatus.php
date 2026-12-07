<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * Where a post or reply stands, as net_posts.status stores it.
 */
enum PostStatus: string
{
    case Live = 'live';

    /** Its player deleted it (decision 80). It shows the deleted line, and its replies stay. */
    case Deleted = 'deleted';

    /** Hidden after three reports, until Jim restores or removes it (decision 83). Phase 5, prompt 3. */
    case Hidden = 'hidden';

    /** Taken down by Jim, or by a ban (decision 84). Phase 5, prompt 3. */
    case Removed = 'removed';
}
