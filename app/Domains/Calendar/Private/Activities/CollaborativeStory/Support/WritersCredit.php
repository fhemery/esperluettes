<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Support;

use Illuminate\Support\Str;

/**
 * The wording of the mention des plumes: « Chapitre écrit par Alice, Bruno et Chloé. »
 * Plain text; Story escapes it when it appends it to the note.
 */
final class WritersCredit
{
    private const LANG = 'collaborative-story::collaborative-story.planning.credit.';

    /** @param list<string> $names */
    public static function line(array $names): ?string
    {
        $names = array_values(array_filter(array_map('trim', $names), fn (string $name) => $name !== ''));
        if ($names === []) {
            return null;
        }

        usort($names, fn (string $a, string $b) => strcasecmp(Str::ascii($a), Str::ascii($b)) ?: strcmp($a, $b));

        $last = array_pop($names);
        $list = $names === [] ? $last : implode(', ', $names) . ' ' . __(self::LANG . 'and') . ' ' . $last;

        return __(self::LANG . 'line', ['names' => $list]);
    }
}
