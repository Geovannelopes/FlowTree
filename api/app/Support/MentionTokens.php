<?php

namespace App\Support;

class MentionTokens
{
    public const PATTERN = '/@\[([^\]\r\n]{1,255})\]\(([0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})\)/u';

    public static function uuids(string $body): array
    {
        preg_match_all(self::PATTERN, $body, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[2])));
    }

    public static function plainText(string $body): string
    {
        return preg_replace(self::PATTERN, '@$1', $body);
    }
}
