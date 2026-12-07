<?php

declare(strict_types=1);

namespace FreeCountry\View;

/**
 * The write box on the net, or a post's reply box: where it sends, its one-time id, and the text and
 * line a refused post left in it, so nothing typed is lost.
 */
final class WriteBox
{
    public function __construct(
        public readonly string $action,
        public readonly string $formId,
        public readonly string $label,
        public readonly string $text,
        public readonly ?string $refusal,
        public readonly string $placeholder,
        public readonly string $send,
    ) {
    }
}
