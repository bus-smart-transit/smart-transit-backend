<?php

namespace App\Support;

/**
 * 2026-11-29 (user): ONE owner for a bus's automatic body number. The prefix is the first letter of each word of the
 * company name ("Bachelor" -> B, "Mindanao Star" -> MS, "Metro Shuttle Lines" -> MSL), then a dash and the next
 * four-digit number among that company's buses with the same prefix: B-0001, B-0002, MS-0001. Body numbers typed in
 * another form (an older "SAMPLE-DMS-04") are left alone and do not count.
 */
final class BodyNumber
{
    public const FALLBACK_PREFIX = 'BUS';

    public static function prefix(?string $companyName): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', (string) $companyName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = strtoupper(implode('', array_map(fn (string $word) => $word[0], $words)));

        return $initials !== '' ? $initials : self::FALLBACK_PREFIX;
    }

    /**
     * The next body number after the ones the company already has.
     *
     * @param  iterable<string|null>  $existing  the company's body numbers
     */
    public static function next(?string $companyName, iterable $existing): string
    {
        $prefix = self::prefix($companyName);
        $highest = 0;
        foreach ($existing as $bodyNo) {
            if (preg_match('/^'.preg_quote($prefix, '/').'-(\d+)$/', trim((string) $bodyNo), $match)) {
                $highest = max($highest, (int) $match[1]);
            }
        }

        return sprintf('%s-%04d', $prefix, $highest + 1);
    }
}
