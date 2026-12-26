<?php

declare(strict_types=1);

namespace App\Domains\Story\Private\Support;

use App\Domains\Shared\Support\HtmlLinkUtils;
use Mews\Purifier\Facades\Purifier;

/**
 * Sanitising of a chapter's simple-mode text and of its author note:
 * Purifier `strict-with-links`, then external links stripped (their text kept).
 * Advanced-mode blocks are purified by ChapterContentResolver instead.
 */
final class ChapterHtml
{
    public static function clean(?string $html): string
    {
        return HtmlLinkUtils::stripExternalLinks(
            Purifier::clean((string) ($html ?? ''), 'strict-with-links')
        );
    }

    /** Null when the note holds no text once its tags are stripped. */
    public static function cleanNote(?string $html): ?string
    {
        if (trim(strip_tags((string) $html)) === '') {
            return null;
        }

        return self::clean($html);
    }
}
